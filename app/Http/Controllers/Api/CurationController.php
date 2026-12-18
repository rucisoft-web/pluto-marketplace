<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditEvent;
use App\Models\InboxNotification;
use App\Models\MediaVersion;
use App\Models\ModerationCase;
use App\Models\Product;
use App\Models\Rating;
use App\Models\Review;
use App\Services\PackageInspector;
use App\Services\Present;
use App\Services\Workflow;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use ZipArchive;

class CurationController extends Controller
{
    private function curator()
    {
        $u = $this->user();
        $this->ensure($u->isCurator(), 'mengakses kurasi (khusus kurator/admin)');
        return $u;
    }

    public function queue(Request $r)
    {
        $this->curator();
        $map = fn ($v) => [
            'id' => $v->id, 'label' => $v->label, 'title' => $v->title, 'status' => $v->status, 'status_label' => Workflow::VERSION_STATUS[$v->status] ?? $v->status,
            'product_id' => $v->product_id, 'product_status' => $v->product->status, 'slug' => $v->product->slug, 'is_update' => $v->number > 1,
            'creator' => $v->product->creator->name, 'school' => $v->product->creator->school?->name, 'source' => $v->source,
            'level' => $v->level?->code, 'grade' => $v->grade?->name, 'subject' => $v->subject?->name, 'page_count' => $v->page_count, 'activity_count' => $v->activity_count,
            'warnings' => collect($v->validation['findings'] ?? [])->where('level', 'peringatan')->count(),
            'submitted_at' => $v->submitted_at?->toIso8601String(), 'decided_at' => $v->decided_at?->toIso8601String(),
            'waiting_hours' => $v->submitted_at ? (int) $v->submitted_at->diffInHours(now()) : null,
        ];
        $with = ['product.creator.school', 'level', 'grade', 'subject'];
        return [
            'pending' => MediaVersion::with($with)->where('status', 'kurasi')->orderBy('submitted_at')->get()->map($map),
            'recent' => Review::with(['version.product.creator.school', 'version.level', 'version.grade', 'version.subject', 'actor'])->whereIn('decision', ['setujui', 'revisi', 'tolak', 'validasi_gagal'])->orderByDesc('id')->limit(40)->get()
                ->map(fn ($rv) => $map($rv->version) + ['decision' => $rv->decision, 'decision_label' => Present::DECISIONS[$rv->decision] ?? $rv->decision, 'actor' => $rv->actor?->name ?? 'Sistem', 'reason' => $rv->reason, 'review_at' => $rv->created_at->toIso8601String()]),
            'counts' => ['kurasi' => MediaVersion::where('status', 'kurasi')->count(), 'cases_open' => ModerationCase::whereIn('status', ['baru', 'diproses'])->count(),
                'live' => Product::where('status', 'tayang')->count(), 'suspended' => Product::whereIn('status', ['ditangguhkan', 'ditarik'])->count()],
        ];
    }

    public function show(int $versionId)
    {
        $this->curator();
        $v = MediaVersion::with(['product.creator.creatorProfile', 'product.creator.school'])->findOrFail($versionId);
        $p = $v->product;
        $prev = $p->published_version_id && $p->published_version_id !== $v->id ? MediaVersion::find($p->published_version_id) : null;
        $diff = [];
        if ($prev) {
            foreach (['title' => 'Judul', 'short_description' => 'Deskripsi singkat', 'grade_id' => 'Kelas', 'subject_id' => 'Mapel', 'page_count' => 'Jumlah halaman', 'activity_count' => 'Jumlah aktivitas', 'package_hash' => 'Paket (hash)'] as $k => $l) {
                if ($prev->$k != $v->$k) {
                    $diff[] = ['field' => $l, 'old' => (string) $prev->$k, 'new' => (string) $v->$k];
                }
            }
            $oldPrices = collect(Present::prices($prev, false))->map(fn ($x) => $x['license']['name'].' '.$x['amount'])->implode(', ');
            $newPrices = collect(Present::prices($v, false))->map(fn ($x) => $x['license']['name'].' '.$x['amount'])->implode(', ');
            if ($oldPrices !== $newPrices) {
                $diff[] = ['field' => 'Harga', 'old' => $oldPrices, 'new' => $newPrices];
            }
        }
        $prof = $p->creator->creatorProfile;
        return [
            'version' => Present::version($v),
            'product' => ['id' => $p->id, 'slug' => $p->slug, 'status' => $p->status, 'status_label' => Workflow::PRODUCT_STATUS[$p->status] ?? $p->status, 'published_version' => $prev?->label],
            'creator' => ['name' => $p->creator->name, 'email' => $p->creator->email, 'school' => $p->creator->school?->name, 'verification' => $prof?->verification, 'affiliation' => $prof?->affiliation,
                'other_products' => Product::where('creator_id', $p->creator_id)->where('status', 'tayang')->count()],
            'diff' => $diff,
            'history' => Review::with('actor')->where('product_id', $p->id)->orderByDesc('id')->get()->map(fn ($r) => Present::review($r) + ['version_label' => MediaVersion::find($r->media_version_id)?->label]),
            'cases' => ModerationCase::where('product_id', $p->id)->orderByDesc('id')->get(['id', 'code', 'kind', 'status', 'created_at']),
        ];
    }

    /** Pratinjau contoh versi yang sedang dikurasi (dibangun ulang bila perlu). */
    public function preview(int $versionId)
    {
        $this->curator();
        $v = MediaVersion::with('product')->findOrFail($versionId);
        $pp = $v->preview ?: \App\Services\PreviewBuilder::build($v);
        abort_unless($pp && $pp->status === 'siap', 422, 'Pratinjau belum berhasil dibuat'.($pp?->error ? ': '.$pp->error : '.'));
        return PublicController::previewPayload($pp->load('assets'), $v->product, $v);
    }

    /** Lingkungan tinjauan terpisah: kurator menjalankan seluruh paket penuh (MK-PR-07). */
    public function full(int $versionId)
    {
        $this->curator();
        $v = MediaVersion::findOrFail($versionId);
        $disk = Storage::disk('local');
        abort_unless($v->package_key && $disk->exists($v->package_key), 404, 'Paket tidak ditemukan.');
        $zip = new ZipArchive();
        abort_unless($zip->open($disk->path($v->package_key), ZipArchive::RDONLY) === true, 422, 'Paket tidak dapat dibuka.');
        $pages = [];
        foreach ($v->page_index ?? [] as $pi) {
            $pg = json_decode((string) $zip->getFromName($pi['path']), true);
            if (! is_array($pg)) {
                continue;
            }
            foreach ($pg['components'] as &$c) {
                if (($c['type'] ?? '') === 'activity' && ! empty($c['props']['ref'])) {
                    $a = json_decode((string) $zip->getFromName($c['props']['ref']), true) ?: [];
                    $c['props'] = array_merge($a['params'] ?? [], ['template' => $a['template'] ?? null]);
                }
            }
            unset($c);
            $pages[] = $pg;
        }
        $zip->close();
        $assets = [];
        foreach ($v->manifest['assets'] ?? [] as $a) {
            $assets[$a['path']] = '/api/curation/'.$v->id.'/asset/'.$a['path'];
        }
        AuditEvent::log('tinjau_paket_penuh', $v);
        return ['title' => $v->title.' (paket penuh — lingkungan tinjauan)', 'pages' => $pages, 'assets' => $assets, 'version' => $v->label];
    }

    public function asset(int $versionId, string $path)
    {
        $this->curator();
        $v = MediaVersion::findOrFail($versionId);
        abort_unless(PackageInspector::safePath($path), 404);
        $meta = collect($v->manifest['assets'] ?? [])->firstWhere('path', $path);
        abort_unless($meta, 404);
        $zip = new ZipArchive();
        abort_unless($zip->open(Storage::disk('local')->path($v->package_key), ZipArchive::RDONLY) === true, 404);
        $bytes = $zip->getFromName($path);
        $zip->close();
        abort_unless($bytes !== false, 404);
        return response($bytes, 200, ['Content-Type' => $meta['mime'] ?? 'application/octet-stream', 'Cache-Control' => 'private, max-age=3600', 'X-Content-Type-Options' => 'nosniff']);
    }

    /** POST /reviews/{id}/decision */
    public function decide(Request $r, int $versionId)
    {
        $u = $this->curator();
        $d = $r->validate([
            'decision' => 'required|in:setujui,revisi,tolak',
            'reason' => 'nullable|string|max:5000',
            'checklist' => 'nullable|array',
        ]);
        $v = MediaVersion::with('product')->findOrFail($versionId);
        Workflow::decide($v, $u, $d['decision'], $d['reason'] ?? null, $d['checklist'] ?? []);
        return ['ok' => true];
    }

    /** Pasca tayang: tangguhkan / tarik / pulihkan (MK-SL-05, AT-12). */
    public function moderate(Request $r, int $productId)
    {
        $u = $this->curator();
        $d = $r->validate(['action' => 'required|in:tangguhkan,tarik,pulihkan', 'reason' => 'required|string|min:5|max:3000', 'case_id' => 'nullable|exists:moderation_cases,id'],
            ['reason.required' => 'Tuliskan alasan tindakan. Alasan dikirim ke kreator dan tercatat di riwayat.']);
        $p = Product::findOrFail($productId);
        Workflow::moderate($p, $u, $d['action'], $d['reason'], $d['case_id'] ?? null);
        if (! empty($d['case_id'])) {
            $c = ModerationCase::find($d['case_id']);
            $c->addHistory($u, 'Tindakan pada produk: '.$d['action'].' — '.$d['reason']);
            $c->save();
        }
        return ['status' => $p->fresh()->status];
    }

    // ------------------------------------------------------------------ kasus moderasi

    public function cases(Request $r)
    {
        $this->curator();
        $q = ModerationCase::with(['product', 'handler'])->orderByRaw("FIELD(status,'baru','diproses','selesai','ditolak')")->orderByDesc('id');
        if ($r->filled('status')) {
            $q->where('status', $r->status);
        }
        return $q->limit(200)->get()->map(fn ($c) => ['id' => $c->id, 'code' => $c->code, 'kind' => $c->kind, 'status' => $c->status, 'description' => $c->description,
            'product' => $c->product ? ['id' => $c->product->id, 'title' => $c->product->title, 'slug' => $c->product->slug, 'status' => $c->product->status] : null,
            'reporter' => $c->reporter_name, 'handler' => $c->handler?->name, 'created_at' => $c->created_at->toIso8601String()]);
    }

    public function case_(int $id)
    {
        $this->curator();
        $c = ModerationCase::with(['product.creator', 'reporter', 'handler'])->findOrFail($id);
        $rating = $c->rating_id ? Rating::with('user')->find($c->rating_id) : null;
        return ['case' => $c->toArray() + ['product_status_label' => $c->product ? (Workflow::PRODUCT_STATUS[$c->product->status] ?? '') : null],
            'rating' => $rating ? ['id' => $rating->id, 'stars' => $rating->stars, 'body' => $rating->body, 'status' => $rating->status, 'author' => $rating->user->name] : null];
    }

    public function updateCase(Request $r, int $id)
    {
        $u = $this->curator();
        $c = ModerationCase::findOrFail($id);
        $d = $r->validate(['status' => 'required|in:baru,diproses,selesai,ditolak', 'note' => 'nullable|string|max:3000', 'resolution' => 'nullable|string|max:3000']);
        if (in_array($d['status'], ['selesai', 'ditolak'], true) && empty($d['resolution'])) {
            throw ValidationException::withMessages(['resolution' => 'Tuliskan penyelesaian kasus.']);
        }
        $c->status = $d['status'];
        $c->handler_id = $u->id;
        if (! empty($d['resolution'])) {
            $c->resolution = $d['resolution'];
        }
        if (in_array($d['status'], ['selesai', 'ditolak'], true)) {
            $c->closed_at = now();
        }
        $c->addHistory($u, 'Status: '.$d['status'].(! empty($d['note']) ? ' — '.$d['note'] : '').(! empty($d['resolution']) ? ' · Penyelesaian: '.$d['resolution'] : ''));
        $c->save();
        if ($c->reporter_id && in_array($d['status'], ['selesai', 'ditolak'], true)) {
            InboxNotification::send($c->reporter_id, 'Aduan '.$c->code.' '.$d['status'], $d['resolution'] ?? null);
        }
        AuditEvent::log('kasus_'.$d['status'], $c, ['note' => $d['note'] ?? null]);
        return ['ok' => true];
    }

    public function hideRating(Request $r, int $ratingId)
    {
        $u = $this->curator();
        $rating = Rating::findOrFail($ratingId);
        $d = $r->validate(['status' => 'required|in:tayang,disembunyikan', 'reason' => 'nullable|string|max:500']);
        $rating->update(['status' => $d['status']]);
        \App\Services\Ratings::recalc($rating->product_id);
        AuditEvent::log('ulasan_'.$d['status'], $rating, ['reason' => $d['reason'] ?? null], $u);
        return ['ok' => true];
    }
}
