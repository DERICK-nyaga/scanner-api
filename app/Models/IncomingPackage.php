<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class IncomingPackage extends Model
{
    use HasFactory;

    protected $table = 'incoming_packages';

    protected $fillable = [
        'station',
        'tracking_number',
        'linehaul_id',
        'courier_email',
        'courier_phone',
        'status',
        'arrival_date',
    ];

    protected $casts = [
        'arrival_date' => 'datetime',
    ];

    public function stationRecord()
    {
        return $this->belongsTo(Station::class, 'station', 'name');
    }
}