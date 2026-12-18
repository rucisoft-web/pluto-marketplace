<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Review extends Model
{
    protected $table = 'reviews';
    protected $guarded = [];

    protected function casts(): array
    {
        return ['checklist'=>'array','evidence'=>'array'];
    }

    public function actor() { return $this->belongsTo(User::class, 'actor_id'); }
    public function version() { return $this->belongsTo(MediaVersion::class, 'media_version_id'); }
    public function product() { return $this->belongsTo(Product::class); }
}
