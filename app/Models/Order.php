<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    protected $table = 'orders';
    protected $guarded = [];

    protected function casts(): array
    {
        return ['billing'=>'array','paid_at'=>'datetime','expires_at'=>'datetime'];
    }

    public function items() { return $this->hasMany(OrderItem::class); }
    public function buyer() { return $this->belongsTo(User::class, 'buyer_id'); }
    public function school() { return $this->belongsTo(School::class); }
    public function events() { return $this->hasMany(PaymentEvent::class)->orderBy('id'); }
}
