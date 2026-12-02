<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StationNotificationLog extends Model
{
    protected $guarded = [];

    public function station() {
        return $this->belongsTo(Station::class);
    }

    public function report() {
        return $this->belongsTo(StationDiscrepancyReport::class, 'report_id');
    }
}