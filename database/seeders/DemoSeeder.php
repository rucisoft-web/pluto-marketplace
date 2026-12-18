<?php

namespace Database\Seeders;

use App\Models\AuditEvent;
use App\Models\CollectionItem;
use App\Models\CreatorProfile;
use App\Models\DownloadLog;
use App\Models\Entitlement;
use App\Models\LicensePolicy;
use App\Models\MediaVersion;
use App\Models\ModerationCase;
use App\Models\Order;
use App\Models\PaymentEvent;
use App\Models\Payout;
use App\Models\PriceOption;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductStat;
use App\Models\Rating;
use App\Models\School;
use App\Models\SchoolDevice;
use App\Models\SellerLedger;
use App\Models\Setting;
use App\Models\Topic;
use App\Models\User;
use App\Services\Commerce;
use App\Services\Payments\SimulasiGateway;
use App\Services\Ratings;
use App\Services\Workflow;
use Carbon\Carbon;
use Database\Seeders\Demo\CoverArt;
use Database\Seeders\Demo\LessonPackage;
use Database\Seeders\Demo\LessonSpecs;
use Illuminate\Database\Seeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use ZipArchive;

/**
 * Data contoh Pluto Marketplace:
 * - 20 Pluto Media dari Pluto Studio (guru & sekolah yang sama dengan data contoh Studio)
 * - 19 materi baru SMP/SMA/SMK/SD (Koding & KA) dalam berbagai status kurasi
 * - 6 sekolah dengan pengelola (pembeli sekolah) dan banyak guru, kurator, admin, pembeli individu
 * - pesanan, pembayaran, hak unduh, ulasan, ledger kreator, pencairan, aduan, statistik
 *
 *   php artisan migrate:fresh --seed --force
 */
class DemoSeeder extends Seeder
{
    public const PASSWORD = 'PlutoDemo2026';

    private array $users = [];
    private array $products = [];
    private Carbon $base;

    public static function demoMediaId(string $title): string
    {
        $h = md5('pluto-demo-media|'.mb_strtolower(trim($title)));
        return substr($h, 0, 8).'-'.substr($h, 8, 4).'-4'.substr($h, 13, 3).'-a'.substr($h, 17, 3).'-'.substr($h, 20, 12);
    }

    private function at(int $daysAgo, int $hour = 9, int $min = 0): Carbon
    {
        return $this->base->copy()->subDays($daysAgo)->setTime($hour, $min);
    }

    private function travel(?Carbon $t): void
    {
        Carbon::setTestNow($t);
    }

    private function slugName(string $name): string
    {
        $n = preg_replace('/,.*$/', '', $name);
        $parts = array_values(array_filter(explode(' ', Str::lower(Str::ascii($n)))));
        if (count($parts) === 1) {
            return preg_replace('/[^a-z.]/', '', $parts[0]);
        }
        return preg_replace('/[^a-z.]/', '', $parts[0].'.'.end($parts));
    }

    private function user(string $name, string $email, string $role, ?School $school = null, ?string $schoolRole = null): User
    {
        $u = User::updateOrCreate(['email' => $email], ['name' => $name, 'password' => self::PASSWORD, 'role' => $role, 'school_id' => $school?->id, 'school_role' => $schoolRole, 'status' => 'aktif']);
        if ($role === 'guru' && ! $u->creatorProfile) {
            $slug = Str::slug(preg_replace('/,.*$/', '', $name));
            $i = 2;
            $s = $slug;
            while (CreatorProfile::where('slug', $s)->exists()) {
                $s = $slug.'-'.$i++;
            }
            CreatorProfile::create(['user_id' => $u->id, 'display_name' => $name, 'slug' => $s, 'affiliation' => $school?->name]);
            $u->load('creatorProfile');
        }
        return $this->users[$email] = $u;
    }

    public function run(): void
    {
        $this->base = now()->startOfDay();
        $this->command?->info('Membuat data contoh Pluto Marketplace…');
        $this->call(TaxonomySeeder::class);
        foreach (['commission_percent' => '20', 'payment_fee_percent' => '0', 'admin_fee' => '0', 'hold_days' => '7', 'payout_minimum' => '50000', 'paid_enabled' => '1'] as $k => $v) {
            Setting::put($k, $v);
        }
        $this->travel($this->at(120));
        $this->people();
        $this->command?->info('  Menayangkan 20 Pluto Media dari Pluto Studio…');
        $this->studioMedia();
        $this->command?->info('  Menyusun materi SMP/SMA/SMK…');
        $this->generatedMedia();
        $this->command?->info('  Membuat transaksi, ulasan, dan aktivitas…');
        $this->commerce();
        $this->revisions();
        $this->community();
        // Samakan ID media 20 karya Studio dengan data contoh Pluto Studio, agar "Kirim ke Marketplace" dari Studio
        // masuk sebagai versi baru karya yang sama (bukan karya baru).
        foreach (glob(database_path('seeders/packages/*.pluto')) as $file) {
            $p = $this->products[pathinfo($file, PATHINFO_FILENAME)] ?? null;
            $p?->fresh()->update(['media_id' => 'plm-'.self::demoMediaId($p->title)]);
        }
        $this->travel(null);
        Storage::disk('local')->makeDirectory('tmp');
        $this->command?->info('Selesai. Semua akun contoh memakai kata sandi: '.self::PASSWORD);
        $this->command?->table(['Peran', 'Email'], [
            ['Admin marketplace', 'admin@pluto-demo.id'], ['Kurator', 'kurator@pluto-demo.id'],
            ['Guru/kreator (Mengenal Pecahan)', 'rina.kartika@sdnharapan.sch.id'], ['Guru/kreator SMK Kuliner', 'ni.ariani@smkkarya.sch.id'],
            ['Pembeli sekolah (SDN Harapan Bangsa)', 'siti.rahmawati@sdnharapan.sch.id'], ['Pembeli individu', 'bayu.firmansyah@pluto-demo.id'],
        ]);
    }

    // ------------------------------------------------------------------ orang & sekolah

    private function people(): void
    {
        $this->user('Admin Marketplace Pluto', 'admin@pluto-demo.id', 'admin');
        $this->user('Dewi Kurniasih (Kurator)', 'kurator@pluto-demo.id', 'kurator');
        $this->user('Yudi Hermawan (Kurator)', 'kurator2@pluto-demo.id', 'kurator');
        $this->user('Bayu Firmansyah', 'bayu.firmansyah@pluto-demo.id', 'pembeli');
        $this->user('Anisa Rahma', 'anisa.rahma@pluto-demo.id', 'pembeli');
        $laras = $this->user('Laras Wening, S.Kom.', 'laras.wening@pluto-demo.id', 'guru');
        $laras->creatorProfile->update(['affiliation' => 'Kreator mandiri · Komunitas Guru Koding', 'bio' => 'Pengembang materi koding unplugged untuk SD. Pernah mengajar di sekolah dasar selama 8 tahun.']);

        // [nama, npsn, jenjang, kota, provinsi, kode, domain, pengelola, guru[]]
        $schools = [
            ['SD Negeri Harapan Bangsa', '90000001', 'SD', 'Kota Bandung', 'Jawa Barat', 'HARAPAN1', 'sdnharapan.sch.id', 'Siti Rahmawati, S.Pd.',
                ['Rina Kartika, S.Pd.', 'Ahmad Fauzi, S.Pd.', 'Bambang Sutrisno, S.Pd.', 'Nur Aini, S.Pd.', 'Yohanes Pratama, S.Pd.', 'Lestari Wulandari, S.Pd.']],
            ['SD Muhammadiyah Cendekia', '90000002', 'SD', 'Kota Yogyakarta', 'DI Yogyakarta', 'CENDEKIA', 'sdcendekia.sch.id', 'Hadi Prasetyo, M.Pd.',
                ['Maya Sari, S.Pd.', 'Dimas Anggara, S.Pd.', 'Fitri Handayani, S.Pd.', 'Rudi Hartono, S.Pd.', 'Ayu Lestari, S.Pd.', 'Galih Wicaksono, S.Pd.']],
            ['SD Negeri Tunas Nusantara', '90000003', 'SD', 'Kota Makassar', 'Sulawesi Selatan', 'TUNASNUS', 'sdntunas.sch.id', 'Andi Baso Mappanyukki, S.Pd.',
                ['Kartini Daeng Ngai, S.Pd.', 'Yusuf Rahman, S.Pd.', 'Putri Ayuningsih, S.Pd.', 'Irwan Saputra, S.Pd.', 'Sri Wahyuni, S.Pd.', 'Michael Tandi, S.Pd.']],
            [LessonSpecs::SMP['name'], '90000004', 'SMP', 'Kota Semarang', 'Jawa Tengah', 'CAHAYA07', LessonSpecs::SMP['domain'], 'Endang Purwanti, M.Pd.',
                ['Rizky Ramadhan, S.Pd.', 'Wulan Septiani, S.Si.', 'Agus Setiawan, S.Pd.', 'Nadia Paramitha, S.Pd.', 'Hendra Gunawan, S.Kom.', 'Ratna Dewi, S.Pd.']],
            [LessonSpecs::SMA['name'], '90000005', 'SMA', 'Kota Malang', 'Jawa Timur', 'BINA2026', LessonSpecs::SMA['domain'], 'Suryono, M.Pd.',
                ['Dian Puspitasari, S.Pd.', 'Fajar Nugroho, S.Si.', 'Larasati Kusuma, S.Pd.', 'Teguh Prasetya, S.Pd.', 'Melati Anggraini, S.Pd.', 'Arif Hidayat, S.Pd.']],
            [LessonSpecs::SMK['name'], '90000006', 'SMK', 'Kota Denpasar', 'Bali', 'KARYA011', LessonSpecs::SMK['domain'], 'I Made Sudarsana, M.Pd.',
                ['Ni Luh Putu Ariani, S.Pd.', 'I Ketut Wirawan, S.Pd.', 'Komang Adi Saputra, S.Kom.', 'Ni Kadek Yuliani, S.E.', 'I Gede Darmawan, S.T.']],
        ];
        foreach ($schools as [$name, $npsn, $jenjang, $city, $prov, $code, $domain, $manager, $teachers]) {
            $s = School::updateOrCreate(['npsn' => $npsn], ['name' => $name, 'jenjang' => $jenjang, 'city' => $city, 'province' => $prov, 'address' => $city.', '.$prov, 'join_code' => $code, 'verified' => true, 'status' => 'aktif']);
            // Siti Rahmawati sekaligus guru kreator (Rangkaian Listrik Sederhana) dan pengelola sekolah
            $managerIsCreator = $manager === 'Siti Rahmawati, S.Pd.';
            $this->user($manager, $this->slugName($manager).'@'.$domain, $managerIsCreator ? 'guru' : 'pembeli', $s, 'pengelola');
            foreach ($teachers as $t) {
                $this->user($t, $this->slugName($t).'@'.$domain, 'guru', $s, 'guru');
            }
            $brands = ['Hisense', 'Maxhub', 'Samsung Flip', 'Polytron', 'ViewSonic'];
            $rooms = $jenjang === 'SD' ? ['Kelas 1A', 'Kelas 2A', 'Kelas 3A', 'Kelas 4A', 'Kelas 5A', 'Kelas 6A'] : ['Ruang 7A', 'Ruang 8B', 'Lab IPA', 'Lab Komputer', 'Aula'];
            foreach ($rooms as $i => $room) {
                SchoolDevice::firstOrCreate(['school_id' => $s->id, 'name' => 'IFP '.$room], ['brand' => $brands[$i % 5], 'os' => $i === 4 ? 'Windows' : 'Android', 'player_version' => $i === 2 && $jenjang === 'SD' ? '0.9' : '1.0', 'location' => $room, 'status' => 'aktif']);
            }
        }
        // verifikasi & identitas pembayaran kreator
        $banks = ['BRI', 'BNI', 'Mandiri', 'BCA', 'BSI', 'Bank Jateng', 'BPD Bali'];
        foreach (User::where('role', 'guru')->with('creatorProfile')->get() as $i => $u) {
            $pending = in_array($u->email, ['lestari.wulandari@sdnharapan.sch.id', 'ratna.dewi@smpcahaya.sch.id', 'melati.anggraini@smabina.sch.id'], true);
            $u->creatorProfile->update([
                'verification' => $pending ? 'menunggu' : 'terverifikasi', 'verified_at' => $pending ? null : now(),
                'bank_name' => $banks[$i % count($banks)], 'bank_account_name' => preg_replace('/,.*$/', '', $u->name), 'bank_account_no' => (string) (1234500000 + $i * 7919),
                'bio' => $u->creatorProfile->bio ?? 'Guru di '.($u->school?->name ?? '-').'. Menyusun materi interaktif IFP dengan Pluto Studio.',
            ]);
        }
    }

    // ------------------------------------------------------------------ 20 Pluto Media dari Studio

    private const SD_PRICES = [
        'Mengenal Pecahan' => ['sekolah' => 45000, 'individu' => 15000],
        'Penjumlahan sampai 20' => ['sekolah' => 25000],
        'Colors and Shapes' => ['sekolah' => 25000, 'individu' => 10000],
        'Kata Benda, Kata Kerja, dan Kata Sifat' => ['sekolah' => 25000],
        'Perkalian sebagai Penjumlahan Berulang' => ['sekolah' => 30000, 'individu' => 12000],
        'Gaya di Sekitar Kita' => ['sekolah' => 35000, 'individu' => 15000],
        'Menentukan Ide Pokok Paragraf' => ['sekolah' => 30000],
        'Keragaman Budaya Indonesia' => ['sekolah' => 40000, 'individu' => 15000],
        'Luas Persegi Panjang dan Segitiga' => ['sekolah' => 30000],
        'Rangkaian Listrik Sederhana' => ['sekolah' => 35000, 'individu' => 15000],
        'Sistem Tata Surya' => ['sekolah' => 50000, 'individu' => 20000],
        'Lingkaran: Keliling dan Luas' => ['sekolah' => 30000, 'individu' => 12000],
    ];

    private const SCHOOL_DOMAINS = ['SD Negeri Harapan Bangsa' => 'sdnharapan.sch.id', 'SD Muhammadiyah Cendekia' => 'sdcendekia.sch.id', 'SD Negeri Tunas Nusantara' => 'sdntunas.sch.id'];

    private function studioMedia(): void
    {
        $files = glob(database_path('seeders/packages/*.pluto'));
        sort($files);
        $i = 0;
        foreach ($files as $file) {
            $m = json_decode((string) $this->zipRead($file, 'manifest.json'), true);
            $email = $this->slugName($m['author']).'@'.(self::SCHOOL_DOMAINS[$m['school']] ?? 'pluto-demo.id');
            $owner = $this->users[$email] ?? null;
            if (! $owner) {
                $this->command?->warn('   Lewati '.$m['title'].': guru '.$m['author'].' tidak ditemukan.');
                continue;
            }
            $key = pathinfo($file, PATHINFO_FILENAME);
            $this->travel($this->at(110 - $i * 4, 8 + $i % 6));
            $v = Workflow::receivePackage($owner, $file, basename($file), 'studio');
            $this->complete($v, $key, self::SD_PRICES[$m['title']] ?? ['gratis' => 0], $m['subject'], $m['topic'] ?? null);
            $this->travel($this->at(108 - $i * 4, 10));
            Workflow::submit($v->fresh(), $owner);
            $this->travel($this->at(107 - $i * 4, 13 + $i % 4));
            $curator = $this->users[$i % 3 === 2 ? 'kurator2@pluto-demo.id' : 'kurator@pluto-demo.id'];
            Workflow::decide($v->fresh(), $curator, 'setujui', $this->approveNote($m['title']), $this->checklist());
            $this->products[$key] = $v->product->fresh();
            $i++;
        }
    }

    private function approveNote(string $t): string
    {
        $notes = ['Tujuan, aktivitas, dan kunci jawaban sesuai. Keterbacaan di IFP baik.', 'Interaksi seret-lepas berjalan lancar. Contoh pratinjau mewakili isi.', 'Atribusi sumber lengkap. Ejaan sudah diperiksa.', 'Layak tayang. Harga dan lisensi jelas.'];
        return $notes[crc32($t) % count($notes)];
    }

    private function checklist(): array
    {
        return ['tujuan_sesuai' => true, 'interaksi_berfungsi' => true, 'jawaban_benar' => true, 'keterbacaan_ifp' => true, 'atribusi_lengkap' => true, 'privasi_aman' => true, 'deskripsi_jujur' => true, 'pratinjau_diuji' => true];
    }

    private function zipRead(string $file, string $name): ?string
    {
        $z = new ZipArchive();
        if ($z->open($file) !== true) {
            return null;
        }
        $s = $z->getFromName($name);
        $z->close();
        return $s === false ? null : $s;
    }

    /** Lengkapi metadata katalog: topik, harga, gambar, pratinjau, hak. */
    private function complete(MediaVersion $v, string $key, array $prices, string $subjectName, ?string $topic, ?string $vocCode = null): void
    {
        if ($v->subject_id && $topic) {
            $t = Topic::firstOrCreate(['subject_id' => $v->subject_id, 'slug' => Str::slug($topic)], ['name' => Str::ucfirst($topic), 'grade_id' => $v->grade_id, 'keywords' => $topic]);
            $v->topic_id = $t->id;
        }
        if ($vocCode) {
            $v->vocational_field_id = \App\Models\VocationalField::where('code', $vocCode)->value('id');
        }
        $idx = collect($v->page_index);
        $acts = $idx->filter(fn ($p) => ! empty($p['activities']))->pluck('id')->values();
        $v->preview_pages = array_values(array_unique(array_filter([$idx->first()['id'] ?? null, $acts[0] ?? null, $acts[1] ?? null])));
        $v->preview_note = 'Contoh berisi halaman pembuka dan '.min(2, $acts->count()).' aktivitas. Paket penuh berisi '.$v->page_count.' halaman dan '.$v->activity_count.' aktivitas.';
        $v->rights_declared = true;
        $v->rights_note = 'Materi disusun sendiri oleh guru. Rujukan buku dikutip secara wajar untuk pendidikan; gambar dan audio dibuat sendiri atau berlisensi terbuka dengan atribusi.';
        $v->school_role = $v->product->school_id ? 'Disusun di '.$v->product->school?->name.' dengan izin kepala sekolah untuk dipublikasikan di Marketplace.' : null;
        $v->short_description = Str::limit($v->description, 180);
        $v->keywords = trim(($topic ?? '').', '.$subjectName);
        $v->save();
        $v->prices()->delete();
        foreach ($prices as $code => $amount) {
            PriceOption::create(['media_version_id' => $v->id, 'license_policy_id' => LicensePolicy::where('code', $code)->value('id'), 'amount' => $amount]);
        }
        $this->images($v, $key);
    }

    private function images(MediaVersion $v, string $key): void
    {
        $disk = Storage::disk('local');
        $shots = database_path('seeders/shots');
        $label = ($v->level?->code ?? '').' · '.($v->grade?->name ?? '').' · '.($v->subject?->name ?? '');
        $v->images()->delete();
        $n = 0;
        foreach ([1, 2, 3] as $k) {
            $src = $shots.'/'.$key.'-'.$k.'.jpg';
            if (! is_file($src)) {
                continue;
            }
            $path = 'promo/v'.$v->id.'/'.$key.'-'.$k.'.jpg';
            $disk->put($path, file_get_contents($src));
            $title = $v->page_index[$k === 1 ? 0 : (($k === 2 ? 1 : 2))]['title'] ?? $v->title;
            ProductImage::create(['media_version_id' => $v->id, 'kind' => $k === 1 ? 'sampul' : 'tangkapan', 'path' => $path, 'sort' => $k,
                'alt_text' => $k === 1 ? 'Halaman pembuka materi '.$v->title : 'Tangkapan layar halaman "'.$title.'" pada IFP']);
            $n++;
        }
        if (! $n) {
            $tmp = tempnam(sys_get_temp_dir(), 'cov');
            $colors = ['Matematika' => '#1769C2', 'Bahasa Indonesia' => '#E2A021', 'IPAS' => '#0B7C75', 'Bahasa Inggris' => '#B3475F'];
            CoverArt::make($tmp, $v->title, $label, $colors[$v->subject?->name] ?? '#14A39A');
            $path = 'promo/v'.$v->id.'/sampul.png';
            $disk->put($path, file_get_contents($tmp));
            @unlink($tmp);
            ProductImage::create(['media_version_id' => $v->id, 'kind' => 'sampul', 'path' => $path, 'alt_text' => 'Sampul materi '.$v->title, 'sort' => 1]);
        }
    }

    // ------------------------------------------------------------------ materi SMP/SMA/SMK baru

    private function generatedMedia(): void
    {
        $dir = storage_path('app/private/tmp');
        @mkdir($dir, 0775, true);
        $j = 0;
        foreach (LessonSpecs::all() as $s) {
            $domain = $s['school'] ? constant(LessonSpecs::class.'::'.$s['school'])['domain'] : 'pluto-demo.id';
            $owner = $this->users[$s['owner'].'@'.$domain];
            $s['author'] = $owner->name;
            $s['school'] = $owner->school?->name ?? 'Kreator mandiri';
            $s['media_id'] = (string) Str::uuid();
            $file = $dir.'/'.$s['key'].'.pluto';
            (new LessonPackage($s))->write($file, ['asset_unclear' => ! empty($s['asset_unclear'])]);
            $this->travel($this->at(70 - $j * 3, 9 + $j % 5));
            $v = Workflow::receivePackage($owner, $file, Str::slug($s['title']).'.pluto', $j % 2 ? 'unggah' : 'studio');
            $this->complete($v, $s['key'], $s['prices'], $s['subject'], $s['topic'], $s['vocational'] ?? null);
            $status = $s['status'];
            if ($status !== 'draf') {
                $this->travel($this->at(68 - $j * 3, 11));
                $v = Workflow::submit($v->fresh(), $owner);
            }
            if (in_array($status, ['tayang', 'revisi'], true) && $v->status === 'kurasi') {
                $this->travel($this->at(66 - $j * 3, 14));
                $curator = $this->users[$j % 2 ? 'kurator2@pluto-demo.id' : 'kurator@pluto-demo.id'];
                if ($status === 'tayang') {
                    Workflow::decide($v->fresh(), $curator, 'setujui', 'Materi sesuai capaian pembelajaran jenjang '.$s['jenjang'].'. Interaksi dan kunci jawaban sudah diuji.', $this->checklist());
                } else {
                    Workflow::decide($v->fresh(), $curator, 'revisi', "1. Soal kuis nomor 3: lengkapi langkah penyelesaian pada penjelasan jawaban.\n2. Tambahkan contoh kurva pada halaman konsep agar siswa SMA dapat membaca grafik.\n3. Deskripsi singkat terlalu umum; sebutkan aktivitas simulasi pasar cabai.", ['tujuan_sesuai' => true, 'jawaban_benar' => false, 'deskripsi_jujur' => false]);
                }
            }
            $this->products[$s['key']] = $v->product->fresh();
            $j++;
        }
        // contoh paket korup (AT-04): checksum tidak cocok
        $rizky = $this->users['rizky.ramadhan@smpcahaya.sch.id'];
        $spec = LessonSpecs::all()[0];
        $spec['title'] = 'Persamaan Linear Satu Variabel';
        $spec['topic'] = 'Persamaan linear satu variabel';
        $spec['grade'] = 7;
        $spec['author'] = $rizky->name;
        $spec['school'] = $rizky->school->name;
        $file = $dir.'/korup.pluto';
        (new LessonPackage($spec))->write($file, ['corrupt' => true]);
        $this->travel($this->at(3, 15));
        $v = Workflow::receivePackage($rizky, $file, 'persamaan-linear-satu-variabel.pluto', 'unggah');
        $v->update(['short_description' => 'Latihan PLSV dengan timbangan interaktif.']);
        foreach (glob($dir.'/*.pluto') as $f) {
            @unlink($f);
        }
    }

    // ------------------------------------------------------------------ transaksi

    private function pay(User $buyer, string $key, string $license, int $daysAgo, string $outcome = 'paid'): ?Order
    {
        $p = $this->products[$key]->fresh();
        $po = PriceOption::where('media_version_id', $p->published_version_id)->whereHas('policy', fn ($q) => $q->where('code', $license))->first();
        if (! $po || Commerce::holds($buyer, $p, $po->policy->scope === 'sekolah' ? 'sekolah' : null)) {
            return null;
        }
        $this->travel($this->at($daysAgo, 8 + crc32($key.$buyer->id) % 9, crc32($buyer->email) % 60));
        $o = Commerce::createOrder($buyer, $po->id, 'seed-'.$buyer->id.'-'.$key.'-'.$license);
        if ($o->total > 0 && $outcome !== 'pending') {
            $this->travel($this->at($daysAgo, 8 + crc32($key.$buyer->id) % 9, (crc32($buyer->email) % 60) + 4 > 59 ? 59 : (crc32($buyer->email) % 60) + 4));
            $payload = ['event_id' => 'sim-'.Str::uuid(), 'order_code' => $o->code, 'status' => $outcome, 'amount' => $o->total, 'reference' => $o->gateway_ref, 'sent_at' => now()->toIso8601String()];
            $body = json_encode($payload);
            $req = Request::create('/api/payment/webhook', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_PLUTO_SIGNATURE' => SimulasiGateway::sign($body)], $body);
            Commerce::handleWebhook($req, 'simulasi');
            if ($outcome === 'paid' && crc32($o->code) % 4 === 0) {
                Commerce::handleWebhook($req, 'simulasi'); // webhook ganda dari gateway — diabaikan (AT-07)
            }
        }
        return $o->fresh();
    }

    private function download(User $u, string $key, int $daysAgo): void
    {
        $p = $this->products[$key]->fresh();
        $v = MediaVersion::find($p->published_version_id);
        $e = Commerce::entitlementFor($u, $v);
        $this->travel($this->at($daysAgo, 15));
        DownloadLog::create(['entitlement_id' => $e?->id, 'user_id' => $u->id, 'product_id' => $p->id, 'media_version_id' => $v->id, 'kind' => 'paket',
            'result' => $e ? 'berhasil' : 'ditolak', 'reason' => $e ? null : 'Anda belum memiliki hak unduh untuk materi ini.', 'ip' => '10.20.'.($u->id % 200).'.'.($p->id % 200), 'user_agent' => 'Mozilla/5.0 (Linux; Android 11; IFP) Chrome/120']);
    }

    private function commerce(): void
    {
        $U = fn ($e) => $this->users[$e] = $this->users[$e]->fresh();
        $harapan = $U('siti.rahmawati@sdnharapan.sch.id');
        $cendekia = $U('hadi.prasetyo@sdcendekia.sch.id');
        $tunas = $U('andi.mappanyukki@sdntunas.sch.id');
        $smp = $U('endang.purwanti@smpcahaya.sch.id');
        $sma = $U('suryono@smabina.sch.id');
        $smk = $U('i.sudarsana@smkkarya.sch.id');
        $bayu = $U('bayu.firmansyah@pluto-demo.id');
        $anisa = $U('anisa.rahma@pluto-demo.id');

        // lisensi sekolah
        $plan = [
            [$harapan, ['mengenal-pecahan', 'sistem-tata-surya', 'keragaman-budaya-indonesia', 'perkalian-sebagai-penjumlahan-berulang', 'colors-and-shapes', 'algoritma']],
            [$cendekia, ['mengenal-pecahan', 'gaya-di-sekitar-kita', 'menentukan-ide-pokok-paragraf', 'lingkaran-keliling-dan-luas']],
            [$tunas, ['sistem-tata-surya', 'rangkaian-listrik-sederhana', 'luas-persegi-panjang-dan-segitiga', 'kata-benda-kata-kerja-dan-kata-sifat']],
            [$smp, ['pythagoras', 'pasttense', 'perdagangan']],
            [$sma, ['newton', 'periodik', 'peredaran']],
            [$smk, ['potongsayur', 'subnetting', 'jurnal']],
        ];
        foreach ($plan as $pi => [$buyer, $keys]) {
            foreach ($keys as $ki => $key) {
                $this->pay($buyer, $key, 'sekolah', 60 - $pi * 6 - $ki * 3);
            }
        }
        // lisensi individu
        foreach ([[$bayu, ['mengenal-pecahan', 'lingkaran-keliling-dan-luas', 'newton', 'pythagoras', 'colors-and-shapes']], [$anisa, ['sistem-tata-surya', 'gaya-di-sekitar-kita', 'algoritma']],
            [$U('galih.wicaksono@sdcendekia.sch.id'), ['keragaman-budaya-indonesia']], [$U('arif.hidayat@smabina.sch.id'), ['peredaran']]] as $bi => [$buyer, $keys]) {
            foreach ($keys as $ki => $key) {
                $this->pay($buyer, $key, 'individu', 45 - $bi * 5 - $ki * 4);
            }
        }
        // materi gratis diambil banyak guru
        $free = ['mengenal-huruf-vokal', 'gerak-dasar-lokomotor', 'aturan-di-rumah-dan-sekolah', 'bagian-tubuh-tumbuhan', 'makna-sila-sila-pancasila', 'permainan-tradisional-nusantara', 'my-daily-activities', 'warna-primer-dan-sekunder', 'klasifikasi', 'komputasional', 'hindubuddha', 'sanitasi', 'k3bengkel'];
        $teachers = User::where('role', 'guru')->whereNotNull('school_id')->get();
        foreach ($free as $fi => $key) {
            $lvl = $this->products[$key]->level?->code;
            foreach ($teachers->filter(fn ($t) => $t->school?->jenjang === $lvl)->take(3 + $fi % 4) as $ti => $t) {
                if ($t->id !== $this->products[$key]->creator_id) {
                    $this->pay($t, $key, 'gratis', 50 - $fi * 3 - $ti);
                }
            }
            $this->pay($bayu, $key, 'gratis', 30 - $fi);
        }
        // pesanan menunggu, gagal, kedaluwarsa, refund
        $this->pay($anisa, 'pasttense', 'individu', 0, 'pending');
        $this->pay($bayu, 'peredaran', 'individu', 9, 'failed');
        $o = $this->pay($anisa, 'subnetting', 'individu', 20, 'expired');
        $r = $this->pay($anisa, 'rangkaian-listrik-sederhana', 'individu', 25);
        $this->travel($this->at(22, 10));
        Commerce::refund($r, $U('admin@pluto-demo.id'), 'Pembeli salah memilih materi; diajukan dalam 3 hari dan belum diunduh.');

        // unduhan + percobaan tanpa hak (AT-10)
        foreach ([[$harapan, 'mengenal-pecahan'], [$U('rina.kartika@sdnharapan.sch.id'), 'sistem-tata-surya'], [$U('nur.aini@sdnharapan.sch.id'), 'mengenal-pecahan'], [$bayu, 'newton'], [$bayu, 'pythagoras'],
            [$U('ayu.lestari@sdcendekia.sch.id'), 'gaya-di-sekitar-kita'], [$smk, 'potongsayur'], [$U('ni.ariani@smkkarya.sch.id'), 'subnetting'], [$anisa, 'sistem-tata-surya'], [$U('wulan.septiani@smpcahaya.sch.id'), 'pythagoras']] as $di => [$u, $k]) {
            $this->download($u, $k, 40 - $di * 3);
        }
        $this->download($anisa, 'newton', 5);
        $this->download($U('agus.setiawan@smpcahaya.sch.id'), 'peredaran', 2);

        // saldo kreator: sebagian sudah melewati masa tahan
        SellerLedger::where('created_at', '<', $this->at(7))->update(['available_at' => \DB::raw('DATE_ADD(created_at, INTERVAL 7 DAY)')]);
        $rina = $U('rina.kartika@sdnharapan.sch.id');
        $this->travel($this->at(15, 9));
        $bal = Commerce::balance($rina->id);
        if ($bal['available'] >= 50000) {
            $po = Commerce::requestPayout($rina, 50000);
            $this->travel($this->at(13, 11));
            Commerce::processPayout($po, $U('admin@pluto-demo.id'), 'ditransfer', 'TRF-BRI-20261129-0042', 'Transfer berhasil.');
        }
        $dimas = $U('dimas.anggara@sdcendekia.sch.id');
        $this->travel($this->at(1, 16));
        $bal = Commerce::balance($dimas->id);
        if ($bal['available'] >= 50000) {
            Commerce::requestPayout($dimas, (int) (floor($bal['available'] / 1000) * 1000));
        }
    }

    // ------------------------------------------------------------------ versi baru (AT-05, AT-09)

    private function revisions(): void
    {
        $rina = $this->users['rina.kartika@sdnharapan.sch.id'];
        $dimas = $this->users['dimas.anggara@sdcendekia.sch.id'];
        $kurator = $this->users['kurator@pluto-demo.id'];

        // Mengenal Pecahan v1.1 terbit: pembeli v1.0 tetap dapat mengunduh v1.0 dan pembaruannya
        $this->travel($this->at(12, 9));
        $p = $this->products['mengenal-pecahan']->fresh();
        $file = $this->repack(database_path('seeders/packages/mengenal-pecahan.pluto'), '1.1.0', ' Versi 1.1 menambah petunjuk guru dan memperjelas langkah mewarnai pecahan.');
        $v = Workflow::receivePackage($rina, $file, 'mengenal-pecahan.pluto', 'studio');
        $v->update(['changelog' => "• Petunjuk guru pada halaman aktivitas diperjelas.\n• Deskripsi dan tujuan diperbarui sesuai masukan pembeli.", 'description' => $v->description.' Versi 1.1 menambah petunjuk guru dan memperjelas langkah mewarnai pecahan.']);
        $this->travel($this->at(12, 10));
        Workflow::submit($v->fresh(), $rina);
        $this->travel($this->at(11, 14));
        Workflow::decide($v->fresh(), $kurator, 'setujui', 'Perubahan kecil, paket lulus validasi. Pembeli versi 1.0 tetap mendapat akses.', $this->checklist());
        @unlink($file);

        // Sistem Tata Surya v1.1 menunggu kurasi
        $this->travel($this->at(1, 10));
        $file = $this->repack(database_path('seeders/packages/sistem-tata-surya.pluto'), '1.1.0', '');
        $v = Workflow::receivePackage($dimas, $file, 'sistem-tata-surya.pluto', 'studio');
        $v->update(['changelog' => "• Menambah kuis tentang planet kerdil.\n• Memperbaiki narasi video orbit."]);
        Workflow::submit($v->fresh(), $dimas);
        @unlink($file);

        // Fungsi Kuadrat ditangguhkan karena aduan mutu (AT-12)
        $p = $this->products['kuadrat']->fresh();
        $this->travel($this->at(4, 8));
        $case = ModerationCase::create(['code' => 'AD-'.now()->format('ymd').'-KQ01', 'product_id' => $p->id, 'reporter_id' => $this->users['bayu.firmansyah@pluto-demo.id']->id, 'reporter_name' => 'Bayu Firmansyah',
            'reporter_email' => 'bayu.firmansyah@pluto-demo.id', 'kind' => 'mutu', 'description' => 'Kunci jawaban kuis nomor 3 tertulis (0, −8) tetapi simulasi menampilkan angka berbeda saat c diubah. Mohon diperiksa agar siswa tidak bingung.',
            'status' => 'baru', 'history' => [['t' => now()->toIso8601String(), 'by' => 'Bayu Firmansyah', 'text' => 'Aduan dibuat.']]]);
        $this->travel($this->at(3, 10));
        Workflow::moderate($p, $kurator, 'tangguhkan', 'Ditangguhkan sementara selama pemeriksaan aduan '.$case->code.'. Kreator diminta memeriksa kunci jawaban kuis nomor 3.', $case->id);
        $case->update(['status' => 'diproses', 'handler_id' => $kurator->id]);
        $case->addHistory($kurator, 'Produk ditangguhkan sementara. Menunggu revisi kreator.');
        $case->save();

        // aduan hak cipta baru (belum ditangani)
        $this->travel($this->at(0, 7));
        ModerationCase::create(['code' => 'AD-'.now()->format('ymd').'-PD02', 'product_id' => $this->products['perdagangan']->id, 'reporter_name' => 'Penerbit Cakrawala Ilmu', 'reporter_email' => 'legal@cakrawala-ilmu.example',
            'kind' => 'hak_cipta', 'description' => 'Diagram perjalanan kopi ekspor pada halaman 5 mirip dengan ilustrasi di buku kami (hal. 112). Mohon pemeriksaan atribusi.', 'evidence_url' => 'https://contoh.example/bukti-buku-hal-112',
            'status' => 'baru', 'history' => [['t' => now()->toIso8601String(), 'by' => 'Penerbit Cakrawala Ilmu', 'text' => 'Aduan dibuat.']]]);
    }

    /** Salin paket dengan versi manifest baru (isi berkas tidak berubah sehingga checksum tetap sah). */
    private function repack(string $src, string $version, string $descAppend): string
    {
        $dst = storage_path('app/private/tmp/'.Str::random(8).'.pluto');
        copy($src, $dst);
        $z = new ZipArchive();
        $z->open($dst);
        $m = json_decode($z->getFromName('manifest.json'), true);
        $m['package_version'] = $version;
        $m['description'] .= $descAppend;
        $z->addFromString('manifest.json', json_encode($m, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $z->close();
        return $dst;
    }

    // ------------------------------------------------------------------ ulasan, koleksi, statistik

    private function community(): void
    {
        $reviews = [
            'Siswa kelas 4 sangat antusias maju ke IFP. Aktivitas mewarnai pecahan paling disukai.', 'Berjalan lancar offline di IFP kelas. Sangat membantu saat internet sekolah mati.',
            'Isi sesuai buku siswa, kuisnya pas untuk penilaian formatif.', 'Tampilan jelas dari bangku belakang. Mohon ditambah soal latihan.',
            'Simulasinya membuat konsep abstrak jadi mudah dipahami.', 'Sangat praktis, tinggal salin ke flashdisk.', 'Bagus, tapi durasinya agak panjang untuk satu pertemuan.',
        ];
        $i = 0;
        foreach (Entitlement::with(['user', 'product', 'version'])->where('status', 'aktif')->get() as $e) {
            if ($i++ % 2 || Rating::where('product_id', $e->product_id)->where('user_id', $e->user_id)->exists()) {
                continue;
            }
            $stars = [5, 5, 4, 5, 4, 3, 5][$i % 7];
            $this->travel($e->created_at->copy()->addDays(3));
            $r = Rating::create(['product_id' => $e->product_id, 'user_id' => $e->user_id, 'entitlement_id' => $e->id, 'version_label' => $e->version->label, 'stars' => $stars, 'body' => $reviews[$i % count($reviews)], 'status' => 'tayang']);
            if ($stars <= 4 && $i % 3 === 0) {
                $r->update(['creator_reply' => 'Terima kasih atas masukannya, Bapak/Ibu. Akan kami tambahkan di versi berikutnya.', 'replied_at' => now()->addDay()]);
            }
        }
        foreach (Product::pluck('id') as $pid) {
            Ratings::recalc($pid);
        }

        // favorit dan daftar kebutuhan guru untuk pengelola sekolah
        $this->travel($this->at(6, 10));
        $needs = [['nur.aini@sdnharapan.sch.id', 'gaya-di-sekitar-kita', 'Untuk kelas 4B semester genap'], ['bambang.sutrisno@sdnharapan.sch.id', 'lingkaran-keliling-dan-luas', 'Persiapan kelas 6'],
            ['yohanes.pratama@sdnharapan.sch.id', 'rangkaian-listrik-sederhana', null], ['ayu.lestari@sdcendekia.sch.id', 'sistem-tata-surya', 'Diskusi kelompok IPAS'],
            ['rizky.ramadhan@smpcahaya.sch.id', 'klasifikasi', null], ['ni.ariani@smkkarya.sch.id', 'sanitasi', null]];
        foreach ($needs as [$email, $key, $note]) {
            $u = $this->users[$email];
            CollectionItem::updateOrCreate(['user_id' => $u->id, 'product_id' => $this->products[$key]->id, 'kind' => 'kebutuhan'], ['school_id' => $u->school_id, 'note' => $note, 'status' => 'baru']);
        }
        foreach ([['bayu.firmansyah@pluto-demo.id', ['keragaman-budaya-indonesia', 'subnetting', 'hindubuddha']], ['rina.kartika@sdnharapan.sch.id', ['luas-persegi-panjang-dan-segitiga', 'algoritma']], ['anisa.rahma@pluto-demo.id', ['colors-and-shapes', 'my-daily-activities']]] as [$email, $keys]) {
            foreach ($keys as $k) {
                CollectionItem::updateOrCreate(['user_id' => $this->users[$email]->id, 'product_id' => $this->products[$k]->id, 'kind' => 'favorit'], []);
            }
        }

        // statistik harian 60 hari (tayangan & pratinjau)
        $this->travel(null);
        $rows = [];
        foreach (Product::whereNotNull('published_at')->get() as $p) {
            $pop = 3 + ($p->acquisitions * 2) + crc32($p->slug) % 6;
            $start = max(0, (int) $p->published_at->diffInDays($this->base, false));
            $tv = 0;
            $tp = 0;
            for ($d = min(60, $start); $d >= 0; $d--) {
                $views = max(0, (int) round($pop * (0.6 + (crc32($p->slug.$d) % 100) / 100) * ($d % 7 >= 5 ? 0.5 : 1)));
                $prev = (int) round($views * (0.25 + (crc32($d.$p->slug) % 30) / 100));
                $rows[] = ['product_id' => $p->id, 'day' => $this->base->copy()->subDays($d)->toDateString(), 'views' => $views, 'previews' => $prev];
                $tv += $views;
                $tp += $prev;
            }
            $p->update(['views' => $tv, 'previews' => $tp]);
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            ProductStat::insert($chunk);
        }
    }
}
