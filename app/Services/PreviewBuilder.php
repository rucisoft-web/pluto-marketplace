<?php

namespace App\Services;

use App\Models\MediaVersion;
use App\Models\PreviewAsset;
use App\Models\PreviewPackage;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

/**
 * Menurunkan paket contoh (pratinjau) dari paket penuh di server — MK-PR-02/03.
 * Hanya halaman yang dipilih kreator beserta aktivitas & aset yang dirujuknya yang disalin
 * ke penyimpanan terpisah. URL paket penuh tidak pernah dikirim ke browser pengunjung.
 */
class PreviewBuilder
{
    public static function build(MediaVersion $v): PreviewPackage
    {
        $disk = Storage::disk('local');
        $dir = 'previews/v'.$v->id;
        $disk->deleteDirectory($dir);
        $existing = PreviewPackage::where('media_version_id', $v->id)->first();
        $existing?->assets()->delete();

        $pp = PreviewPackage::updateOrCreate(['media_version_id' => $v->id], [
            'status' => 'siap', 'pages' => [], 'storage_dir' => $dir, 'error' => null,
            'page_total' => $v->page_count, 'activity_total' => $v->activity_count, 'activity_sample' => 0,
        ]);

        try {
            if (! $v->package_key || ! $disk->exists($v->package_key)) {
                throw new RuntimeException('Paket tidak ditemukan.');
            }
            $wanted = array_values(array_unique((array) ($v->preview_pages ?? [])));
            if (! $wanted) {
                throw new RuntimeException('Kreator belum memilih halaman contoh.');
            }
            $index = collect($v->page_index ?? [])->keyBy('id');
            $zip = new ZipArchive();
            if ($zip->open($disk->path($v->package_key), ZipArchive::RDONLY) !== true) {
                throw new RuntimeException('Paket tidak dapat dibuka.');
            }
            $manifestAssets = collect($v->manifest['assets'] ?? [])->keyBy('path');
            $pages = [];
            $assetRefs = [];
            $sample = 0;
            foreach ($wanted as $pid) {
                $info = $index->get($pid);
                if (! $info) {
                    continue;
                }
                $pg = json_decode((string) $zip->getFromName($info['path']), true);
                if (! is_array($pg)) {
                    continue;
                }
                foreach ($pg['components'] as &$c) {
                    if (($c['type'] ?? '') === 'activity' && ! empty($c['props']['ref'])) {
                        $a = json_decode((string) $zip->getFromName($c['props']['ref']), true) ?: [];
                        $c['props'] = array_merge($a['params'] ?? [], ['template' => $a['template'] ?? ($c['props']['template'] ?? null)]);
                        $sample++;
                    }
                    // tombol navigasi ke halaman yang tidak termasuk contoh dinonaktifkan
                    if (($c['type'] ?? '') === 'button' && ($c['props']['action'] ?? '') === 'goto') {
                        $c['props']['action'] = 'next';
                    }
                }
                unset($c);
                self::collectRefs($pg, $assetRefs, $manifestAssets->keys()->all());
                $pg['teacher_notes'] = null; // catatan guru tidak ditampilkan di contoh publik
                $pages[] = $pg;
            }
            foreach (array_keys($assetRefs) as $path) {
                if (! PackageInspector::safePath($path)) {
                    continue;
                }
                $bytes = $zip->getFromName($path);
                if ($bytes === false) {
                    continue;
                }
                $key = $dir.'/'.$path;
                $disk->put($key, $bytes);
                PreviewAsset::create([
                    'preview_package_id' => $pp->id, 'path' => $path, 'storage_key' => $key,
                    'mime' => $manifestAssets[$path]['mime'] ?? 'application/octet-stream', 'size' => strlen($bytes),
                ]);
            }
            $zip->close();
            if (! $pages) {
                throw new RuntimeException('Halaman contoh tidak ditemukan di paket.');
            }
            $pp->update(['pages' => $pages, 'activity_sample' => $sample]);
        } catch (\Throwable $e) {
            $pp->update(['status' => 'gagal', 'error' => $e->getMessage()]);
        }

        return $pp->fresh();
    }

    private static function collectRefs($node, array &$out, array $known): void
    {
        if (is_array($node)) {
            foreach ($node as $x) {
                self::collectRefs($x, $out, $known);
            }
        } elseif (is_string($node) && str_starts_with($node, 'assets/') && in_array($node, $known, true)) {
            $out[$node] = true;
        }
    }
}
