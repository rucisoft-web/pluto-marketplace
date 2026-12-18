<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MediaVersion extends Model
{
    protected $table = 'media_versions';
    protected $guarded = [];

    protected function casts(): array
    {
        return ['manifest'=>'array','interaction_types'=>'array','page_index'=>'array','validation'=>'array','extra_classifications'=>'array','objectives'=>'array','sources'=>'array','third_party_assets'=>'array','preview_pages'=>'array','rights_declared'=>'boolean','submitted_at'=>'datetime','decided_at'=>'datetime','published_at'=>'datetime'];
    }

    protected $hidden = ['package_key', 'manifest'];
    public function product() { return $this->belongsTo(Product::class); }
    public function images() { return $this->hasMany(ProductImage::class)->orderBy('sort'); }
    public function prices() { return $this->hasMany(PriceOption::class); }
    public function preview() { return $this->hasOne(PreviewPackage::class); }
    public function reviews() { return $this->hasMany(Review::class)->orderByDesc('id'); }
    public function level() { return $this->belongsTo(EducationLevel::class, 'education_level_id'); }
    public function grade() { return $this->belongsTo(Grade::class); }
    public function subject() { return $this->belongsTo(Subject::class); }
    public function topic() { return $this->belongsTo(Topic::class); }
    public function vocational() { return $this->belongsTo(VocationalField::class, 'vocational_field_id'); }
    public function editable(): bool { return in_array($this->status, ['draf', 'validasi_gagal', 'revisi'], true); }
}
