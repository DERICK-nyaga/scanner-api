<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StationPaymentBreakdown extends Model
{
    public const NUMERIC_COLUMNS = [
        'reverse_large',
        'reverse_medium',
        'reverse_small',
        'postpayment_forward_large',
        'postpayment_forward_medium',
        'postpayment_forward_small',
        'prepayment_forward_large',
        'prepayment_forward_medium',
        'prepayment_forward_small',
        'grand_total',
    ];

    protected $fillable = [
        'payment_list_id',
        'station_id',
        'node_name',
        'phone_number',
        'source_type',
        'reverse_large',
        'reverse_medium',
        'reverse_small',
        'postpayment_forward_large',
        'postpayment_forward_medium',
        'postpayment_forward_small',
        'prepayment_forward_large',
        'prepayment_forward_medium',
        'prepayment_forward_small',
        'grand_total',
        'payment_status',
        'paid_at',
        'paid_by',
    ];

    protected $casts = [
        'reverse_large'              => 'decimal:2',
        'reverse_medium'             => 'decimal:2',
        'reverse_small'              => 'decimal:2',
        'postpayment_forward_large'  => 'decimal:2',
        'postpayment_forward_medium' => 'decimal:2',
        'postpayment_forward_small'  => 'decimal:2',
        'prepayment_forward_large'   => 'decimal:2',
        'prepayment_forward_medium'  => 'decimal:2',
        'prepayment_forward_small'   => 'decimal:2',
        'grand_total'                => 'decimal:2',
        'paid_at'                    => 'datetime',
    ];

    public function paymentList(): BelongsTo
    {
        return $this->belongsTo(StationPaymentList::class, 'payment_list_id');
    }

    public function station(): BelongsTo
    {
        return $this->belongsTo(Station::class);
    }
}