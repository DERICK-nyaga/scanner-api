<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SmsCampaign extends Model
{
    protected $fillable = [
        'title',
        'sms_message_template_id',
        'default_message',
        'batch_size',
        'status',
        'laravel_batch_id',
        'total_extracted',
        'total_eligible',
        'total_excluded',
        'total_sent',
        'total_failed',
    ];

    public function template(): BelongsTo
    {
        return $this->belongsTo(SmsMessageTemplate::class, 'sms_message_template_id');
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(MasterlistContact::class);
    }

    public function eligibleContacts(): HasMany
    {
        return $this->contacts()->where('eligibility_status', 'eligible');
    }
}