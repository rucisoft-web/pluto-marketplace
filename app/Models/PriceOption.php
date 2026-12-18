<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PriceOption extends Model
{
    protected $table = 'price_options';
    protected $guarded = [];

    protected function casts(): array
    {
        return ['active'=>'boolean'];
    }

    public function policy() { return $this->belongsTo(LicensePolicy::class, 'license_policy_id'); }
    public function version() { return $this->belongsTo(MediaVersion::class, 'media_version_id'); }
}
