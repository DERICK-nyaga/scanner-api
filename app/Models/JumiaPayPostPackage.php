<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class JumiaPayPostPackage extends Model
{
    use HasFactory;

    protected $table = 'jumiapay_post_packages';

    protected $fillable = [
        'tracking_number',
        'customer_name',
        'customer_phone',
        'payment_method',
        'hub_status',
        'received_date',
        'explicit_aging',
        'notes',
        'is_jumiapaypost',
        'detected_keyword',
        'detected_id_number',
        'is_matched',
        'report_sent',
        'last_reported_at',
    ];

    protected $casts = [
        'received_date'    => 'date:Y-m-d',
        'explicit_aging'   => 'integer',
        'is_jumiapaypost'  => 'boolean',
        'is_matched'       => 'boolean',
        'report_sent'      => 'boolean',
        'last_reported_at' => 'datetime',
    ];

    protected $appends = ['age_days', 'is_aging'];

    /**
     * Automatically parse notes and fields for keywords, ID/Passport numbers, and JumiaPayPost on save.
     */
    protected static function booted(): void
    {
        static::saving(function (self $package) {
            $notes = (string) ($package->notes ?? '');
            $haystack = implode(' ', [
                (string) ($package->payment_method ?? ''),
                (string) ($package->hub_status ?? ''),
                $notes,
            ]);

            preg_match('/\b(pkd|picked|paid|pd)\b/i', $notes, $kwMatch);
            preg_match('/\b([A-Z]{1,2}\d{6,9}|\d{7,9})\b/i', $notes, $idMatch);

            $package->detected_keyword   = isset($kwMatch[0]) ? strtoupper($kwMatch[0]) : null;
            $package->detected_id_number = isset($idMatch[0]) ? strtoupper($idMatch[0]) : null;
            $package->is_matched         = (bool) ($package->detected_keyword || $package->detected_id_number);

            if (preg_match('/jumia\s*pay\s*post|jumiapay/i', $haystack)) {
                $package->is_jumiapaypost = true;
            } elseif ($package->is_jumiapaypost === null) {
                $package->is_jumiapaypost = false;
            }
        });
    }

    public function getAgeDaysAttribute(): int
    {
        if ($this->explicit_aging !== null && $this->explicit_aging !== '') {
            return max(0, (int) $this->explicit_aging);
        }

        if (!$this->received_date) {
            return 0;
        }

        return max(0, (int) Carbon::parse($this->received_date)->diffInDays(now(), false));
    }

    public function getIsAgingAttribute(): bool
    {
        return $this->age_days >= 7;
    }

    public function scopeMatched($query)
    {
        return $query->where('is_matched', true);
    }

    public function scopeAging($query)
    {
        return $query->whereDate('received_date', '<=', now()->subDays(7)->toDateString());
    }
}