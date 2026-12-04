<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ReturnedPackage extends Model
{
    use HasFactory;

    protected $table = 'returned_packages';

    protected $fillable = [
        'station_id',
        'tracking_number',
        'linehaul_id',
        'courier_phone',
        'reason',
        'note',
        'status',
        'return_date',
        'report_recipient',
        'report_channel',
        'report_sent_at',
    ];

    protected $casts = [
        'return_date' => 'datetime',
        'report_sent_at' => 'datetime',
    ];

    public function station(): BelongsTo
    {
        return $this->belongsTo(Station::class);
    }

    public function pickup(): HasOne
    {
        return $this->hasOne(ReturnPickup::class);
    }
}