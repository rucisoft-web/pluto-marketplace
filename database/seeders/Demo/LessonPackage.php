<?php

namespace Database\Seeders\Demo;

use Illuminate\Support\Str;
use ZipArchive;

/**
 * Penyusun paket Pluto Media (.pluto) untuk data contoh jenjang SMP/SMA/SMK.
 * Struktur halaman & format paket sama persis dengan hasil ekspor Pluto Studio 1.0
 * (manifest, content/pages, content/activities, license.json, checksum SHA-256).
 */
class LessonPackage
{
    private int $seq = 0;

    private function id(): string
    {
        return 'c'.substr(hash('sha256', $this->spec['title'].'|'.(++$this->seq)), 0, 9);
    }

    public function __construct(private array $spec) {}

    private function c(string $type, int $x, int $y, int $w, int $h, array $props, string $name, array $extra = []): array
    {
        return array_merge(['id' => $this->id(), 'type' => $type, 'name' => $name, 'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h, 'rot' => 0, 'opacity' => 1,
            'locked' => false, 'hidden' => false, 'group' => null, 'shadow' => false, 'anim' => 'none', 'objectives' => [], 'props' => $props], $extra);
    }

    private function t(string $text, int $x, int $y, int $w, int $h, array $props = [], string $name = 'Teks', array $extra = []): array
    {
        return $this->c('text', $x, $y, $w, $h, array_merge(['text' => $text, 'fontSize' => 40, 'color' => '#13254B', 'bold' => false, 'italic' => false, 'underline' => false,
            'align' => 'left', 'valign' => 'top', 'bg' => '', 'font' => 'rounded', 'lineHeight' => 1.3, 'speak' => false, 'padding' => 20, 'radius' => 0], $props), $name, $extra);
    }

    private function title(string $text, string $color = '#13254B'): array
    {
        return $this->t($text, 120, 60, 1680, 120, ['fontSize' => 60, 'bold' => true, 'color' => $color], 'Judul', ['anim' => 'slide-up']);
    }

    private function btn(string $label, string $action, int $x, int $y, int $w = 320, int $h = 100, array $props = [], string $name = 'Tombol'): array
    {
        return $this->c('button', $x, $y, $w, $h, array_merge(['label' => $label, 'action' => $action, 'target' => '', 'bg' => '#1769C2', 'color' => '#FFFFFF', 'fontSize' => 34, 'radius' => 20, 'speakText' => ''], $props), $name);
    }

    private function next(): array
    {
        return $this->btn('Lanjut ▶', 'next', 1480, 900, 320, 100, [], 'Tombol lanjut');
    }

    private function tts(string $text, int $x, int $y, int $w = 380, int $h = 100): array
    {
        return $this->c('tts', $x, $y, $w, $h, ['text' => $text, 'label' => '🔊 Dengarkan', 'rate' => 0.95, 'pitch' => 1, 'bg' => '#0B7C75', 'color' => '#FFFFFF', 'fontSize' => 32, 'radius' => 20], 'Bacakan');
    }

    private function act(array $params, int $x = 160, int $y = 200, int $w = 1600, int $h = 760, string $name = 'Aktivitas'): array
    {
        return $this->c('activity', $x, $y, $w, $h, $params, $name, ['shadow' => true]);
    }

    private function bg(string $color, string $gradient = ''): array
    {
        return ['color' => $color, 'image' => null, 'fit' => 'cover', 'gradient' => $gradient];
    }

    private function q(array $x): array
    {
        [$kind, $prompt, $answer] = $x;
        $options = $x[3] ?? [];
        return ['kind' => $kind, 'prompt' => $prompt, 'options' => $kind === 'benar_salah' ? ['Benar', 'Salah'] : $options, 'answer' => $answer, 'explanation' => $x[4] ?? ''];
    }

    /** Susunan halaman: pembukaan, konsep, seret-lepas, pasangkan, urutkan, simulasi, kuis, tantangan, papan tulis, kesimpulan. */
    public function pages(): array
    {
        $s = $this->spec;
        $A = $s['color'];
        $soft = $s['soft'];
        $label = $s['jenjang'].' · Kelas '.$s['grade'].' · '.$s['subject'];
        $pages = [];
        $pages[] = ['title' => 'Pembukaan', 'kind' => 'materi', 'min' => 5, 'bg' => $this->bg($soft), 'obj' => [1], 'notes' => "Apersepsi: hubungkan topik dengan pengalaman siswa.\nKetuk tombol Dengarkan agar siswa menyimak pengantar.", 'c' => [
            $this->title($s['emoji'].' '.$s['title'], $A),
            $this->t($s['intro'], 140, 210, 1000, 440, ['fontSize' => 38, 'speak' => true, 'bg' => '#FFFFFF', 'radius' => 24], 'Pengantar'),
            $this->c('shape', 1240, 200, 500, 500, ['shape' => 'ellipse', 'fill' => '#FFFFFF', 'stroke' => $A, 'strokeWidth' => 10, 'radius' => 0, 'label' => $s['emoji'], 'labelColor' => $A, 'labelSize' => 210], 'Ilustrasi', ['anim' => 'zoom', 'shadow' => true]),
            $this->tts($s['intro'], 140, 690),
            $this->c('shape', 560, 690, 620, 100, ['shape' => 'rect', 'fill' => $A, 'stroke' => $A, 'strokeWidth' => 0, 'radius' => 24, 'label' => $label, 'labelColor' => '#FFFFFF', 'labelSize' => 30], 'Label kelas'),
            $this->btn('Mulai belajar ▶', 'next', 1440, 880, 360, 110, ['bg' => '#E2A021', 'color' => '#13254B'], 'Tombol mulai'),
        ]];

        $hidden = $this->t($s['extra'], 140, 740, 880, 150, ['fontSize' => 30, 'bg' => '#FFF4D6', 'radius' => 20], 'Contoh tersembunyi', ['hidden' => true, 'anim' => 'zoom']);
        $cards = [];
        foreach ($s['cards'] as $i => [$front, $back]) {
            $cards[] = $this->c('card', 140 + $i * 560, 410, 520, 300, ['title' => $front, 'bg' => $i % 2 ? '#FFF4D6' : '#FFFFFF', 'color' => '#13254B', 'fontSize' => 32, 'flip' => true, 'back' => $back, 'backBg' => $A, 'radius' => 24], 'Kartu '.($i + 1), ['shadow' => true]);
        }
        $pages[] = ['title' => $s['conceptTitle'], 'kind' => 'materi', 'min' => 10, 'bg' => $this->bg('#FFFFFF'), 'obj' => [1], 'notes' => 'Minta siswa bergiliran menyentuh kartu lalu menjelaskan isinya dengan kata-kata sendiri.', 'c' => array_merge([
            $this->title($s['conceptTitle'], $A),
            $this->t($s['concept'], 140, 180, 1640, 210, ['fontSize' => 36, 'speak' => true], 'Penjelasan'),
        ], $cards, [$hidden, $this->btn('💡 Contoh lain', 'toggle', 1060, 900, 360, 100, ['target' => $hidden['id'], 'bg' => '#0B7C75'], 'Tombol contoh'), $this->next()])];

        $palette = ['#1769C2', '#0B7C75', '#B3475F', '#7A4FB5'];
        $targets = array_map(fn ($l, $i) => ['id' => 't'.($i + 1), 'label' => $l, 'color' => $palette[$i % 4]], $s['dd']['targets'], array_keys($s['dd']['targets']));
        $items = array_map(fn ($it, $i) => ['id' => 'i'.($i + 1), 'label' => $it[0], 'target' => 't'.($it[1] + 1)], $s['dd']['items'], array_keys($s['dd']['items']));
        $pages[] = ['title' => $s['dd']['title'], 'kind' => 'aktivitas', 'min' => 8, 'bg' => $this->bg($soft), 'obj' => [2], 'notes' => 'Siswa bergiliran maju menyeret satu kartu. Bila salah, minta teman memberi alasan sebelum mencoba lagi.', 'c' => [
            $this->title($s['dd']['title'], $A),
            $this->act(['template' => 'dragdrop', 'instruction' => $s['dd']['instruction'], 'targets' => $targets, 'items' => $items, 'hint' => $s['dd']['hint']], 160, 190, 1600, 790, 'Seret dan lepas'),
        ]];

        $pages[] = ['title' => $s['match']['title'], 'kind' => 'aktivitas', 'min' => 7, 'bg' => $this->bg('#FFFFFF'), 'obj' => [2], 'notes' => 'Aktivitas berpasangan: satu siswa menyentuh kartu kiri, temannya menyentuh pasangannya.', 'c' => [
            $this->title($s['match']['title'], $A),
            $this->act(['template' => 'match', 'instruction' => 'Sentuh kartu di kiri, lalu sentuh pasangannya di kanan.', 'shuffle' => true, 'timeLimit' => 120,
                'pairs' => array_map(fn ($pr) => ['left' => $pr[0], 'right' => $pr[1]], $s['match']['pairs'])], 160, 190, 1600, 800, 'Pasangkan'),
        ]];

        if (! empty($s['seq'])) {
            $horizontal = count($s['seq']['items']) <= 6 && max(array_map('mb_strlen', $s['seq']['items'])) <= 22;
            $pages[] = ['title' => $s['seq']['title'], 'kind' => 'aktivitas', 'min' => 6, 'bg' => $this->bg($soft), 'obj' => [2], 'notes' => 'Ajak siswa membacakan urutan yang sudah benar bersama-sama.', 'c' => [
                $this->title($s['seq']['title'], $A),
                $this->act(['template' => 'sequence', 'instruction' => $s['seq']['instruction'], 'direction' => $horizontal ? 'horizontal' : 'vertical', 'items' => $s['seq']['items'], 'hint' => $s['seq']['hint'] ?? '', 'bg' => 'rgba(255,255,255,.95)'],
                    $horizontal ? 120 : 260, $horizontal ? 220 : 190, $horizontal ? 1680 : 1400, $horizontal ? 600 : 800, 'Urutkan'),
            ]];
        }

        if (! empty($s['sim'])) {
            $sim = $s['sim'];
            $pages[] = ['title' => $sim['title'], 'kind' => 'aktivitas', 'min' => 8, 'bg' => $this->bg('#FFFFFF'), 'obj' => [3], 'notes' => 'Minta siswa menebak hasilnya dulu sebelum menggeser. Catat dugaan di papan, lalu buktikan dengan simulasi.', 'c' => [
                $this->title($sim['title'], $A),
                $this->act(['template' => 'simulation', 'instruction' => $sim['instruction'],
                    'variables' => array_map(fn ($v) => ['name' => $v[0], 'label' => $v[1], 'min' => $v[2], 'max' => $v[3], 'step' => $v[4], 'value' => $v[5], 'unit' => $v[6] ?? ''], $sim['vars']),
                    'formula' => $sim['formula'], 'outputLabel' => $sim['out'], 'outputUnit' => $sim['unit'] ?? '', 'color' => $A, 'reflection' => $sim['reflection']], 160, 190, 1600, 680, 'Simulasi'),
                $this->next(),
            ]];
        }

        $pages[] = ['title' => 'Kuis', 'kind' => 'aktivitas', 'min' => 12, 'bg' => $this->bg('#EEF4FD'), 'obj' => [1, 2, 3], 'notes' => 'Kerjakan bersama. Gunakan pemilih nama acak di Mode Guru untuk memilih siswa yang menjawab.', 'c' => [
            $this->title('Kuis: '.$s['short'], $A),
            $this->act(['template' => 'quiz', 'instruction' => 'Pilih jawaban yang benar, lalu tekan Periksa.', 'shuffle' => false, 'showScore' => true, 'questions' => array_map(fn ($x) => $this->q($x), $s['quiz'])], 160, 190, 1600, 800, 'Kuis'),
        ]];

        $pages[] = ['title' => 'Tantangan antarkelompok', 'kind' => 'aktivitas', 'min' => 8, 'bg' => $this->bg($soft), 'obj' => [1, 2, 3], 'notes' => 'Bagi kelas menjadi dua tim. Perwakilan tim bergantian menjawab langsung di IFP.', 'c' => [
            $this->title('Tantangan antarkelompok 🏆', $A),
            $this->act(['template' => 'collab', 'instruction' => 'Tim bergantian menjawab. Jawaban benar mendapat 1 poin.', 'teams' => ['Tim Merah', 'Tim Biru'], 'questions' => array_map(fn ($x) => $this->q($x), $s['collabQ'])], 160, 190, 1600, 800, 'Kolaborasi'),
        ]];

        $pages[] = ['title' => 'Ayo berkarya', 'kind' => 'aktivitas', 'min' => 6, 'bg' => $this->bg('#FFFFFF'), 'obj' => [3], 'notes' => 'Siswa bergantian menulis atau menggambar di papan.', 'c' => [
            $this->title('Ayo berkarya ✏️', $A),
            $this->t($s['board'], 140, 180, 1640, 110, ['fontSize' => 32], 'Petunjuk'),
            $this->c('whiteboard', 140, 300, 1640, 700, ['bg' => '#FFFFFF', 'colors' => ['#13254B', '#E23D3D', '#1769C2', '#14A39A', '#E2A021'], 'width' => 8], 'Papan tulis'),
        ]];

        $pages[] = ['title' => 'Kesimpulan', 'kind' => 'penutup', 'min' => 5, 'bg' => $this->bg($A, 'linear-gradient(160deg,#13254B 0%,'.$A.' 100%)'), 'obj' => [1, 2, 3], 'notes' => 'Ajak siswa membacakan kesimpulan bersama.', 'c' => [
            $this->title('Apa yang sudah kita pelajari?', '#FFFFFF'),
            $this->t('• '.implode("\n• ", $s['summary']), 140, 210, 1640, 460, ['fontSize' => 38, 'color' => '#FFFFFF', 'speak' => true, 'lineHeight' => 1.5], 'Kesimpulan'),
            $this->tts(implode(' ', $s['summary']), 140, 720, 420),
            $this->btn('↺ Ulang dari awal', 'first', 1440, 880, 360, 110, ['bg' => '#E2A021', 'color' => '#13254B'], 'Tombol ulang'),
        ]];
        return $pages;
    }

    /** Tulis paket .pluto ke $dest. $opts: version, rights (untuk contoh paket bermasalah), corrupt. */
    public function write(string $dest, array $opts = []): void
    {
        $s = $this->spec;
        $json = fn ($d) => json_encode($d, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $mediaId = $s['media_id'] ?? (string) Str::uuid();
        $version = $opts['version'] ?? '1.0.0';
        $files = [];
        $pagePaths = [];
        $actPaths = [];
        foreach ($this->pages() as $i => $pg) {
            $n = str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT);
            $comps = [];
            foreach ($pg['c'] as $c) {
                if ($c['type'] === 'activity') {
                    $aid = 'act-'.$n.'-'.$c['id'];
                    $apath = 'content/activities/'.$aid.'.json';
                    $files[$apath] = $json(['schema_version' => '1.0', 'id' => $aid, 'page' => 'page-'.$n, 'template' => $c['props']['template'], 'params' => $c['props']]);
                    $actPaths[] = $apath;
                    $c['props'] = ['template' => $c['props']['template'], 'ref' => $apath];
                }
                $comps[] = $c;
            }
            $ppath = 'content/pages/page-'.$n.'.json';
            $files[$ppath] = $json(['schema_version' => '1.0', 'id' => 'page-'.$n, 'uid' => substr(hash('sha256', $mediaId.$n), 0, 8).'-'.substr(hash('sha256', $n.$mediaId), 0, 4).'-4'.substr(hash('md5', $n), 0, 3).'-a'.substr(hash('md5', $mediaId), 0, 3).'-'.substr(hash('sha1', $mediaId.$n), 0, 12),
                'order' => $i + 1, 'title' => $pg['title'], 'kind' => $pg['kind'], 'duration_minutes' => $pg['min'],
                'canvas' => ['width' => 1920, 'height' => 1080, 'ratio' => '16:9'], 'background' => $pg['bg'], 'transition' => 'fade',
                'objective_ids' => $pg['obj'], 'teacher_notes' => $pg['notes'], 'components' => $comps]);
            $pagePaths[] = $ppath;
        }
        $objectives = [];
        foreach ($s['obj'] as $i => [$text, $ind]) {
            $objectives[] = ['id' => $i + 1, 'code' => 'TP '.($i + 1), 'text' => $text, 'indicator' => $ind];
        }
        $licenseId = 'lic-'.substr(hash('sha256', $mediaId.'|'.$version), 0, 32);
        $sources = [['kind' => 'buku', 'title' => $s['book'], 'author' => 'Kemendikdasmen', 'publisher' => 'Pusat Perbukuan', 'edition' => '2025', 'rights' => 'kutipan_wajar', 'attribution' => 'Rujukan capaian dan konsep; teks, contoh, dan soal disusun ulang oleh guru.']];
        $files['license.json'] = $json(['license_id' => $licenseId, 'mode' => 'marketplace', 'distribution' => 'Marketplace Pluto', 'terms' => 'Materi ini digunakan untuk pembelajaran sesuai lisensi yang diperoleh. Dilarang memperjualbelikan tanpa izin pemilik hak.',
            'holder' => $s['author'], 'school' => $s['school'], 'attributions' => [$s['book'].' — Rujukan capaian dan konsep; teks, contoh, dan soal disusun ulang oleh guru.']]);
        ksort($files);
        $manifest = [
            'schema_version' => '1.0', 'format' => 'pluto-media', 'media_id' => 'plm-'.$mediaId, 'package_version' => $version, 'minimum_player_version' => '1.0',
            'title' => $s['title'], 'jenjang' => $s['jenjang'], 'grade' => $s['grade'], 'phase' => $s['phase'], 'subject' => $s['subject'], 'topic' => $s['topic'],
            'description' => $s['desc'], 'duration_minutes' => array_sum(array_map(fn ($p) => $p['min'], $this->pages())),
            'learning_objectives' => array_map(fn ($o) => $o['code'].' '.$o['text'], $objectives), 'objectives' => $objectives,
            'pages' => $pagePaths, 'activities' => $actPaths, 'assets' => [], 'content_hashes' => [],
            'author' => $s['author'], 'school' => $s['school'], 'attribution' => [$s['book']], 'sources' => $sources,
            'rights' => ['mode' => 'marketplace', 'license_id' => $licenseId], 'snapshot_hash' => hash('sha256', $json($files)),
            'snapshot_date' => '2026-11-20T08:00:00+07:00', 'generator' => 'Pluto Studio 1.0',
        ];
        foreach ($files as $path => $content) {
            $manifest['content_hashes'][] = ['path' => $path, 'sha256' => hash('sha256', $content)];
        }
        if (! empty($opts['asset_unclear'])) {
            // contoh paket bermasalah: aset tanpa status hak (untuk AT-04)
            $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
            $files['assets/images/a1-foto-internet.png'] = $png;
            $manifest['assets'][] = ['path' => 'assets/images/a1-foto-internet.png', 'sha256' => hash('sha256', $png), 'size' => strlen($png), 'mime' => 'image/png', 'kind' => 'image',
                'duration_seconds' => null, 'alt_text' => 'Foto dari internet', 'rights' => 'belum_jelas', 'attribution' => null];
        }
        @unlink($dest);
        $zip = new ZipArchive();
        $zip->open($dest, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $fixed = mktime(0, 0, 0, 1, 1, 2026);
        $zip->addFromString('manifest.json', $json($manifest));
        $zip->setMtimeName('manifest.json', $fixed);
        foreach ($files as $path => $content) {
            if (! empty($opts['corrupt']) && str_starts_with($path, 'content/pages/page-02')) {
                $content .= ' '; // isi diubah setelah checksum dihitung → paket korup
            }
            $zip->addFromString($path, $content);
            $zip->setMtimeName($path, $fixed);
        }
        $zip->close();
    }
}
