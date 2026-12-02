<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SmsMessageTemplate extends Model
{
    protected $fillable = [
        'name',
        'body',
        'is_default',
    ];

    protected $casts = [
        'is_default' => 'boolean',
    ];

    public function campaigns(): HasMany
    {
        return $this->hasMany(SmsCampaign::class);
    }
}