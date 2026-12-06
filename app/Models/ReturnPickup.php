<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReturnPickup extends Model
{
    use HasFactory;

    protected $table = 'return_pickups';

    protected $fillable = [
        'returned_package_id',
        'assigned_by',
        'assigned_by_station_id',
        'verified_by',
        'verified_by_station_id',
        'agent_name',
        'agent_phone',
        'agent_id_details',
        'otp_code',
        'otp_hash',
        'otp_expires_at',
        'otp_sent_at',
        'otp_attempts',
        'otp_verified',
        'otp_verified_at',
    ];

    protected $hidden = [
        'otp_hash',
    ];

    protected $casts = [
        'otp_expires_at' => 'datetime',
        'otp_sent_at' => 'datetime',
        'otp_attempts' => 'integer',
        'otp_verified' => 'boolean',
        'otp_verified_at' => 'datetime',
    ];

    public function returnedPackage(): BelongsTo
    {
        return $this->belongsTo(ReturnedPackage::class);
    }

    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    public function assignedByStation(): BelongsTo
    {
        return $this->belongsTo(Station::class, 'assigned_by_station_id');
    }

    public function verifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function verifiedByStation(): BelongsTo
    {
        return $this->belongsTo(Station::class, 'verified_by_station_id');
    }
}