<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditEvent;
use App\Models\CreatorProfile;
use App\Models\EducationLevel;
use App\Models\Grade;
use App\Models\LicensePolicy;
use App\Models\MediaVersion;
use App\Models\OrderItem;
use App\Models\Payout;
use App\Models\PriceOption;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductStat;
use App\Models\Rating;
use App\Models\SellerLedger;
use App\Models\Setting;
use App\Models\Subject;
use App\Models\Topic;
use App\Models\VocationalField;
use App\Services\Commerce;
use App\Services\PreviewBuilder;
use App\Services\Present;
use App\Services\Workflow;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CreatorController extends Controller
{
    private function creator()
    {
        $u = $this->user();
        $this->ensure($u->isCreator(), 'mengelola karya (khusus guru/kreator)');
        return $u;
    }

    private function product($id): Product
    {
        $u = $this->creator();
        $p = Product::findOrFail($id);
        $this->ensure($p->creator_id === $u->id, 'mengelola karya guru lain');
        return $p;
    }

    private function version($id): MediaVersion
    {
        $v = MediaVersion::with('product')->findOrFail($id);
        $this->product($v->product_id);
        return $v;
    }

    private function editableVersion($id): MediaVersion
    {
        $v = $this->version($id);
        if (! $v->editable()) {
            throw ValidationException::withMessages(['status' => 'Versi '.$v->label.' berstatus "'.(Workflow::VERSION_STATUS[$v->status] ?? $v->status).'" dan tidak dapat diubah (versi yang diajukan/terbit bersifat tetap). Buat versi baru untuk merevisi.']);
        }
        return $v;
    }

    // ------------------------------------------------------------------ karya

    public function products()
    {
        $u = $this->creator();
        $rows = Product::with(['latest', 'published', 'level', 'grade', 'subject', 'topic', 'vocational', 'creator.creatorProfile'])->where('creator_id', $u->id)->orderByDesc('updated_at')->get();
        return $rows->map(fn ($p) => Present::card($p) + [
            'status_label' => Workflow::PRODUCT_STATUS[$p->status] ?? $p->status,
            'latest' => $p->latest ? ['id' => $p->latest->id, 'label' => $p->latest->label, 'status' => $p->latest->status, 'status_label' => Workflow::VERSION_STATUS[$p->latest->status] ?? $p->latest->status, 'title' => $p->latest->title] : null,
            'views' => $p->views, 'previews' => $p->previews, 'updated_at' => $p->updated_at->toIso8601String(),
        ]);
    }

    public function product_(int $id)
    {
        $p = $this->product($id);
        $p->load(['versions', 'creator.creatorProfile', 'level', 'grade', 'subject', 'topic', 'vocational', 'published']);
        return [
            'product' => Present::card($p) + ['status_label' => Workflow::PRODUCT_STATUS[$p->status] ?? $p->status, 'views' => $p->views, 'previews' => $p->previews, 'published_version_id' => $p->published_version_id, 'media_id' => $p->media_id],
            'versions' => $p->versions->map(fn ($v) => Present::version($v)),
            'licenses' => LicensePolicy::where('active', true)->orderBy('id')->get(['id', 'code', 'name', 'scope', 'summary', 'paid', 'stage']),
            'max_preview_pages' => config('marketplace.preview_max_pages'),
            'image_max_mb' => config('marketplace.image_max_mb'),
        ];
    }

    /** POST /submissions/upload — unggah .pluto (baru atau versi baru). */
    public function upload(Request $r)
    {
        $u = $this->creator();
        $r->validate(['file' => 'required|file|max:'.(config('marketplace.package_max_mb') * 1024), 'product_id' => 'nullable|integer'], ['file.max' => 'Ukuran paket melebihi batas.', 'file.required' => 'Pilih berkas .pluto.']);
        $f = $r->file('file');
        if (! $f->isValid()) {
            throw ValidationException::withMessages(['file' => 'Unggahan gagal. Coba lagi.']);
        }
        $name = $f->getClientOriginalName();
        if ($r->filled('product_id')) {
            $p = $this->product($r->product_id);
            $v = $p->versions()->first();
            if ($v && $v->editable()) {
                Workflow::applyPackage($v, $f->getRealPath(), $name, 'unggah');
                AuditEvent::log('ganti_paket', $v, ['hash' => $v->package_hash]);
            } else {
                $v = Workflow::receivePackage($u, $f->getRealPath(), $name, 'unggah', ['product_id' => $p->id]);
            }
        } else {
            $v = Workflow::receivePackage($u, $f->getRealPath(), $name, 'unggah');
        }
        return ['product_id' => $v->product_id, 'version' => Present::version($v->fresh())];
    }

    public function newVersion(int $id)
    {
        $p = $this->product($id);
        $latest = $p->versions()->first();
        if ($latest && $latest->editable()) {
            return ['version' => Present::version($latest), 'existing' => true];
        }
        if ($latest && $latest->status === 'kurasi') {
            throw ValidationException::withMessages(['status' => 'Versi '.$latest->label.' masih dalam kurasi. Tunggu keputusan kurator sebelum membuat versi baru.']);
        }
        return ['version' => Present::version(Workflow::newVersion($p, $this->user()))];
    }

    /** PATCH /listings/{versionId} — metadata katalog, hak, pratinjau (MK-UP-03..09). */
    public function updateListing(Request $r, int $versionId)
    {
        $v = $this->editableVersion($versionId);
        $d = $r->validate([
            'title' => 'sometimes|required|string|max:160',
            'short_description' => 'sometimes|nullable|string|max:300',
            'description' => 'sometimes|nullable|string|max:20000',
            'education_level_id' => 'sometimes|nullable|exists:education_levels,id',
            'grade_id' => 'sometimes|nullable|exists:grades,id',
            'subject_id' => 'sometimes|nullable|exists:subjects,id',
            'topic_id' => 'sometimes|nullable|exists:topics,id',
            'topic_name' => 'sometimes|nullable|string|max:160',
            'vocational_field_id' => 'sometimes|nullable|exists:vocational_fields,id',
            'extra_classifications' => 'sometimes|array|max:6',
            'extra_classifications.*.grade_id' => 'nullable|exists:grades,id',
            'extra_classifications.*.subject_id' => 'nullable|exists:subjects,id',
            'objectives' => 'sometimes|array|max:20',
            'objectives.*' => 'string|max:400',
            'duration_minutes' => 'sometimes|nullable|integer|min:1|max:2000',
            'language' => 'sometimes|string|max:30',
            'keywords' => 'sometimes|nullable|string|max:255',
            'rights_declared' => 'sometimes|boolean',
            'rights_note' => 'sometimes|nullable|string|max:3000',
            'sources' => 'sometimes|array|max:40',
            'third_party_assets' => 'sometimes|array|max:200',
            'school_role' => 'sometimes|nullable|string|max:2000',
            'preview_pages' => 'sometimes|array|max:'.config('marketplace.preview_max_pages'),
            'preview_pages.*' => 'string|max:40',
            'preview_note' => 'sometimes|nullable|string|max:255',
            'changelog' => 'sometimes|nullable|string|max:3000',
        ], ['preview_pages.max' => 'Maksimal '.config('marketplace.preview_max_pages').' halaman contoh.']);

        // konsistensi taksonomi: kelas & mapel harus satu jenjang; SMK punya bidang keahlian
        $level = EducationLevel::find($d['education_level_id'] ?? $v->education_level_id);
        foreach (['grade_id' => Grade::class, 'subject_id' => Subject::class] as $k => $cls) {
            $id = array_key_exists($k, $d) ? $d[$k] : $v->$k;
            if ($id && $level && $cls::find($id)?->education_level_id !== $level->id) {
                if (array_key_exists('education_level_id', $d) && ! array_key_exists($k, $d)) {
                    $d[$k] = null;
                } else {
                    throw ValidationException::withMessages([$k => 'Kelas dan mata pelajaran harus berada di jenjang yang sama.']);
                }
            }
        }
        if ($level && $level->code !== 'SMK') {
            $d['vocational_field_id'] = null;
        }
        if (! empty($d['topic_name'])) {
            $sid = $d['subject_id'] ?? $v->subject_id;
            if ($sid) {
                $t = Topic::firstOrCreate(['subject_id' => $sid, 'slug' => Str::slug($d['topic_name'])], ['name' => $d['topic_name'], 'grade_id' => $d['grade_id'] ?? $v->grade_id]);
                $d['topic_id'] = $t->id;
            }
        }
        unset($d['topic_name']);
        if (isset($d['preview_pages'])) {
            $ids = array_column($v->page_index ?? [], 'id');
            $d['preview_pages'] = array_values(array_intersect($d['preview_pages'], $ids));
        }
        if (isset($d['objectives'])) {
            $d['objectives'] = array_values(array_filter(array_map('trim', $d['objectives'])));
        }
        if (array_key_exists('title', $d) && $v->product->status === 'draf') {
            $v->product->update(['title' => $d['title']]);
        }
        $v->update($d);
        return ['version' => Present::version($v->fresh())];
    }

    /** Ganti paket pada versi yang masih dapat disunting. */
    public function replacePackage(Request $r, int $versionId)
    {
        $v = $this->editableVersion($versionId);
        $r->validate(['file' => 'required|file|max:'.(config('marketplace.package_max_mb') * 1024)]);
        $f = $r->file('file');
        Workflow::applyPackage($v, $f->getRealPath(), $f->getClientOriginalName(), 'unggah');
        AuditEvent::log('ganti_paket', $v, ['hash' => $v->package_hash]);
        return ['version' => Present::version($v->fresh())];
    }

    public function uploadImage(Request $r, int $versionId)
    {
        $v = $this->editableVersion($versionId);
        $r->validate([
            'file' => 'required|file|mimes:png,jpg,jpeg,webp|max:'.(config('marketplace.image_max_mb') * 1024),
            'kind' => 'required|in:sampul,tangkapan',
            'alt_text' => 'required|string|max:255',
        ], ['alt_text.required' => 'Isi teks alternatif (alt text) untuk aksesibilitas.', 'file.mimes' => 'Gunakan gambar PNG, JPG, atau WEBP.']);
        $f = $r->file('file');
        if (! @getimagesize($f->getRealPath())) {
            throw ValidationException::withMessages(['file' => 'Berkas bukan gambar yang sah.']);
        }
        if ($r->kind === 'sampul') {
            $v->images()->where('kind', 'sampul')->delete();
        } elseif ($v->images()->where('kind', 'tangkapan')->count() >= 8) {
            throw ValidationException::withMessages(['file' => 'Maksimal 8 tangkapan layar.']);
        }
        $ext = strtolower($f->extension() ?: 'png');
        $path = 'promo/v'.$v->id.'/'.Str::random(16).'.'.$ext;
        Storage::disk('local')->put($path, file_get_contents($f->getRealPath()));
        ProductImage::create(['media_version_id' => $v->id, 'kind' => $r->kind, 'path' => $path, 'alt_text' => $r->alt_text, 'sort' => (int) $v->images()->max('sort') + 1]);
        return ['version' => Present::version($v->fresh())];
    }

    public function updateImage(Request $r, int $imageId)
    {
        $img = ProductImage::findOrFail($imageId);
        $v = $this->editableVersion($img->media_version_id);
        $d = $r->validate(['alt_text' => 'sometimes|string|max:255', 'sort' => 'sometimes|integer|min:0|max:100']);
        $img->update($d);
        return ['version' => Present::version($v->fresh())];
    }

    public function deleteImage(int $imageId)
    {
        $img = ProductImage::findOrFail($imageId);
        $v = $this->editableVersion($img->media_version_id);
        $img->delete();
        return ['version' => Present::version($v->fresh())];
    }

    /** Harga & lisensi per pilihan (MK-UP-06). */
    public function savePrices(Request $r, int $versionId)
    {
        $v = $this->editableVersion($versionId);
        $d = $r->validate(['prices' => 'required|array|min:1|max:6', 'prices.*.license_policy_id' => 'required|exists:license_policies,id', 'prices.*.amount' => 'required|integer|min:0|max:100000000']);
        $seen = [];
        foreach ($d['prices'] as $p) {
            $pol = LicensePolicy::find($p['license_policy_id']);
            if (! $pol->active) {
                throw ValidationException::withMessages(['prices' => 'Lisensi "'.$pol->name.'" belum dibuka.']);
            }
            if (isset($seen[$pol->id])) {
                throw ValidationException::withMessages(['prices' => 'Setiap jenis lisensi hanya boleh dipilih sekali.']);
            }
            $seen[$pol->id] = true;
            if (! $pol->paid && $p['amount'] > 0) {
                throw ValidationException::withMessages(['prices' => 'Lisensi "'.$pol->name.'" harus gratis (Rp0).']);
            }
            if ($pol->paid && $p['amount'] > 0 && $p['amount'] < 1000) {
                throw ValidationException::withMessages(['prices' => 'Harga minimal Rp1.000 untuk lisensi berbayar.']);
            }
            if ($pol->paid && $p['amount'] === 0) {
                throw ValidationException::withMessages(['prices' => 'Isi harga untuk lisensi "'.$pol->name.'", atau gunakan lisensi Gratis.']);
            }
        }
        DB::transaction(function () use ($v, $d) {
            $v->prices()->delete();
            foreach ($d['prices'] as $p) {
                PriceOption::create(['media_version_id' => $v->id, 'license_policy_id' => $p['license_policy_id'], 'amount' => $p['amount'], 'currency' => 'IDR']);
            }
        });
        return ['version' => Present::version($v->fresh())];
    }

    /** Bangun & tampilkan pratinjau draf agar guru bisa mencoba contohnya sendiri sebelum mengajukan. */
    public function draftPreview(int $versionId)
    {
        $v = $this->version($versionId);
        $pp = $v->preview;
        if ($v->editable() || ! $pp) {
            $pp = PreviewBuilder::build($v);
        }
        if ($pp->status !== 'siap') {
            throw ValidationException::withMessages(['preview' => 'Pratinjau gagal dibuat: '.$pp->error]);
        }
        return PublicController::previewPayload($pp->load('assets'), $v->product, $v);
    }

    /** POST /submissions/{id}/submit */
    public function submit(int $versionId)
    {
        $v = $this->version($versionId);
        $v = Workflow::submit($v, $this->user());
        return ['version' => Present::version($v->fresh()), 'product_status' => $v->product->fresh()->status];
    }

    public function archive(Request $r, int $id)
    {
        $p = $this->product($id);
        $action = $r->input('action', 'arsipkan');
        if ($action === 'pulihkan') {
            $this->ensure($p->status === 'diarsipkan', 'memulihkan produk yang tidak diarsipkan');
            $p->update(['status' => $p->published_version_id ? 'tayang' : 'draf']);
            AuditEvent::log('produk_buka_arsip', $p);
        } else {
            $this->ensure(in_array($p->status, ['tayang', 'draf', 'revisi', 'ditolak'], true), 'mengarsipkan produk pada status ini');
            Workflow::moderate($p, $this->user(), 'arsipkan', (string) $r->input('reason', 'Diarsipkan oleh kreator.'));
        }
        return ['status' => $p->fresh()->status];
    }

    public function destroyDraft(int $id)
    {
        $p = $this->product($id);
        $this->ensure($p->status === 'draf' && ! $p->published_version_id && ! OrderItem::where('product_id', $p->id)->exists(), 'menghapus karya yang pernah diajukan/terbit');
        AuditEvent::log('draf_dihapus', $p, ['title' => $p->title]);
        $p->delete();
        return ['ok' => true];
    }

    // ------------------------------------------------------------------ penjualan (MK-SL-01..03)

    public function sales(Request $r)
    {
        $u = $this->creator();
        $days = in_array((int) $r->days, [7, 30, 90, 365], true) ? (int) $r->days : 30;
        $from = now()->subDays($days - 1)->startOfDay();
        $pids = Product::where('creator_id', $u->id)->pluck('id');
        $items = OrderItem::with('order')->where('creator_id', $u->id)->whereHas('order', fn ($o) => $o->whereIn('status', ['lunas', 'refund'])->where('paid_at', '>=', $from))->get();
        $stats = ProductStat::whereIn('product_id', $pids)->where('day', '>=', $from->toDateString())->get();
        $series = [];
        for ($d = $from->copy(); $d->lte(now()); $d->addDay()) {
            $k = $d->toDateString();
            $series[$k] = ['day' => $k, 'views' => 0, 'previews' => 0, 'acquisitions' => 0, 'revenue' => 0];
        }
        foreach ($stats as $s) {
            $k = $s->day->toDateString();
            if (isset($series[$k])) {
                $series[$k]['views'] += $s->views;
                $series[$k]['previews'] += $s->previews;
            }
        }
        foreach ($items as $it) {
            $k = $it->order->paid_at->toDateString();
            if (isset($series[$k])) {
                $series[$k]['acquisitions']++;
                $series[$k]['revenue'] += $it->order->status === 'lunas' ? $it->amount : 0;
            }
        }
        $per = Product::where('creator_id', $u->id)->where('published_version_id', '!=', null)->get()->map(function ($p) use ($items, $stats) {
            $mine = $items->where('product_id', $p->id);
            return ['id' => $p->id, 'title' => $p->title, 'slug' => $p->slug, 'status' => $p->status,
                'views' => (int) $stats->where('product_id', $p->id)->sum('views'), 'previews' => (int) $stats->where('product_id', $p->id)->sum('previews'),
                'acquisitions' => $mine->count(), 'paid' => $mine->where('amount', '>', 0)->where('order.status', 'lunas')->count(),
                'refunds' => $mine->where('order.status', 'refund')->count(), 'revenue' => (int) $mine->where('order.status', 'lunas')->sum('amount')];
        })->sortByDesc('revenue')->values();
        $sum = fn ($k) => array_sum(array_column($series, $k));
        return [
            'days' => $days,
            'totals' => ['views' => $sum('views'), 'previews' => $sum('previews'), 'acquisitions' => $items->where('order.status', 'lunas')->count(), 'refunds' => $items->where('order.status', 'refund')->count(), 'revenue' => $sum('revenue')],
            'series' => array_values($series), 'products' => $per,
            'balance' => Commerce::balance($u->id),
            'settings' => ['commission_percent' => (float) Setting::get('commission_percent'), 'hold_days' => (int) Setting::get('hold_days'), 'payout_minimum' => (int) Setting::get('payout_minimum')],
        ];
    }

    public function ledger()
    {
        $u = $this->creator();
        return [
            'ledger' => SellerLedger::where('creator_id', $u->id)->orderByDesc('id')->limit(300)->get()->map(fn ($l) => ['id' => $l->id, 'kind' => $l->kind, 'amount' => $l->amount, 'note' => $l->note, 'available_at' => $l->available_at?->toIso8601String(), 'created_at' => $l->created_at->toIso8601String()]),
            'payouts' => Payout::where('creator_id', $u->id)->orderByDesc('id')->get()->map(fn ($p) => ['id' => $p->id, 'code' => $p->code, 'amount' => $p->amount, 'status' => $p->status, 'bank' => $p->bank_snapshot, 'reference' => $p->reference, 'note' => $p->note, 'created_at' => $p->created_at->toIso8601String(), 'processed_at' => $p->processed_at?->toIso8601String()]),
            'balance' => Commerce::balance($u->id),
        ];
    }

    public function requestPayout(Request $r)
    {
        $u = $this->creator();
        $d = $r->validate(['amount' => 'required|integer|min:1']);
        $po = Commerce::requestPayout($u, $d['amount']);
        return ['payout' => $po, 'balance' => Commerce::balance($u->id)];
    }

    // ------------------------------------------------------------------ profil kreator & token Studio

    public function profile()
    {
        $u = $this->creator();
        $p = $u->creatorProfile ?? CreatorProfile::create(['user_id' => $u->id, 'display_name' => $u->name, 'slug' => Str::slug($u->name).'-'.$u->id]);
        return ['profile' => $p->only(['display_name', 'slug', 'affiliation', 'bio', 'portfolio_url', 'bank_name', 'bank_account_name', 'verification', 'verified_at']) + ['bank_account_masked' => $p->maskedAccount(), 'has_npwp' => (bool) $p->npwp],
            'studio_token_hint' => $u->studio_token_hint, 'studio_url' => config('marketplace.studio_url'), 'marketplace_url' => config('app.url')];
    }

    public function saveProfile(Request $r)
    {
        $u = $this->creator();
        $p = $u->creatorProfile;
        $d = $r->validate([
            'display_name' => 'required|string|max:120', 'affiliation' => 'nullable|string|max:160', 'bio' => 'nullable|string|max:2000',
            'portfolio_url' => 'nullable|url|max:255', 'bank_name' => 'nullable|string|max:60', 'bank_account_name' => 'nullable|string|max:120',
            'bank_account_no' => 'nullable|string|max:40|regex:/^[0-9 \-]+$/', 'npwp' => 'nullable|string|max:30', 'request_verification' => 'boolean',
        ], ['bank_account_no.regex' => 'Nomor rekening hanya berisi angka.']);
        if (empty($d['bank_account_no'])) {
            unset($d['bank_account_no']);
        } else {
            $d['bank_account_no'] = preg_replace('/\D/', '', $d['bank_account_no']);
        }
        if (empty($d['npwp'])) {
            unset($d['npwp']);
        }
        $req = $d['request_verification'] ?? false;
        unset($d['request_verification']);
        $bankChanged = isset($d['bank_account_no']) && $d['bank_account_no'] !== $p->bank_account_no;
        $p->fill($d);
        if ($bankChanged && $p->verification === 'terverifikasi') {
            $p->verification = 'menunggu'; // identitas pembayaran berubah → perlu verifikasi ulang
        }
        if ($req && in_array($p->verification, ['belum', 'ditolak'], true)) {
            $p->verification = 'menunggu';
        }
        $p->save();
        AuditEvent::log('profil_kreator', $p, ['bank_changed' => $bankChanged]);
        return $this->profile();
    }

    /** Token Studio untuk "Kirim ke Marketplace" dari Pluto Studio. Ditampilkan sekali; hanya hash yang disimpan. */
    public function studioToken(Request $r)
    {
        $u = $this->creator();
        if ($r->boolean('revoke')) {
            $u->update(['studio_token_hash' => null, 'studio_token_hint' => null]);
            AuditEvent::log('token_studio_dicabut', $u);
            return ['token' => null];
        }
        $token = 'plmk_'.Str::random(40);
        $u->update(['studio_token_hash' => hash('sha256', $token), 'studio_token_hint' => substr($token, -4)]);
        AuditEvent::log('token_studio_dibuat', $u);
        return ['token' => $token, 'hint' => substr($token, -4)];
    }

    // ------------------------------------------------------------------ hak jawab ulasan (MK-CT-05)

    public function replyRating(Request $r, int $ratingId)
    {
        $rating = Rating::with('product')->findOrFail($ratingId);
        $this->ensure($rating->product->creator_id === $this->user()->id, 'menjawab ulasan karya guru lain');
        $d = $r->validate(['reply' => 'required|string|max:1500']);
        $rating->update(['creator_reply' => $d['reply'], 'replied_at' => now()]);
        AuditEvent::log('jawab_ulasan', $rating);
        return ['ok' => true];
    }
}
