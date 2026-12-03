<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
        'is_active',
        'revoked_at',
        'current_station_id',
        'pwa_installed_at',
        'last_seen_at',
        'role',
        'remaining_access_days',
        'expiry_warning_sent_at',
        'expiry_notice_sent_at',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'access_expires_at' => 'datetime',
        'is_active' => 'boolean',
        'revoked_at' => 'datetime',
        'current_station_id' => 'integer',
        'pwa_installed_at' => 'datetime',
        'last_seen_at' => 'datetime',
        'remaining_access_days' => 'integer',
        'expiry_warning_sent_at' => 'datetime',
        'expiry_notice_sent_at' => 'datetime',
    ];
}
