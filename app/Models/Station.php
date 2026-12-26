<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class Station extends Authenticatable
{
    use Notifiable;

    protected $table = 'stations';

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $fillable = [
        'unique_identifier',
        'name',
        'email',
        'password',
        'role',
        'permissions',
        'disable_manual',
    ];

    protected $casts = [
        'permissions' => 'array',
        'disable_manual' => 'boolean',
        'is_active' => 'boolean',
        'revoked_at' => 'datetime',
        'email_verified_at' => 'datetime',
        'access_expires_at' => 'datetime',
        'remaining_access_days' => 'integer',
        'expiry_warning_sent_at' => 'datetime',
        'expiry_notice_sent_at' => 'datetime',
        'last_seen_at' => 'datetime',
        'failed_login_attempts' => 'integer',
        'login_cooloff_count' => 'integer',
        'login_cooloff_until' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (Station $station): void {
            $station->access_expires_at ??= now()->addMonthsNoOverflow(2);
        });
    }

    public function masterLists()
    {
        return $this->hasMany(MasterList::class);
    }

    public function scanLogs()
    {
        return $this->hasMany(ScanLog::class);
    }

    public function returnedPackages()
    {
        return $this->hasMany(ReturnedPackage::class);
    }

    public function deliveryNotes()
    {
        return $this->hasMany(DeliveryNote::class);
    }

    public function smsNotifications()
    {
        return $this->hasMany(SmsNotification::class);
    }

    public function rent()
    {
        return $this->hasOne(\App\Models\StationRent::class);
    }
    
}
