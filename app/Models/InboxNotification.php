<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InboxNotification extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['read_at'=>'datetime'];
    }

    protected $table = 'notifications_inbox';
    public static function send(int $userId, string $title, ?string $body = null, ?string $link = null): void
    {
        static::create(['user_id' => $userId, 'title' => $title, 'body' => $body, 'link' => $link]);
    }
}
