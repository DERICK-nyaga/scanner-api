<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StationDiscrepancyReport extends Model
{
    protected $guarded = [];

    public function station() {
        return $this->belongsTo(Station::class);
    }

    public function items() {
        return $this->hasMany(StationDiscrepancyItem::class, 'report_id');
    }

    public function notifications() {
        return $this->hasMany(StationNotificationLog::class, 'report_id');
    }
}