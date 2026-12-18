<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class School extends Model
{
    protected $table = 'schools';
    protected $guarded = [];

    protected function casts(): array
    {
        return ['verified'=>'boolean'];
    }

    public function devices() { return $this->hasMany(SchoolDevice::class); }
    public function members() { return $this->hasMany(User::class); }
    public function entitlements() { return $this->hasMany(Entitlement::class); }
}
