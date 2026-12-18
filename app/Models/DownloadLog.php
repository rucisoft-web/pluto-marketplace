<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DownloadLog extends Model
{
    protected $table = 'download_logs';
    protected $guarded = [];

    protected function casts(): array { return ['created_at' => 'datetime']; }
    public function user() { return $this->belongsTo(User::class); }
    public function product() { return $this->belongsTo(Product::class); }
    public function version() { return $this->belongsTo(MediaVersion::class, 'media_version_id'); }
    public function entitlement() { return $this->belongsTo(Entitlement::class); }
}
