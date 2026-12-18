<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductStat extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['day'=>'date'];
    }

    protected $table = 'product_stats_daily';
    public $timestamps = false;
    public static function bump(int $productId, string $col): void
    {
        $day = now()->toDateString();
        $row = static::firstOrCreate(['product_id' => $productId, 'day' => $day], ['views' => 0, 'previews' => 0]);
        $row->increment($col);
    }
}
