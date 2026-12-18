<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    public const ROLES = ['admin' => 'Admin marketplace', 'kurator' => 'Kurator', 'guru' => 'Guru/kreator', 'pembeli' => 'Pembeli individu'];

    protected $guarded = ['id'];

    protected $hidden = ['password', 'remember_token', 'studio_token_hash'];

    protected function casts(): array
    {
        return ['email_verified_at' => 'datetime', 'last_login_at' => 'datetime', 'password' => 'hashed'];
    }

    public function school() { return $this->belongsTo(School::class); }
    public function creatorProfile() { return $this->hasOne(CreatorProfile::class); }
    public function products() { return $this->hasMany(Product::class, 'creator_id'); }

    public function isAdmin(): bool { return $this->role === 'admin'; }
    public function isCurator(): bool { return in_array($this->role, ['kurator', 'admin'], true); }
    public function isCreator(): bool { return $this->role === 'guru'; }
    /** Pembeli sekolah: mewakili sekolah sesuai otorisasi. */
    public function isSchoolBuyer(): bool { return $this->school_id && $this->school_role === 'pengelola'; }

    public function roleLabel(): string
    {
        if ($this->isSchoolBuyer()) {
            return 'Pembeli sekolah';
        }
        return self::ROLES[$this->role] ?? $this->role;
    }
}
