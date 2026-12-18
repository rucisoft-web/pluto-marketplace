<?php

namespace Database\Seeders\Demo;

/** Sampul sederhana (GD) bila tangkapan layar materi tidak tersedia. Font DejaVu (lisensi bebas). */
class CoverArt
{
    public static function make(string $dest, string $title, string $label, string $color): void
    {
        $w = 1280; $h = 720;
        $im = imagecreatetruecolor($w, $h);
        [$r, $g, $b] = sscanf($color, '#%02x%02x%02x');
        $navy = imagecolorallocate($im, 19, 37, 75);
        $accent = imagecolorallocate($im, $r, $g, $b);
        $white = imagecolorallocate($im, 255, 255, 255);
        $gold = imagecolorallocate($im, 226, 160, 33);
        for ($y = 0; $y < $h; $y++) {
            $t = $y / $h;
            $c = imagecolorallocate($im, (int) (19 + ($r - 19) * $t), (int) (37 + ($g - 37) * $t), (int) (75 + ($b - 75) * $t));
            imageline($im, 0, $y, $w, $y, $c);
        }
        imagefilledellipse($im, 1120, 120, 420, 420, imagecolorallocatealpha($im, 255, 255, 255, 110));
        imagefilledellipse($im, 1180, 640, 300, 300, imagecolorallocatealpha($im, 255, 255, 255, 115));
        $bold = __DIR__.'/../fonts/DejaVuSans-Bold.ttf';
        $reg = __DIR__.'/../fonts/DejaVuSans.ttf';
        imagefilledrectangle($im, 80, 90, 80 + 12 * mb_strlen($label) + 60, 140, $gold);
        imagettftext($im, 22, 0, 105, 126, $navy, $bold, $label);
        $lines = explode("\n", wordwrap($title, 24, "\n", true));
        $y = 250;
        foreach (array_slice($lines, 0, 4) as $ln) {
            imagettftext($im, 54, 0, 80, $y, $white, $bold, $ln);
            $y += 80;
        }
        imagettftext($im, 22, 0, 80, 660, $white, $reg, 'Pluto Media · siap diputar offline di Pluto Player');
        imagepng($im, $dest, 6);
        imagedestroy($im);
    }
}
