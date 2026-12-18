<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Setting extends Model
{
    protected $table = 'settings';
    protected $primaryKey = 'key';
    public $incrementing = false;
    protected $keyType = 'string';
    protected $guarded = [];

    public const DEFAULTS = [
        'commission_percent' => '20',      // potongan platform (%)
        'payment_fee_percent' => '0',      // biaya gateway yang dibebankan ke kreator (%)
        'admin_fee' => '0',                // biaya administrasi per pesanan (Rp) untuk pembeli
        'hold_days' => '7',                // masa tahan sebelum saldo dapat dicairkan
        'payout_minimum' => '50000',       // ambang minimum pencairan (Rp)
        'order_expiry_hours' => '24',
        'paid_enabled' => '1',             // transaksi berbayar aktif (0 = hanya katalog gratis)
        'tax_note' => 'Harga sudah termasuk pajak sesuai ketentuan yang berlaku. Rincian pajak mengikuti konfigurasi yang disetujui.',
    ];

    public static function get(string $key, $default = null)
    {
        $all = Cache::remember('mk-settings', 300, fn () => static::pluck('value', 'key')->all());
        return $all[$key] ?? self::DEFAULTS[$key] ?? $default;
    }

    public static function put(string $key, $value): void
    {
        static::updateOrCreate(['key' => $key], ['value' => (string) $value]);
        Cache::forget('mk-settings');
    }

    public static function all_(): array
    {
        $out = [];
        foreach (self::DEFAULTS as $k => $v) {
            $out[$k] = static::get($k);
        }
        return $out;
    }
}
