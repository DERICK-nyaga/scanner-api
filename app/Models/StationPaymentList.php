<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StationPaymentList extends Model
{
    protected $fillable = [
        'station_id',
        'title',
        'list_month',
        'upload_date',
        'uploaded_at',
        'source_type',
        'status',
        'hidden_columns',
    ];

    protected $casts = [
        'list_month'     => 'date',
        'uploaded_at'    => 'datetime',
        'hidden_columns' => 'array',
    ];

    public function breakdowns(): HasMany
    {
        return $this->hasMany(StationPaymentBreakdown::class, 'payment_list_id');
    }

    public function refreshStatus(): void
    {
        $total = $this->breakdowns()->count();
        if ($total === 0) {
            $this->update(['status' => 'pending']);
            return;
        }

        $paidCount = $this->breakdowns()->where('payment_status', 'paid')->count();
        $nextStatus = match (true) {
            $paidCount === 0      => 'pending',
            $paidCount === $total => 'paid',
            default               => 'partially_paid',
        };

        if ($this->status !== $nextStatus) {
            $this->update(['status' => $nextStatus]);
        }
    }
}