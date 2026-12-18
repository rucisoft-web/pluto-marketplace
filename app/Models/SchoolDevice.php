<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SchoolDevice extends Model
{
    protected $table = 'school_devices';
    protected $guarded = [];

    public function school() { return $this->belongsTo(School::class); }
}
