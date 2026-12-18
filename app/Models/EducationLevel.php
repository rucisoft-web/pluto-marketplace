<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EducationLevel extends Model
{
    protected $table = 'education_levels';
    protected $guarded = [];

    protected function casts(): array
    {
        return ['active'=>'boolean'];
    }

    public function grades() { return $this->hasMany(Grade::class)->orderBy('number'); }
    public function subjects() { return $this->hasMany(Subject::class)->orderBy('sort'); }
}
