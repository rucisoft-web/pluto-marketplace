<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LicensePolicy extends Model
{
    protected $table = 'license_policies';
    protected $guarded = [];

    protected function casts(): array
    {
        return ['paid'=>'boolean','active'=>'boolean'];
    }

    public function snapshot(): array
    {
        return $this->only(['code', 'name', 'scope', 'summary', 'terms', 'device_limit', 'duration_days', 'upgrade_policy', 'version']);
    }
}
