<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StationDiscrepancyItem extends Model
{
    protected $guarded = [];

    public function report() {
        return $this->belongsTo(StationDiscrepancyReport::class, 'report_id');
    }
}