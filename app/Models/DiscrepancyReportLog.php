<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DiscrepancyReportLog extends Model
{
    use HasFactory;

    protected $fillable = [
        'station_id',
        'action',
        'recipient',
        'initiated_by',
        'valid_scanned_count',
        'missing_count',
        'unexpected_count',
        'filtered_invalid_count',
        'missing_items',
        'unexpected_items',
        'filtered_invalid_scans',
        'recorded_at',
    ];

    protected function casts(): array
    {
        return [
            'valid_scanned_count' => 'integer',
            'missing_count' => 'integer',
            'unexpected_count' => 'integer',
            'filtered_invalid_count' => 'integer',
            'missing_items' => 'array',
            'unexpected_items' => 'array',
            'filtered_invalid_scans' => 'array',
            'recorded_at' => 'datetime',
        ];
    }

    public function station(): BelongsTo
    {
        return $this->belongsTo(Station::class);
    }
}