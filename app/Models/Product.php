<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    protected $table = 'products';
    protected $guarded = [];

    protected function casts(): array
    {
        return ['interaction_types'=>'array','is_free'=>'boolean','has_video'=>'boolean','published_at'=>'datetime','rating_avg'=>'float'];
    }

    public function creator() { return $this->belongsTo(User::class, 'creator_id'); }
    public function school() { return $this->belongsTo(School::class); }
    public function versions() { return $this->hasMany(MediaVersion::class)->orderByDesc('number'); }
    public function published() { return $this->belongsTo(MediaVersion::class, 'published_version_id'); }
    public function latest() { return $this->belongsTo(MediaVersion::class, 'latest_version_id'); }
    public function level() { return $this->belongsTo(EducationLevel::class, 'education_level_id'); }
    public function grade() { return $this->belongsTo(Grade::class); }
    public function subject() { return $this->belongsTo(Subject::class); }
    public function topic() { return $this->belongsTo(Topic::class); }
    public function vocational() { return $this->belongsTo(VocationalField::class, 'vocational_field_id'); }
    public function taxonomies() { return $this->hasMany(ListingTaxonomy::class); }
    public function ratings() { return $this->hasMany(Rating::class); }
    public function reviews() { return $this->hasMany(Review::class)->orderByDesc('id'); }
    public function isLive(): bool { return $this->status === 'tayang' && $this->published_version_id; }
}
