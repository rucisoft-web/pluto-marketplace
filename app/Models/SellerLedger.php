<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SellerLedger extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['available_at'=>'datetime'];
    }

    protected $table = 'seller_ledger';
    public function item() { return $this->belongsTo(OrderItem::class, 'order_item_id'); }
}
