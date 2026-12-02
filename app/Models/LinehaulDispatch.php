<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class LinehaulDispatch extends Model
{
    use HasFactory;

    protected $table = 'linehaul_dispatches';

    protected $fillable = [
        'dispatch_reference',
        'linehaul_company',
        'linehaul_email',
        'handover_person_name',
        'handover_person_phone',
        'otp_code',
        'status',
        'created_by_user_id',
    ];

    public function packages()
    {
        return $this->hasMany(ReturnedPackage::class, 'linehaul_dispatch_id');
    }

    public function creator()
    {
        return $this->belongsTo(Station::class, 'created_by_user_id');
    }
}