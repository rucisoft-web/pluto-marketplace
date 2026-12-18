<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Payout extends Model
{
    protected $table = 'payouts';
    protected $guarded = [];

    protected function casts(): array
    {
        return ['bank_snapshot'=>'array','processed_at'=>'datetime'];
    }

    public function creator() { return $this->belongsTo(User::class, 'creator_id'); }
}
