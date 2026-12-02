<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class LinehaulCompany extends Model
{
    use HasFactory;

    protected $table = 'linehaul_companies';

    protected $fillable = [
        'name',
        'email',
        'phone',
    ];

    /**
     * Get all dispatches or packages linked to this linehaul company if applicable.
     */
    public function returnedPackages()
    {
        return $this->hasMany(ReturnedPackage::class, 'linehaul_id', 'name');
    }
}