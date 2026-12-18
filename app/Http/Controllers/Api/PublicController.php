<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditEvent;
use App\Models\CollectionItem;
use App\Models\CreatorProfile;
use App\Models\EducationLevel;
use App\Models\Grade;
use App\Models\InboxNotification;
use App\Models\LicensePolicy;
use App\Models\MediaVersion;
use App\Models\ModerationCase;
use App\Models\PreviewAsset;
use App\Models\PreviewPackage;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductStat;
use App\Models\Rating;
use App\Models\Setting;
use App\Models\Subject;
use App\Models\TaxonomyAlias;
use App\Models\Topic;
use App\Models\User;
use App\Models\VocationalField;
use App\Services\Commerce;
use App\Services\LicenseFile;
use App\Services\Present;
use App\Services\Taxonomy;
use App\Services\Workflow;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class PublicController extends Controller
{
    public function me()
    {
        $u = $this->user();
        return [
            'user' => Present::user($u),
            'unread' => $u ? InboxNotification::where('user_id', $u->id)->whereNull('read_at')->count() : 0,
            'settings' => ['paid_enabled' => Setting::get('paid_enabled') === '1', 'admin_fee' => (int) Setting::get('admin_fee'), 'tax_note' => Setting::get('tax_note'),
                'player_url' => config('marketplace.player_url'), 'studio_url' => config('marketplace.studio_url'), 'latest_player_version' => config('marketplace.latest_player_version'),
                'preview_max_pages' => config('marketplace.preview_max_pages')],
            'labels' => ['product_status' => Workflow::PRODUCT_STATUS, 'version_status' => Workflow::VERSION_STATUS, 'order_status' => Commerce::ORDER_STATUS, 'groups' => Taxonomy::GROUPS],
        ];
    }

    public function taxonomy()
    {
        return Taxonomy::tree();
    }

    /** Query katalog dengan filter bertingkat (MK-TX-01..05, MK-CT-01/02). */
    private function catalogQuery(Request $r)
    {
        $q = Product::query()->where('status', 'tayang')->whereNotNull('published_version_id');
        $level = $r->filled('jenjang') ? EducationLevel::where('code', strtoupper($r->jenjang))->first() : null;
        if ($r->filled('jenjang') && ! $level) {
            $q->whereRaw('1=0');
        }
        $tax = function ($w) use ($r, $level) {
            if ($level) {
                $w->where('education_level_id', $level->id);
            }
            if ($level && $r->filled('kelas')) {
                $gid = Grade::where('education_level_id', $level->id)->where('number', (int) $r->kelas)->value('id');
                $w->where('grade_id', $gid ?? 0);
            }
            if ($r->filled('mapel')) {
                $ids = Taxonomy::subjectIdsByCode($level?->id, (string) $r->mapel);
                $w->whereIn('subject_id', $ids ?: [0]);
            }
            if ($r->filled('topik')) {
                $tids = Topic::where('slug', $r->topik)->pluck('id')->all();
                $w->whereIn('topic_id', $tids ?: [0]);
            }
            if ($r->filled('keahlian')) {
                $vf = VocationalField::where('code', $r->keahlian)->first();
                $w->whereIn('vocational_field_id', $vf ? VocationalField::descendantIds($vf->id) : [0]);
            }
        };
        if ($level || $r->filled('mapel') || $r->filled('topik') || $r->filled('keahlian')) {
            $q->whereHas('taxonomies', $tax);
        }
        if ($r->filled('q')) {
            $term = trim((string) $r->q);
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';
            $subjectIds = Subject::where('name', 'like', $like)->pluck('id')
                ->merge(TaxonomyAlias::where('target_type', 'subject')->where('alias', 'like', $like)->pluck('target_id'))->unique()->all();
            $topicIds = Topic::where('name', 'like', $like)->orWhere('keywords', 'like', $like)->pluck('id')->all();
            $creatorIds = CreatorProfile::where('display_name', 'like', $like)->pluck('user_id')->all();
            $q->where(function ($w) use ($like, $subjectIds, $topicIds, $creatorIds) {
                $w->where('title', 'like', $like)->orWhere('short_description', 'like', $like)
                    ->orWhereIn('subject_id', $subjectIds ?: [0])->orWhereIn('topic_id', $topicIds ?: [0])->orWhereIn('creator_id', $creatorIds ?: [0])
                    ->orWhereHas('published', fn ($v) => $v->where('keywords', 'like', $like)->orWhere('description', 'like', $like));
            });
        }
        if ($r->harga === 'gratis') {
            $q->where('is_free', true);
        } elseif ($r->harga === 'berbayar') {
            $q->where('price_min', '>', 0);
        }
        if ($r->filled('interaksi')) {
            $q->whereJsonContains('interaction_types', (string) $r->interaksi);
        }
        if ($r->boolean('video')) {
            $q->where('has_video', true);
        }
        if ($r->filled('kreator')) {
            $uid = CreatorProfile::where('slug', $r->kreator)->value('user_id');
            $q->where('creator_id', $uid ?? 0);
        }
        match ($r->urut) {
            'populer' => $q->orderByDesc('acquisitions')->orderByDesc('views'),
            'rating' => $q->orderByDesc('rating_avg')->orderByDesc('rating_count'),
            'harga_naik' => $q->orderBy('price_min'),
            'harga_turun' => $q->orderByDesc('price_min'),
            'judul' => $q->orderBy('title'),
            default => $q->orderByDesc('published_at')->orderByDesc('id'),
        };
        return $q;
    }

    public function catalog(Request $r)
    {
        $page = $this->catalogQuery($r)->with(['level', 'grade', 'subject', 'topic', 'vocational', 'creator.creatorProfile', 'published'])->paginate(min(48, max(6, (int) $r->input('per', 24))));
        // jumlah per jenjang untuk penanda filter
        $counts = Product::where('status', 'tayang')->selectRaw('education_level_id, count(*) n')->groupBy('education_level_id')->pluck('n', 'education_level_id');
        return [
            'data' => collect($page->items())->map(fn ($p) => Present::card($p)),
            'total' => $page->total(), 'page' => $page->currentPage(), 'last_page' => $page->lastPage(),
            'level_counts' => $counts,
        ];
    }

    public function home()
    {
        $base = fn () => Product::where('status', 'tayang')->whereNotNull('published_version_id')->with(['level', 'grade', 'subject', 'topic', 'vocational', 'creator.creatorProfile', 'published']);
        $levels = EducationLevel::where('active', true)->orderBy('sort')->get()->map(fn ($l) => [
            'code' => $l->code, 'name' => $l->name, 'description' => $l->description,
            'count' => Product::where('status', 'tayang')->whereHas('taxonomies', fn ($w) => $w->where('education_level_id', $l->id))->count(),
        ]);
        return [
            'levels' => $levels,
            'newest' => $base()->orderByDesc('published_at')->limit(8)->get()->map(fn ($p) => Present::card($p)),
            'popular' => $base()->orderByDesc('acquisitions')->limit(8)->get()->map(fn ($p) => Present::card($p)),
            'free' => $base()->where('is_free', true)->orderByDesc('rating_avg')->limit(8)->get()->map(fn ($p) => Present::card($p)),
            'stats' => ['products' => Product::where('status', 'tayang')->count(), 'creators' => Product::where('status', 'tayang')->distinct('creator_id')->count('creator_id'),
                'schools' => \App\Models\School::count(), 'free' => Product::where('status', 'tayang')->where('is_free', true)->count()],
        ];
    }

    private function liveProduct(string $slug): Product
    {
        $p = Product::where('slug', $slug)->firstOrFail();
        $u = $this->user();
        $privileged = $u && ($u->isCurator() || $u->id === $p->creator_id);
        if (! $p->published_version_id || (! in_array($p->status, ['tayang'], true) && ! $privileged && ! ($u && Commerce::holds($u, $p)))) {
            abort(404, 'Materi tidak ditemukan atau belum tayang.');
        }
        return $p;
    }

    /** Detail produk (MK-CT-04) — harga, lisensi, ukuran, versi Player, isi & contoh. */
    public function listing(string $slug)
    {
        $p = $this->liveProduct($slug);
        $v = $p->published;
        $v->load(['level', 'grade', 'subject', 'topic', 'vocational', 'images', 'preview']);
        $p->increment('views');
        ProductStat::bump($p->id, 'views');
        $u = $this->user();
        $prof = $p->creator->creatorProfile;
        $extra = collect($v->extra_classifications ?? [])->map(function ($x) {
            $g = isset($x['grade_id']) ? Grade::with('level')->find($x['grade_id']) : null;
            $s = isset($x['subject_id']) ? Subject::find($x['subject_id']) : null;
            return trim(($g ? $g->level->code.' '.$g->name : '').' '.($s?->name ?? ''));
        })->filter()->values();
        $history = $p->versions()->whereIn('status', ['terbit', 'diganti'])->get()->map(fn ($x) => ['label' => $x->label, 'published_at' => $x->published_at?->toIso8601String(), 'changelog' => $x->changelog, 'current' => $x->id === $v->id]);
        $owned = $u ? Commerce::holds($u, $p) : false;
        $schoolOwned = $u && $u->school_id ? Commerce::holds($u, $p, 'sekolah') : false;
        return [
            'product' => Present::card($p) + [
                'description' => $v->description, 'objectives' => $v->objectives ?? [], 'duration_minutes' => $v->duration_minutes, 'language' => $v->language,
                'keywords' => $v->keywords, 'extra_classifications' => $extra, 'size' => $v->package_size, 'min_player_version' => $v->min_player_version,
                'video_count' => $v->video_count, 'video_seconds' => $v->video_seconds, 'audio_count' => $v->audio_count,
                'page_index' => collect($v->page_index ?? [])->map(fn ($x) => ['id' => $x['id'], 'title' => $x['title'], 'kind' => $x['kind'], 'activities' => $x['activities'], 'sample' => in_array($x['id'], $v->preview_pages ?? [], true)])->values(),
                'sources' => $v->sources ?? [], 'third_party_assets' => $v->third_party_assets ?? [], 'rights_note' => $v->rights_note, 'school_role' => $v->school_role,
                'images' => $v->images->map(fn ($i) => ['url' => Present::img($i->path), 'alt' => $i->alt_text, 'kind' => $i->kind])->values(),
                'preview' => $v->preview && $v->preview->status === 'siap' ? ['pages' => count($v->preview->pages ?? []), 'activity_sample' => $v->preview->activity_sample, 'activity_total' => $v->activity_count, 'note' => $v->preview_note] : null,
                'history' => $history, 'updated_at' => $v->published_at?->toIso8601String(),
                'creator_profile' => ['name' => $prof?->display_name ?? $p->creator->name, 'slug' => $prof?->slug, 'affiliation' => $prof?->affiliation, 'verified' => $prof?->verification === 'terverifikasi', 'bio' => $prof?->bio],
                'author_in_package' => $v->manifest['author'] ?? null, 'school_in_package' => $v->manifest['school'] ?? null,
            ],
            'prices' => Present::prices($v),
            'viewer' => $u ? [
                'owned' => $owned, 'school_owned' => $schoolOwned, 'is_creator' => $u->id === $p->creator_id,
                'favorite' => CollectionItem::where('user_id', $u->id)->where('product_id', $p->id)->where('kind', 'favorit')->exists(),
                'needed' => CollectionItem::where('user_id', $u->id)->where('product_id', $p->id)->where('kind', 'kebutuhan')->exists(),
                'devices' => $u->school_id ? \App\Models\SchoolDevice::where('school_id', $u->school_id)->where('status', 'aktif')->get(['id', 'name', 'brand', 'player_version']) : [],
                'can_rate' => $owned && ! Rating::where('product_id', $p->id)->where('user_id', $u->id)->exists(),
                'pending_order' => \App\Models\Order::where('buyer_id', $u->id)->where('status', 'menunggu')->whereHas('items', fn ($w) => $w->where('product_id', $p->id))->value('code'),
            ] : null,
            'notice' => $p->status !== 'tayang' ? 'Materi ini berstatus "'.(Workflow::PRODUCT_STATUS[$p->status] ?? $p->status).'" dan tidak tampil di katalog.' : null,
        ];
    }

    public function ratings(string $slug)
    {
        $p = Product::where('slug', $slug)->firstOrFail();
        $u = $this->user();
        $rows = Rating::with('user.school')->where('product_id', $p->id)
            ->where(fn ($w) => $w->where('status', 'tayang')->when($u && ($u->isCurator() || $u->id === $p->creator_id), fn ($x) => $x->orWhere('status', 'disembunyikan')))
            ->orderByDesc('id')->limit(100)->get();
        $dist = Rating::where('product_id', $p->id)->where('status', 'tayang')->selectRaw('stars, count(*) n')->groupBy('stars')->pluck('n', 'stars');
        return ['data' => $rows->map(fn ($r) => ['id' => $r->id, 'stars' => $r->stars, 'body' => $r->body, 'status' => $r->status, 'version_label' => $r->version_label,
            'author' => Str::of($r->user->name)->before(',')->toString(), 'school' => $r->user->school?->name, 'verified' => (bool) $r->entitlement_id,
            'creator_reply' => $r->creator_reply, 'replied_at' => $r->replied_at?->toIso8601String(), 'created_at' => $r->created_at->toIso8601String()]), 'distribution' => $dist];
    }

    /** Paket contoh (MK-PR-01..05): hanya halaman contoh & URL aset pratinjau, tidak pernah URL paket penuh. */
    public function preview(string $slug)
    {
        $p = $this->liveProduct($slug);
        $v = $p->published;
        $pp = $v->preview;
        if (! $pp || $pp->status !== 'siap') {
            abort(404, 'Pratinjau belum tersedia untuk materi ini.');
        }
        $p->increment('previews');
        ProductStat::bump($p->id, 'previews');
        return $this->previewPayload($pp, $p, $v);
    }

    public static function previewPayload(PreviewPackage $pp, Product $p, MediaVersion $v): array
    {
        $assets = [];
        foreach ($pp->assets as $a) {
            $assets[$a->path] = '/pratinjau/'.$pp->id.'/'.$a->path;
        }
        return [
            'title' => $v->title, 'slug' => $p->slug, 'version' => $v->label,
            'pages' => $pp->pages, 'assets' => $assets,
            'sample' => ['pages' => count($pp->pages ?? []), 'page_total' => $pp->page_total, 'activity_sample' => $pp->activity_sample, 'activity_total' => $pp->activity_total, 'note' => $v->preview_note],
        ];
    }

    /** Aset pratinjau — hanya aset yang termasuk paket contoh, dibatasi laju permintaan. */
    public function previewAsset(int $ppId, string $path)
    {
        $a = PreviewAsset::where('preview_package_id', $ppId)->where('path', $path)->firstOrFail();
        $pp = PreviewPackage::with('version.product')->findOrFail($ppId);
        $p = $pp->version->product;
        $u = $this->user();
        $public = $p->status === 'tayang' && $p->published_version_id === $pp->media_version_id;
        if (! $public && ! ($u && ($u->isCurator() || $u->id === $p->creator_id))) {
            abort(404);
        }
        $disk = Storage::disk('local');
        abort_unless($disk->exists($a->storage_key), 404);
        return response()->file($disk->path($a->storage_key), ['Content-Type' => $a->mime, 'Cache-Control' => 'public, max-age=86400', 'X-Content-Type-Options' => 'nosniff', 'Content-Disposition' => 'inline']);
    }

    public function image(string $path)
    {
        abort_unless(str_starts_with($path, 'promo/') && ! str_contains($path, '..'), 404);
        $img = ProductImage::where('path', $path)->first();
        abort_unless($img, 404);
        $disk = Storage::disk('local');
        abort_unless($disk->exists($path), 404);
        return response()->file($disk->path($path), ['Cache-Control' => 'public, max-age=604800', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function creator(string $slug)
    {
        $prof = CreatorProfile::with('user.school')->where('slug', $slug)->firstOrFail();
        $products = Product::where('creator_id', $prof->user_id)->where('status', 'tayang')->with(['level', 'grade', 'subject', 'topic', 'vocational', 'creator.creatorProfile', 'published'])->orderByDesc('published_at')->get();
        return [
            'profile' => ['name' => $prof->display_name, 'slug' => $prof->slug, 'affiliation' => $prof->affiliation, 'bio' => $prof->bio, 'portfolio_url' => $prof->portfolio_url,
                'verified' => $prof->verification === 'terverifikasi', 'school' => $prof->user->school?->name, 'since' => $prof->created_at?->toIso8601String()],
            'stats' => ['products' => $products->count(), 'acquisitions' => (int) $products->sum('acquisitions'), 'rating' => round((float) $products->where('rating_count', '>', 0)->avg('rating_avg'), 1)],
            'products' => $products->map(fn ($p) => Present::card($p)),
        ];
    }

    /** Laporan pelanggaran/aduan (MK-SL-05, AT-12). */
    public function report(Request $r, string $slug)
    {
        $p = Product::where('slug', $slug)->firstOrFail();
        $u = $this->user();
        $data = $r->validate([
            'kind' => 'required|in:hak_cipta,mutu,paket_rusak,ulasan,transaksi,lainnya',
            'description' => 'required|string|min:15|max:3000',
            'evidence_url' => 'nullable|url|max:255',
            'name' => $u ? 'nullable' : 'required|string|max:120',
            'email' => $u ? 'nullable' : 'required|email|max:160',
        ], ['description.min' => 'Jelaskan aduan minimal 15 karakter.']);
        $case = ModerationCase::create([
            'code' => Commerce::code('AD'), 'product_id' => $p->id, 'reporter_id' => $u?->id, 'reporter_name' => $u?->name ?? $data['name'], 'reporter_email' => $u?->email ?? $data['email'],
            'kind' => $data['kind'], 'description' => $data['description'], 'evidence_url' => $data['evidence_url'] ?? null, 'status' => 'baru',
            'history' => [['t' => now()->toIso8601String(), 'by' => $u?->name ?? $data['name'], 'text' => 'Aduan dibuat.']],
        ]);
        AuditEvent::log('aduan_dibuat', $case, ['product_id' => $p->id, 'kind' => $data['kind']]);
        foreach (User::whereIn('role', ['kurator', 'admin'])->pluck('id') as $id) {
            InboxNotification::send($id, 'Aduan baru: '.$p->title, Str::limit($data['description'], 120), '/akun/aduan/'.$case->id);
        }
        return ['ok' => true, 'code' => $case->code];
    }

    public function webhook(Request $r)
    {
        $res = Commerce::handleWebhook($r);
        return response()->json(['message' => $res['message'], 'result' => $res['result'] ?? null], $res['status']);
    }

    public function publicKey()
    {
        return ['algorithm' => 'Ed25519', 'key_id' => LicenseFile::keyId(), 'public_key' => LicenseFile::publicKey()];
    }

    public function licenses()
    {
        return LicensePolicy::orderBy('id')->get(['code', 'name', 'scope', 'summary', 'terms', 'device_limit', 'duration_days', 'upgrade_policy', 'paid', 'active', 'stage']);
    }
}
