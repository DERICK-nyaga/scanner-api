<?php

namespace App\Models;

use App\Support\IdMasker;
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