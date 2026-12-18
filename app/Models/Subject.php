<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Subject extends Model
{
    protected $table = 'subjects';
    protected $guarded = [];

    protected function casts(): array
    {
        return ['active'=>'boolean'];
    }

    public function level() { return $this->belongsTo(EducationLevel::class, 'education_level_id'); }
    public function parent() { return $this->belongsTo(Subject::class, 'parent_id'); }
    public function vocational() { return $this->belongsTo(VocationalField::class, 'vocational_field_id'); }
    public function topics() { return $this->hasMany(Topic::class); }
    public function aliases() { return $this->hasMany(TaxonomyAlias::class, 'target_id')->where('target_type', 'subject'); }
    public function fitsGrade(?int $n): bool { return $n === null || (($this->grade_from === null || $n >= $this->grade_from) && ($this->grade_to === null || $n <= $this->grade_to)); }
}
