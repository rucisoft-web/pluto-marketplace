<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PreviewPackage extends Model
{
    protected $table = 'preview_packages';
    protected $guarded = [];

    protected function casts(): array
    {
        return ['pages'=>'array'];
    }

    public function assets() { return $this->hasMany(PreviewAsset::class); }
    public function version() { return $this->belongsTo(MediaVersion::class, 'media_version_id'); }
}
