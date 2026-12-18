<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Topic extends Model
{
    protected $table = 'topics';
    protected $guarded = [];

    protected function casts(): array
    {
        return ['active'=>'boolean'];
    }

    public function subject() { return $this->belongsTo(Subject::class); }
    public function grade() { return $this->belongsTo(Grade::class); }
}
