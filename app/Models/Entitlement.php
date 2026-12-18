<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Entitlement extends Model
{
    protected $table = 'entitlements';
    protected $guarded = [];

    protected function casts(): array
    {
        return ['upgrades'=>'boolean','starts_at'=>'datetime','ends_at'=>'datetime'];
    }

    public function user() { return $this->belongsTo(User::class); }
    public function school() { return $this->belongsTo(School::class); }
    public function product() { return $this->belongsTo(Product::class); }
    public function version() { return $this->belongsTo(MediaVersion::class, 'media_version_id'); }
    public function item() { return $this->belongsTo(OrderItem::class, 'order_item_id'); }
    public function isActive(): bool { return $this->status === 'aktif' && (! $this->ends_at || $this->ends_at->isFuture()); }
}
