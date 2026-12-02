<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class AccessInvite extends Model
{
    protected $fillable = [
        'token_hash',
        'label',
        'station_id',
        'role',
        'max_uses',
        'uses_count',
        'expires_at',
        'revoked_at',
        'used_at',
        'used_by_user_id',
        'created_by_user_id',
        'user_id',
        'invite_url',
        'purpose',
    ];

    protected $casts = [
        'expires_at' => 'datetime',
        'revoked_at' => 'datetime',
        'used_at' => 'datetime',
    ];

    public static function generateCode(): string
    {
        return Str::random(40);
    }

    public static function hashCode(string $plainCode): string
    {
        return hash('sha256', trim($plainCode));
    }

    public function isUsable(): bool
    {
        if ($this->revoked_at !== null) {
            return false;
        }
        if ($this->expires_at !== null && $this->expires_at->isPast()) {
            return false;
        }
        if ($this->uses_count >= $this->max_uses) {
            return false;
        }

        return true;
    }
}
