<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PaymentEvent extends Model
{
    protected $table = 'payment_events';
    protected $guarded = [];

    protected function casts(): array
    {
        return ['payload'=>'array','signature_valid'=>'boolean','processed_at'=>'datetime'];
    }

    public function order() { return $this->belongsTo(Order::class); }
}
