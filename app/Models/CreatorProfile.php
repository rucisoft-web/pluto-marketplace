<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CreatorProfile extends Model
{
    protected $table = 'creator_profiles';
    protected $guarded = [];

    protected function casts(): array
    {
        return ['verified_at'=>'datetime'];
    }

    protected $hidden = ['bank_account_no', 'npwp'];
    public function user() { return $this->belongsTo(User::class); }
    public function maskedAccount(): ?string { return $this->bank_account_no ? str_repeat('•', max(0, strlen($this->bank_account_no) - 4)).substr($this->bank_account_no, -4) : null; }
}
