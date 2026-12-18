<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Grade extends Model
{
    protected $table = 'grades';
    protected $guarded = [];

    protected function casts(): array
    {
        return ['active'=>'boolean'];
    }

    public function level() { return $this->belongsTo(EducationLevel::class, 'education_level_id'); }
}
