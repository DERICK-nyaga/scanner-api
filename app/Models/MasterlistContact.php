<?php

namespace App\Models;

use App\Support\IdMasker;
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
        'is_archived' => 'boolean',
        'archived_at' => 'datetime',
    ];

    protected $appends = [
        'public_id',
    ];

    public function getPublicIdAttribute(): string
    {
        return IdMasker::encode($this->getKey());
    }

    public function resolveRouteBinding($value, $field = null)
    {
        $column = $field ?? $this->getRouteKeyName();
        $decodedId = IdMasker::decode((string) $value);

        if ($decodedId !== null && $column === $this->getKeyName()) {
            return $this->where($this->getKeyName(), $decodedId)->firstOrFail();
        }

        return $this->where($column, $value)->firstOrFail();
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(SmsCampaign::class, 'sms_campaign_id');
    }
}