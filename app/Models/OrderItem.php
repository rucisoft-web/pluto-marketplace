<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderItem extends Model
{
    protected $table = 'order_items';
    protected $guarded = [];

    protected function casts(): array
    {
        return ['license_snapshot'=>'array','commission_rate'=>'float'];
    }

    public function order() { return $this->belongsTo(Order::class); }
    public function product() { return $this->belongsTo(Product::class); }
    public function version() { return $this->belongsTo(MediaVersion::class, 'media_version_id'); }
    public function entitlement() { return $this->hasOne(Entitlement::class); }
}
