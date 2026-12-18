<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Rating;

class Ratings
{
    public static function recalc(int $productId): void
    {
        $q = Rating::where('product_id', $productId)->where('status', 'tayang');
        Product::where('id', $productId)->update(['rating_avg' => round((float) $q->avg('stars'), 2), 'rating_count' => $q->count()]);
    }
}
