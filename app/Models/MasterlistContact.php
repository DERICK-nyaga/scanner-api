<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MasterlistContact extends Model
{
    protected $fillable = [
        'sms_campaign_id',
        'raw_phone',
        'phone',
        'customer_name',
        'notes',
        'raw_row',
        'eligibility_status',
        'exclusion_reason',
        'sms_status',
        'provider_message_id',
        'error_message',
        'sent_at',
        'is_archived',
        'archived_at',
    ];

    protected $casts = [
        'raw_row' => 'array',
        'sent_at' => 'datetime',
        'archived_at' => 'datetime',
    ];

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(SmsCampaign::class, 'sms_campaign_id');
    }
}