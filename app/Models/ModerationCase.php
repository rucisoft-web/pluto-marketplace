<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ModerationCase extends Model
{
    protected $table = 'moderation_cases';
    protected $guarded = [];

    protected function casts(): array
    {
        return ['history'=>'array','closed_at'=>'datetime'];
    }

    public function product() { return $this->belongsTo(Product::class); }
    public function reporter() { return $this->belongsTo(User::class, 'reporter_id'); }
    public function handler() { return $this->belongsTo(User::class, 'handler_id'); }
    public function addHistory(?User $u, string $text): void
    {
        $h = $this->history ?? [];
        $h[] = ['t' => now()->toIso8601String(), 'by' => $u?->name ?? 'Sistem', 'text' => $text];
        $this->history = $h;
    }
}
