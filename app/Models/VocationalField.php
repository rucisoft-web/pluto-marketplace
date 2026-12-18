<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VocationalField extends Model
{
    protected $table = 'vocational_fields';
    protected $guarded = [];

    protected function casts(): array
    {
        return ['active'=>'boolean'];
    }

    public function parent() { return $this->belongsTo(VocationalField::class, 'parent_id'); }
    public function children() { return $this->hasMany(VocationalField::class, 'parent_id'); }
    /** id diri sendiri + seluruh turunan (untuk filter bidang → program → konsentrasi). */
    public static function descendantIds(int $id): array
    {
        $ids = [$id]; $frontier = [$id];
        while ($frontier) { $frontier = static::whereIn('parent_id', $frontier)->pluck('id')->all(); $ids = array_merge($ids, $frontier); }
        return $ids;
    }
}
