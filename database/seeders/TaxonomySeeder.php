<?php

namespace Database\Seeders;

use App\Models\EducationLevel;
use App\Models\Grade;
use App\Models\LicensePolicy;
use App\Models\Subject;
use App\Models\TaxonomyAlias;
use App\Models\VocationalField;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Taksonomi awal SD/SMP/SMA/SMK (acuan: Permendikdasmen No. 13 Tahun 2025 tentang struktur kurikulum)
 * dan kebijakan lisensi pilot. Aman dijalankan ulang.
 *
 *   php artisan db:seed --class=TaxonomySeeder --force
 */
class TaxonomySeeder extends Seeder
{
    public function run(): void
    {
        $levels = [
            'SD' => ['SD/MI', 'Sekolah Dasar dan Madrasah Ibtidaiyah, kelas 1–6 (Fase A–C).', 1, [1 => 'A', 2 => 'A', 3 => 'B', 4 => 'B', 5 => 'C', 6 => 'C']],
            'SMP' => ['SMP/MTs', 'Sekolah Menengah Pertama dan Madrasah Tsanawiyah, kelas 7–9 (Fase D).', 2, [7 => 'D', 8 => 'D', 9 => 'D']],
            'SMA' => ['SMA/MA', 'Sekolah Menengah Atas dan Madrasah Aliyah, kelas 10–12 (Fase E–F).', 3, [10 => 'E', 11 => 'F', 12 => 'F']],
            'SMK' => ['SMK/MAK', 'Sekolah Menengah Kejuruan, kelas 10–12 dan kelas 13 untuk program empat tahun.', 4, [10 => 'E', 11 => 'F', 12 => 'F', 13 => 'F']],
        ];
        $L = [];
        foreach ($levels as $code => [$name, $desc, $sort, $grades]) {
            $L[$code] = EducationLevel::updateOrCreate(['code' => $code], ['name' => $name, 'description' => $desc, 'sort' => $sort, 'active' => true]);
            foreach ($grades as $n => $phase) {
                Grade::updateOrCreate(['education_level_id' => $L[$code]->id, 'number' => $n], ['name' => 'Kelas '.$n, 'phase' => $phase, 'active' => true]);
            }
        }

        // ---- bidang → program → konsentrasi keahlian SMK (sebagian spektrum)
        $voc = [
            ['pariwisata', 'bidang', 'Pariwisata', null, 3], ['kuliner-program', 'program', 'Kuliner', 'pariwisata', 3], ['kuliner-konsentrasi', 'konsentrasi', 'Kuliner', 'kuliner-program', 3],
            ['perhotelan-program', 'program', 'Perhotelan', 'pariwisata', 3], ['perhotelan-konsentrasi', 'konsentrasi', 'Perhotelan', 'perhotelan-program', 3],
            ['ti', 'bidang', 'Teknologi Informasi', null, 3], ['tjkt-program', 'program', 'Teknik Jaringan Komputer dan Telekomunikasi', 'ti', 3], ['tkj-konsentrasi', 'konsentrasi', 'Teknik Komputer dan Jaringan', 'tjkt-program', 3],
            ['pplg-program', 'program', 'Pengembangan Perangkat Lunak dan Gim', 'ti', 3], ['rpl-konsentrasi', 'konsentrasi', 'Rekayasa Perangkat Lunak', 'pplg-program', 3],
            ['bisman', 'bidang', 'Bisnis dan Manajemen', null, 3], ['akuntansi-program', 'program', 'Akuntansi dan Keuangan Lembaga', 'bisman', 3], ['akuntansi-konsentrasi', 'konsentrasi', 'Akuntansi', 'akuntansi-program', 3],
            ['manufaktur', 'bidang', 'Teknologi Manufaktur dan Rekayasa', null, 3], ['otomotif-program', 'program', 'Teknik Otomotif', 'manufaktur', 3], ['tkr-konsentrasi', 'konsentrasi', 'Teknik Kendaraan Ringan', 'otomotif-program', 3],
            ['kimia-program', 'program', 'Teknik Kimia', 'manufaktur', 4], ['kimia-industri-konsentrasi', 'konsentrasi', 'Kimia Industri (4 tahun)', 'kimia-program', 4],
            ['kesehatan', 'bidang', 'Kesehatan dan Pekerjaan Sosial', null, 3], ['layanan-kesehatan-program', 'program', 'Layanan Kesehatan', 'kesehatan', 3], ['asisten-keperawatan-konsentrasi', 'konsentrasi', 'Asisten Keperawatan', 'layanan-kesehatan-program', 3],
        ];
        $V = [];
        foreach ($voc as [$code, $kind, $name, $parent, $years]) {
            $V[$code] = VocationalField::updateOrCreate(['code' => $code], ['kind' => $kind, 'name' => $name, 'parent_id' => $parent ? $V[$parent]->id : null, 'years' => $years, 'active' => true]);
        }

        $agama = ['Islam', 'Kristen', 'Katolik', 'Hindu', 'Buddha', 'Khonghucu'];
        $subjects = [
            'SD' => [
                ['Pendidikan Agama dan Budi Pekerti', 'agama', 1, 6], ['Pendidikan Pancasila', 'umum', 1, 6], ['Bahasa Indonesia', 'umum', 1, 6], ['Matematika', 'umum', 1, 6],
                ['IPAS', 'umum', 3, 6], ['PJOK', 'umum', 1, 6], ['Seni Budaya', 'umum', 1, 6], ['Bahasa Inggris', 'umum', 1, 6],
                ['Koding dan Kecerdasan Artifisial', 'pilihan', 5, 6], ['Muatan Lokal', 'muatan_lokal', 1, 6],
            ],
            'SMP' => [
                ['Pendidikan Agama dan Budi Pekerti', 'agama', 7, 9], ['Pendidikan Pancasila', 'umum', 7, 9], ['Bahasa Indonesia', 'umum', 7, 9], ['Matematika', 'umum', 7, 9],
                ['IPA', 'umum', 7, 9], ['IPS', 'umum', 7, 9], ['Bahasa Inggris', 'umum', 7, 9], ['PJOK', 'umum', 7, 9], ['Informatika', 'umum', 7, 9], ['Seni Budaya', 'umum', 7, 9],
                ['Prakarya', 'pilihan', 7, 9], ['Koding dan Kecerdasan Artifisial', 'pilihan', 7, 9], ['Muatan Lokal', 'muatan_lokal', 7, 9],
            ],
            'SMA' => [
                ['Pendidikan Agama dan Budi Pekerti', 'agama', 10, 12], ['Pendidikan Pancasila', 'umum', 10, 12], ['Bahasa Indonesia', 'umum', 10, 12], ['Matematika', 'umum', 10, 12],
                ['Bahasa Inggris', 'umum', 10, 12], ['PJOK', 'umum', 10, 12], ['Sejarah', 'umum', 10, 12], ['Seni Budaya', 'umum', 10, 12], ['Informatika', 'umum', 10, 12],
                ['Fisika', 'pilihan', 10, 12], ['Kimia', 'pilihan', 10, 12], ['Biologi', 'pilihan', 10, 12], ['Ekonomi', 'pilihan', 10, 12], ['Geografi', 'pilihan', 10, 12], ['Sosiologi', 'pilihan', 10, 12],
                ['Matematika Tingkat Lanjut', 'pilihan', 11, 12], ['Antropologi', 'pilihan', 11, 12], ['Koding dan Kecerdasan Artifisial', 'pilihan', 10, 12], ['Muatan Lokal', 'muatan_lokal', 10, 12],
            ],
            'SMK' => [
                ['Pendidikan Agama dan Budi Pekerti', 'agama', 10, 13], ['Pendidikan Pancasila', 'umum', 10, 13], ['Bahasa Indonesia', 'umum', 10, 13], ['PJOK', 'umum', 10, 12],
                ['Sejarah', 'umum', 10, 10], ['Seni Budaya', 'umum', 10, 10], ['Matematika', 'umum', 10, 13], ['Bahasa Inggris', 'umum', 10, 13], ['Informatika', 'umum', 10, 10],
                ['Projek IPAS', 'umum', 10, 10], ['Projek Kreatif dan Kewirausahaan', 'kejuruan_konsentrasi', 11, 13], ['Mata Pelajaran Pilihan', 'pilihan', 11, 13],
                ['Praktik Kerja Lapangan', 'pkl', 12, 13], ['Muatan Lokal', 'muatan_lokal', 10, 13],
                ['Dasar-dasar Kuliner', 'kejuruan_dasar', 10, 10, 'kuliner-program'], ['Konsentrasi Keahlian Kuliner', 'kejuruan_konsentrasi', 11, 12, 'kuliner-konsentrasi'],
                ['Dasar-dasar Perhotelan', 'kejuruan_dasar', 10, 10, 'perhotelan-program'], ['Konsentrasi Keahlian Perhotelan', 'kejuruan_konsentrasi', 11, 12, 'perhotelan-konsentrasi'],
                ['Dasar-dasar Teknik Jaringan Komputer dan Telekomunikasi', 'kejuruan_dasar', 10, 10, 'tjkt-program'], ['Konsentrasi Keahlian Teknik Komputer dan Jaringan', 'kejuruan_konsentrasi', 11, 12, 'tkj-konsentrasi'],
                ['Dasar-dasar Pengembangan Perangkat Lunak dan Gim', 'kejuruan_dasar', 10, 10, 'pplg-program'], ['Konsentrasi Keahlian Rekayasa Perangkat Lunak', 'kejuruan_konsentrasi', 11, 12, 'rpl-konsentrasi'],
                ['Dasar-dasar Akuntansi dan Keuangan Lembaga', 'kejuruan_dasar', 10, 10, 'akuntansi-program'], ['Konsentrasi Keahlian Akuntansi', 'kejuruan_konsentrasi', 11, 12, 'akuntansi-konsentrasi'],
                ['Dasar-dasar Teknik Otomotif', 'kejuruan_dasar', 10, 10, 'otomotif-program'], ['Konsentrasi Keahlian Teknik Kendaraan Ringan', 'kejuruan_konsentrasi', 11, 12, 'tkr-konsentrasi'],
                ['Dasar-dasar Teknik Kimia', 'kejuruan_dasar', 10, 10, 'kimia-program'], ['Konsentrasi Keahlian Kimia Industri', 'kejuruan_konsentrasi', 11, 13, 'kimia-industri-konsentrasi'],
                ['Dasar-dasar Layanan Kesehatan', 'kejuruan_dasar', 10, 10, 'layanan-kesehatan-program'], ['Konsentrasi Keahlian Asisten Keperawatan', 'kejuruan_konsentrasi', 11, 12, 'asisten-keperawatan-konsentrasi'],
            ],
        ];
        foreach ($subjects as $lv => $rows) {
            foreach ($rows as $i => $row) {
                [$name, $group, $from, $to] = $row;
                $s = Subject::updateOrCreate(['education_level_id' => $L[$lv]->id, 'code' => Str::slug($name)], [
                    'name' => $name, 'group' => $group, 'grade_from' => $from, 'grade_to' => $to, 'sort' => $i * 10,
                    'vocational_field_id' => isset($row[4]) ? $V[$row[4]]->id : null, 'curriculum' => 'Kurikulum Merdeka', 'taxonomy_version' => '2025.1', 'active' => true,
                ]);
                if ($group === 'agama') {
                    foreach ($agama as $j => $a) {
                        Subject::updateOrCreate(['education_level_id' => $L[$lv]->id, 'code' => Str::slug('Pendidikan Agama '.$a)], [
                            'name' => 'Pendidikan Agama '.$a.' dan Budi Pekerti', 'group' => 'agama', 'parent_id' => $s->id, 'grade_from' => $from, 'grade_to' => $to,
                            'sort' => $i * 10 + $j + 1, 'curriculum' => 'Kurikulum Merdeka', 'taxonomy_version' => '2025.1', 'active' => true,
                        ]);
                    }
                }
            }
        }

        // ---- alias nama lama (MK-TX-05): produk lama tetap ditemukan walau nama mapel berubah
        $aliases = [
            ['SD', 'pendidikan-pancasila', 'PPKn', 'ppkn', 'Nama pada Kurikulum 2013'],
            ['SD', 'pendidikan-pancasila', 'Pendidikan Pancasila dan Kewarganegaraan', 'pendidikan-pancasila-dan-kewarganegaraan', 'Nama pada Kurikulum 2013'],
            ['SD', 'seni-budaya', 'SBdP', 'sbdp', 'Seni Budaya dan Prakarya (Kurikulum 2013)'],
            ['SD', 'ipas', 'IPA', 'ipa-sd', 'Sebelum digabung menjadi IPAS'],
            ['SMP', 'informatika', 'TIK', 'tik', 'Teknologi Informasi dan Komunikasi'],
            ['SMA', 'pendidikan-pancasila', 'PPKn', 'ppkn', 'Nama pada Kurikulum 2013'],
        ];
        foreach ($aliases as [$lv, $code, $alias, $acode, $note]) {
            $s = Subject::where('education_level_id', $L[$lv]->id)->where('code', $code)->first();
            TaxonomyAlias::updateOrCreate(['target_type' => 'subject', 'target_id' => $s->id, 'alias_code' => $acode], ['alias' => $alias, 'note' => $note, 'taxonomy_version' => '2013']);
        }

        // ---- kebijakan lisensi (pilot: gratis/internal dan satu sekolah)
        $lic = [
            ['gratis', 'Gratis / internal', 'internal', false, true, 'pilot', null, null,
                'Gratis untuk dipakai guru di kelas. Tidak boleh dijual kembali.',
                "1. Materi boleh dipakai untuk pembelajaran tanpa biaya.\n2. Berkas .pluto boleh disalin ke IFP yang dipakai pemegang hak.\n3. Dilarang menjual kembali atau mengakui sebagai karya sendiri.\n4. Atribusi kreator wajib dipertahankan."],
            ['sekolah', 'Satu sekolah', 'sekolah', true, true, 'pilot', 40, null,
                'Dipakai semua guru di satu sekolah (satu NPSN) hingga 40 IFP. Termasuk pembaruan versi.',
                "1. Hak pakai berlaku untuk satu sekolah sesuai NPSN pada pesanan.\n2. Seluruh guru yang terdaftar di sekolah tersebut boleh mengunduh dan memakai materi.\n3. Materi boleh dipasang pada paling banyak 40 IFP milik sekolah.\n4. Pembaruan versi dari kreator dapat diunduh tanpa biaya tambahan.\n5. Pemindahan IFP dilakukan dengan mencatat perangkat di menu Sekolah.\n6. Karena Player bekerja offline, pencabutan hak (misalnya karena refund) tidak berlaku seketika pada IFP yang tidak tersambung internet; sekolah wajib menghapus salinan."],
            ['individu', 'Individu (1 guru)', 'individu', true, true, 'pilot', 3, null,
                'Untuk satu guru/pengguna pada paling banyak 3 perangkat. Termasuk pembaruan versi.',
                "1. Hak pakai melekat pada akun pembeli.\n2. Materi boleh dipasang pada paling banyak 3 perangkat yang dipakai pembeli.\n3. Tidak boleh dibagikan kepada guru lain; gunakan lisensi sekolah untuk itu.\n4. Pembaruan versi dapat diunduh tanpa biaya tambahan."],
            ['perangkat', 'Per perangkat', 'perangkat', true, false, 'berikutnya', 1, null,
                'Satu IFP tertentu. Opsi tahap berikutnya.', 'Dirancang untuk tahap berikutnya; belum dapat dipilih.'],
            ['langganan', 'Langganan 1 tahun', 'sekolah', true, false, 'berikutnya', 40, 365,
                'Akses satu sekolah selama 365 hari. Opsi tahap berikutnya.', 'Dirancang untuk tahap berikutnya; belum dapat dipilih.'],
        ];
        foreach ($lic as [$code, $name, $scope, $paid, $active, $stage, $dev, $days, $summary, $terms]) {
            LicensePolicy::updateOrCreate(['code' => $code], ['name' => $name, 'scope' => $scope, 'paid' => $paid, 'active' => $active, 'stage' => $stage,
                'device_limit' => $dev, 'duration_days' => $days, 'summary' => $summary, 'terms' => $terms, 'upgrade_policy' => $paid ? 'Pembaruan versi gratis selama produk tayang' : 'Pembaruan versi gratis']);
        }
        \App\Services\Taxonomy::flush();
    }
}
