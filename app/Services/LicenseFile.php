<?php

namespace App\Services;

use App\Models\Entitlement;
use App\Models\MediaVersion;
use Illuminate\Support\Facades\Storage;

/**
 * Berkas lisensi offline (.pluto-lisensi) bertanda tangan Ed25519 — MK-OR-06.
 * Player dapat memeriksa keasliannya tanpa menghubungi server (kunci publik: /api/lisensi/kunci-publik).
 * Paket .pluto tidak diubah sehingga checksum dari Studio tetap utuh.
 */
class LicenseFile
{
    private static function keypair(): string
    {
        $disk = Storage::disk('local');
        $path = 'keys/license-ed25519.key';
        if (! $disk->exists($path)) {
            $disk->put($path, base64_encode(sodium_crypto_sign_keypair()));
        }
        return base64_decode($disk->get($path));
    }

    public static function publicKey(): string
    {
        return base64_encode(sodium_crypto_sign_publickey(self::keypair()));
    }

    public static function keyId(): string
    {
        return substr(hash('sha256', self::publicKey()), 0, 16);
    }

    public static function make(Entitlement $e, MediaVersion $v): array
    {
        $e->loadMissing(['user', 'school', 'product']);
        $payload = [
            'format' => 'pluto-license',
            'version' => 1,
            'license_id' => $e->code,
            'media_id' => $v->manifest['media_id'] ?? $e->product->media_id,
            'title' => $v->title,
            'package_version' => $v->label,
            'package_sha256' => $v->package_hash,
            'license' => $e->license_code,
            'scope' => $e->scope,
            'holder' => $e->scope === 'sekolah' ? ($e->school?->name ?? '') : $e->user->name,
            'school_npsn' => $e->scope === 'sekolah' ? $e->school?->npsn : null,
            'device_limit' => $e->device_limit,
            'issued_at' => now()->toIso8601String(),
            'valid_until' => $e->ends_at?->toIso8601String(),
            'issuer' => config('app.url'),
            'key_id' => self::keyId(),
        ];
        $msg = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $payload['signature'] = base64_encode(sodium_crypto_sign_detached($msg, sodium_crypto_sign_secretkey(self::keypair())));
        return $payload;
    }

    public static function verify(array $lic): bool
    {
        $sig = base64_decode($lic['signature'] ?? '');
        unset($lic['signature']);
        $msg = json_encode($lic, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return $sig && sodium_crypto_sign_verify_detached($sig, $msg, base64_decode(self::publicKey()));
    }
}
