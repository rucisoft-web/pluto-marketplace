<?php

namespace App\Services;

use App\Models\AuditEvent;
use App\Models\EducationLevel;
use App\Models\Entitlement;
use App\Models\Grade;
use App\Models\InboxNotification;
use App\Models\ListingTaxonomy;
use App\Models\MediaVersion;
use App\Models\PriceOption;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Review;
use App\Models\Subject;
use App\Models\TaxonomyAlias;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Alur karya: Draf → Diajukan → Validasi otomatis → Dalam kurasi → Revisi/Ditolak/Disetujui → Tayang
 * → Ditangguhkan/Ditarik/Diarsipkan (spesifikasi bagian 2 & 6).
 */
class Workflow
{
    public const PRODUCT_STATUS = [
        'draf' => 'Draf', 'kurasi' => 'Dalam kurasi', 'revisi' => 'Revisi diminta', 'ditolak' => 'Ditolak', 'tayang' => 'Tayang',
        'ditangguhkan' => 'Ditangguhkan', 'ditarik' => 'Ditarik', 'diarsipkan' => 'Diarsipkan',
    ];
    public const VERSION_STATUS = [
        'draf' => 'Draf', 'validasi_gagal' => 'Validasi gagal', 'kurasi' => 'Dalam kurasi', 'revisi' => 'Revisi diminta', 'ditolak' => 'Ditolak',
        'disetujui' => 'Disetujui', 'terbit' => 'Terbit', 'diganti' => 'Versi lama', 'ditarik' => 'Ditarik',
    ];

    // ------------------------------------------------------------------ paket

    /** Simpan paket ke penyimpanan privat. Mengembalikan [key, hash, size]. */
    public static function storePackage(int $productId, string $tmp): array
    {
        $hash = hash_file('sha256', $tmp);
        $key = 'packages/p'.$productId.'/'.$hash.'.pluto';
        $disk = Storage::disk('local');
        if (! $disk->exists($key)) {
            $stream = fopen($tmp, 'r');
            $disk->put($key, $stream);
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
        return [$key, $hash, filesize($tmp)];
    }

    /**
     * Unggah .pluto atau kiriman Studio (MK-UP-01). Bila media_id sama dengan karya milik kreator yang sudah ada,
     * paket menjadi versi baru karya tersebut (atau mengganti paket draf yang sedang disusun).
     */
    public static function receivePackage(User $creator, string $tmp, string $originalName, string $source, array $hints = []): MediaVersion
    {
        $result = (new PackageInspector())->inspect($tmp, $originalName);
        $m = $result['manifest'] ?? [];
        $mediaId = $m['media_id'] ?? null;

        return DB::transaction(function () use ($creator, $tmp, $originalName, $source, $result, $m, $mediaId, $hints) {
            $product = $mediaId ? Product::where('creator_id', $creator->id)->where('media_id', $mediaId)->first() : null;
            if (! empty($hints['product_id'])) {
                $product = Product::where('creator_id', $creator->id)->findOrFail($hints['product_id']);
            }
            $version = null;
            if ($product) {
                $version = $product->versions()->first();
                if (! $version || ! $version->editable()) {
                    $version = self::newVersion($product, $creator, false);
                }
            } else {
                $product = Product::create([
                    'creator_id' => $creator->id, 'school_id' => $creator->school_id, 'media_id' => $mediaId,
                    'slug' => self::uniqueSlug($m['title'] ?? pathinfo($originalName, PATHINFO_FILENAME)),
                    'status' => 'draf', 'title' => $m['title'] ?? pathinfo($originalName, PATHINFO_FILENAME),
                ]);
                $version = MediaVersion::create(['product_id' => $product->id, 'number' => 1, 'label' => '1.0', 'source' => $source, 'status' => 'draf']);
                self::prefillFromManifest($version, $m);
                // harga awal: gratis
                PriceOption::create(['media_version_id' => $version->id, 'license_policy_id' => \App\Models\LicensePolicy::where('code', 'gratis')->value('id'), 'amount' => 0]);
            }
            if ($mediaId && ! $product->media_id) {
                $product->update(['media_id' => $mediaId]);
            }
            self::applyPackage($version, $tmp, $originalName, $source, $result);
            $product->update(['latest_version_id' => $version->id]);
            AuditEvent::log($source === 'studio' ? 'kiriman_studio' : 'unggah_paket', $version, ['product_id' => $product->id, 'lulus' => $result['passed'], 'hash' => $version->package_hash], $creator);
            return $version->fresh();
        });
    }

    public static function applyPackage(MediaVersion $v, string $tmp, string $originalName, string $source, ?array $result = null): void
    {
        $result ??= (new PackageInspector())->inspect($tmp, $originalName);
        [$key, $hash, $size] = self::storePackage($v->product_id, $tmp);
        $s = $result['stats'];
        $v->fill([
            'source' => $source, 'package_key' => $key, 'package_hash' => $hash, 'package_size' => $size, 'original_name' => Str::limit($originalName, 180, ''),
            'manifest' => $result['manifest'], 'schema_version' => $result['manifest']['schema_version'] ?? null,
            'min_player_version' => $result['manifest']['minimum_player_version'] ?? '1.0',
            'page_count' => $s['page_count'], 'activity_count' => $s['activity_count'], 'video_count' => $s['video_count'], 'video_seconds' => $s['video_seconds'],
            'audio_count' => $s['audio_count'], 'interaction_types' => $s['interaction_types'], 'page_index' => $s['page_index'],
            'validation' => ['passed' => $result['passed'], 'findings' => $result['findings'], 'checked_at' => $result['checked_at']],
            'status' => $result['passed'] ? ($v->status === 'validasi_gagal' ? 'draf' : $v->status) : 'validasi_gagal',
        ]);
        // pratinjau lama tidak berlaku bila halamannya tidak ada lagi
        $ids = array_column($s['page_index'], 'id');
        $v->preview_pages = array_values(array_intersect((array) ($v->preview_pages ?? []), $ids)) ?: array_slice(array_values(array_map(fn ($p) => $p['id'], array_filter($s['page_index'], fn ($p) => ! empty($p['activities'])))), 0, 2);
        if (! $v->preview_pages && $ids) {
            $v->preview_pages = [$ids[0]];
        }
        $v->save();
    }

    /** Isi metadata katalog dari manifest (judul, deskripsi, tujuan, klasifikasi). */
    public static function prefillFromManifest(MediaVersion $v, array $m): void
    {
        $level = EducationLevel::where('code', strtoupper((string) ($m['jenjang'] ?? 'SD')))->first();
        $grade = $level ? Grade::where('education_level_id', $level->id)->where('number', (int) ($m['grade'] ?? 0))->first() : null;
        $subject = $level ? Taxonomy::findSubject($level->id, (string) ($m['subject'] ?? '')) : null;
        $topic = null;
        if ($subject && ! empty($m['topic'])) {
            $topic = Topic::where('subject_id', $subject->id)->where('name', $m['topic'])->first();
        }
        $desc = (string) ($m['description'] ?? '');
        $v->fill([
            'title' => $m['title'] ?? null,
            'short_description' => Str::limit($desc, 200),
            'description' => $desc,
            'education_level_id' => $level?->id, 'grade_id' => $grade?->id, 'subject_id' => $subject?->id, 'topic_id' => $topic?->id,
            'objectives' => array_values(array_filter((array) ($m['learning_objectives'] ?? []))),
            'duration_minutes' => $m['duration_minutes'] ?? null,
            'keywords' => $m['topic'] ?? null,
            'sources' => array_map(fn ($s) => ['title' => $s['title'] ?? '', 'author' => $s['author'] ?? '', 'rights' => $s['rights'] ?? '', 'attribution' => $s['attribution'] ?? ''], (array) ($m['sources'] ?? [])),
            'third_party_assets' => array_values(array_filter(array_map(fn ($a) => in_array($a['rights'] ?? '', ['lisensi_terbuka', 'izin_tertulis', 'kutipan_wajar', 'domain_publik']) ? ['path' => $a['path'], 'rights' => $a['rights'], 'attribution' => $a['attribution'] ?? ''] : null, (array) ($m['assets'] ?? [])))),
        ]);
        $v->save();
    }

    public static function uniqueSlug(string $title): string
    {
        $base = Str::slug($title) ?: 'materi';
        $slug = Str::limit($base, 150, '');
        $i = 2;
        while (Product::where('slug', $slug)->exists()) {
            $slug = Str::limit($base, 150, '').'-'.$i++;
        }
        return $slug;
    }

    /** Buat versi baru dari versi terakhir (metadata, gambar, harga ikut disalin; paket boleh diganti). */
    public static function newVersion(Product $p, User $actor, bool $log = true): MediaVersion
    {
        $prev = $p->versions()->first();
        $n = ($prev->number ?? 0) + 1;
        $data = $prev ? collect($prev->getAttributes())->except(['id', 'number', 'label', 'status', 'validation', 'submitted_at', 'decided_at', 'published_at', 'created_at', 'updated_at', 'changelog'])->all() : [];
        $v = new MediaVersion();
        $v->setRawAttributes($data); // salin nilai mentah (JSON tetap utuh, tidak dienkode dua kali)
        $v->product_id = $p->id;
        $v->number = $n;
        $v->label = '1.'.($n - 1);
        $v->status = 'draf';
        $v->source = $prev->source ?? 'unggah';
        $v->save();
        if ($prev) {
            foreach ($prev->images as $img) {
                ProductImage::create(['media_version_id' => $v->id, 'kind' => $img->kind, 'path' => $img->path, 'alt_text' => $img->alt_text, 'sort' => $img->sort]);
            }
            foreach ($prev->prices as $po) {
                PriceOption::create(['media_version_id' => $v->id, 'license_policy_id' => $po->license_policy_id, 'amount' => $po->amount, 'currency' => $po->currency, 'active' => $po->active]);
            }
        }
        $p->update(['latest_version_id' => $v->id]);
        if ($log) {
            AuditEvent::log('versi_baru', $v, ['product_id' => $p->id, 'label' => $v->label], $actor);
        }
        return $v;
    }

    // ------------------------------------------------------------------ pengajuan

    /** Daftar kekurangan sebelum diajukan (MK-UP-10). */
    public static function missing(MediaVersion $v): array
    {
        $miss = [];
        if (! $v->package_key) {
            $miss[] = 'Paket .pluto belum diunggah.';
        }
        foreach (['title' => 'Judul', 'short_description' => 'Deskripsi singkat', 'description' => 'Deskripsi lengkap', 'education_level_id' => 'Jenjang', 'grade_id' => 'Kelas utama', 'subject_id' => 'Mata pelajaran utama'] as $k => $l) {
            if (empty($v->$k)) {
                $miss[] = $l.' belum diisi.';
            }
        }
        if ($v->education_level_id && EducationLevel::find($v->education_level_id)?->code === 'SMK' && ! $v->vocational_field_id && Subject::find($v->subject_id)?->group !== 'umum') {
            $miss[] = 'Program/konsentrasi keahlian SMK belum dipilih.';
        }
        if (empty($v->objectives)) {
            $miss[] = 'Tujuan pembelajaran belum diisi.';
        }
        if (! $v->prices()->where('active', true)->exists()) {
            $miss[] = 'Pilihan harga & lisensi belum ditentukan.';
        }
        if (! $v->images()->where('kind', 'sampul')->exists()) {
            $miss[] = 'Gambar sampul belum diunggah.';
        }
        if (empty($v->preview_pages)) {
            $miss[] = 'Halaman contoh untuk pratinjau belum dipilih.';
        }
        if (! $v->rights_declared) {
            $miss[] = 'Pernyataan hak/izin atas karya belum dicentang.';
        }
        if ($v->number > 1 && ! $v->changelog) {
            $miss[] = 'Catatan perubahan versi belum diisi.';
        }
        return $miss;
    }

    public static function submit(MediaVersion $v, User $actor): MediaVersion
    {
        if (! $v->editable()) {
            throw ValidationException::withMessages(['status' => 'Versi ini tidak dapat diajukan pada status '.(self::VERSION_STATUS[$v->status] ?? $v->status).'.']);
        }
        if ($miss = self::missing($v)) {
            throw ValidationException::withMessages(['missing' => $miss]);
        }
        $p = $v->product;
        // validasi otomatis ulang atas paket tersimpan
        $result = (new PackageInspector())->inspect(Storage::disk('local')->path($v->package_key), $v->original_name ?: 'paket.pluto');
        $v->validation = ['passed' => $result['passed'], 'findings' => $result['findings'], 'checked_at' => $result['checked_at']];
        $v->submitted_at = now();
        if (! $result['passed']) {
            $v->status = 'validasi_gagal';
            $v->save();
            Review::create(['media_version_id' => $v->id, 'product_id' => $p->id, 'decision' => 'validasi_gagal', 'reason' => collect($result['findings'])->where('level', 'error')->pluck('message')->unique()->implode(' '), 'evidence' => ['findings' => $result['findings']]]);
            InboxNotification::send($p->creator_id, 'Validasi otomatis gagal: '.$v->title, 'Perbaiki paket sesuai catatan teknis lalu ajukan kembali.', '/akun/karya/'.$p->id);
            AuditEvent::log('validasi_gagal', $v, ['product_id' => $p->id], $actor);
            return $v;
        }
        $v->status = 'kurasi';
        $v->save();
        Review::create(['media_version_id' => $v->id, 'product_id' => $p->id, 'decision' => 'validasi_lulus', 'reason' => 'Validasi otomatis lulus.', 'evidence' => ['package_hash' => $v->package_hash]]);
        if (! in_array($p->status, ['tayang', 'ditangguhkan'], true)) {
            $p->update(['status' => 'kurasi', 'title' => $v->title]);
        }
        PreviewBuilder::build($v);
        AuditEvent::log('ajukan_kurasi', $v, ['product_id' => $p->id, 'label' => $v->label], $actor);
        foreach (User::whereIn('role', ['kurator'])->pluck('id') as $cid) {
            InboxNotification::send($cid, 'Karya baru menunggu kurasi', $v->title.' (versi '.$v->label.')', '/akun/kurasi/'.$v->id);
        }
        return $v;
    }

    // ------------------------------------------------------------------ kurasi

    public static function decide(MediaVersion $v, User $curator, string $decision, ?string $reason, array $checklist = []): MediaVersion
    {
        if ($v->status !== 'kurasi') {
            throw ValidationException::withMessages(['status' => 'Versi ini tidak sedang dalam kurasi.']);
        }
        $p = $v->product;
        if ($p->creator_id === $curator->id) {
            throw ValidationException::withMessages(['decision' => 'Kurator tidak boleh mengkurasi karyanya sendiri.']);
        }
        if (in_array($decision, ['revisi', 'tolak'], true) && trim((string) $reason) === '') {
            throw ValidationException::withMessages(['reason' => 'Tuliskan alasan/catatan terarah untuk guru.']);
        }
        if ($decision === 'setujui') {
            $pp = $v->preview;
            if (! $pp || $pp->status !== 'siap') {
                throw ValidationException::withMessages(['decision' => 'Pratinjau belum berhasil dibuat. Minta revisi halaman contoh.']);
            }
            if (empty($checklist['pratinjau_diuji'])) {
                throw ValidationException::withMessages(['decision' => 'Centang "Pratinjau sudah dicoba dan berfungsi" sebelum menyetujui.']);
            }
        }
        DB::transaction(function () use ($v, $p, $curator, $decision, $reason, $checklist) {
            Review::create(['media_version_id' => $v->id, 'product_id' => $p->id, 'actor_id' => $curator->id, 'decision' => $decision, 'reason' => $reason, 'checklist' => $checklist,
                'evidence' => ['package_hash' => $v->package_hash, 'version' => $v->label, 'validation_passed' => $v->validation['passed'] ?? null]]);
            $v->decided_at = now();
            if ($decision === 'setujui') {
                $v->status = 'disetujui';
                $v->save();
                self::publish($v, $curator);
                InboxNotification::send($p->creator_id, 'Karya disetujui dan tayang', $v->title.' versi '.$v->label.' kini tampil di katalog.', '/materi/'.$p->slug);
            } elseif ($decision === 'revisi') {
                $v->status = 'revisi';
                $v->save();
                if ($p->status === 'kurasi') {
                    $p->update(['status' => 'revisi']);
                }
                InboxNotification::send($p->creator_id, 'Kurator meminta revisi', $v->title.': '.Str::limit($reason, 140), '/akun/karya/'.$p->id);
            } elseif ($decision === 'tolak') {
                $v->status = 'ditolak';
                $v->save();
                if ($p->status === 'kurasi') {
                    $p->update(['status' => 'ditolak']);
                }
                InboxNotification::send($p->creator_id, 'Karya ditolak', $v->title.': '.Str::limit($reason, 140), '/akun/karya/'.$p->id);
            }
            AuditEvent::log('kurasi_'.$decision, $v, ['product_id' => $p->id, 'reason' => $reason], $curator);
        });
        return $v->fresh();
    }

    /** Tayangkan versi yang disetujui. Versi terbit sebelumnya menjadi "versi lama" (tetap dapat diakses pembelinya). */
    public static function publish(MediaVersion $v, ?User $actor = null): void
    {
        $p = $v->product;
        if ($p->published_version_id && $p->published_version_id !== $v->id) {
            MediaVersion::where('id', $p->published_version_id)->update(['status' => 'diganti']);
        }
        $v->update(['status' => 'terbit', 'published_at' => now()]);
        $prices = $v->prices()->where('active', true)->get();
        $paid = $prices->where('amount', '>', 0);
        $cover = $v->images()->where('kind', 'sampul')->first();
        $p->update([
            'status' => in_array($p->status, ['ditangguhkan', 'ditarik'], true) ? $p->status : 'tayang',
            'published_version_id' => $v->id, 'title' => $v->title, 'short_description' => $v->short_description,
            'education_level_id' => $v->education_level_id, 'grade_id' => $v->grade_id, 'subject_id' => $v->subject_id, 'topic_id' => $v->topic_id,
            'vocational_field_id' => $v->vocational_field_id,
            'is_free' => $prices->contains(fn ($x) => $x->amount == 0), 'price_min' => (int) ($paid->min('amount') ?? 0),
            'interaction_types' => $v->interaction_types, 'has_video' => $v->video_count > 0, 'cover_path' => $cover?->path,
            'published_at' => $p->published_at ?? now(),
        ]);
        self::syncTaxonomies($p, $v);
        if ($v->number > 1) {
            // beri tahu pemegang hak versi lama bahwa versi baru tersedia
            $owners = Entitlement::where('product_id', $p->id)->where('status', 'aktif')->pluck('user_id')->unique();
            foreach ($owners as $uid) {
                InboxNotification::send($uid, 'Versi baru tersedia: '.$v->title, 'Versi '.$v->label.' sudah terbit. Versi yang Anda peroleh tetap dapat diunduh.', '/akun/pustaka');
            }
        }
        AuditEvent::log('tayang', $v, ['product_id' => $p->id, 'label' => $v->label], $actor);
    }

    public static function syncTaxonomies(Product $p, MediaVersion $v): void
    {
        ListingTaxonomy::where('product_id', $p->id)->delete();
        ListingTaxonomy::create(['product_id' => $p->id, 'education_level_id' => $v->education_level_id, 'grade_id' => $v->grade_id, 'subject_id' => $v->subject_id,
            'topic_id' => $v->topic_id, 'vocational_field_id' => $v->vocational_field_id, 'is_primary' => true]);
        foreach ((array) ($v->extra_classifications ?? []) as $x) {
            $g = isset($x['grade_id']) ? Grade::find($x['grade_id']) : null;
            $s = isset($x['subject_id']) ? Subject::find($x['subject_id']) : null;
            $lvl = $g?->education_level_id ?? $s?->education_level_id;
            if (! $lvl) {
                continue;
            }
            if ($g && $s && $g->education_level_id !== $s->education_level_id) {
                continue;
            }
            ListingTaxonomy::create(['product_id' => $p->id, 'education_level_id' => $lvl, 'grade_id' => $g?->id, 'subject_id' => $s?->id ?? $v->subject_id, 'topic_id' => null, 'vocational_field_id' => $v->vocational_field_id, 'is_primary' => false]);
        }
    }

    // ------------------------------------------------------------------ pasca tayang

    public static function moderate(Product $p, User $actor, string $action, string $reason, ?int $caseId = null): void
    {
        $map = ['tangguhkan' => 'ditangguhkan', 'tarik' => 'ditarik', 'pulihkan' => 'tayang', 'arsipkan' => 'diarsipkan'];
        if (! isset($map[$action])) {
            throw ValidationException::withMessages(['action' => 'Tindakan tidak dikenal.']);
        }
        if ($action === 'pulihkan' && ! $p->published_version_id) {
            throw ValidationException::withMessages(['action' => 'Produk belum memiliki versi terbit.']);
        }
        $from = $p->status;
        $p->update(['status' => $map[$action]]);
        if ($p->published_version_id) {
            Review::create(['media_version_id' => $p->published_version_id, 'product_id' => $p->id, 'actor_id' => $actor->id, 'decision' => $action, 'reason' => $reason, 'evidence' => ['case_id' => $caseId, 'from' => $from]]);
        }
        if ($action === 'tarik' && $p->published_version_id) {
            MediaVersion::where('id', $p->published_version_id)->update(['status' => 'ditarik']);
        }
        if ($action === 'pulihkan' && $p->published_version_id) {
            MediaVersion::where('id', $p->published_version_id)->where('status', 'ditarik')->update(['status' => 'terbit']);
        }
        if ($p->creator_id !== $actor->id) {
            InboxNotification::send($p->creator_id, 'Status karya berubah: '.(self::PRODUCT_STATUS[$map[$action]] ?? $map[$action]), $p->title.' — '.$reason, '/akun/karya/'.$p->id);
        }
        AuditEvent::log('produk_'.$action, $p, ['from' => $from, 'reason' => $reason, 'case_id' => $caseId], $actor);
    }
}
