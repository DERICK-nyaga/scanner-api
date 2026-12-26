<?php

namespace App\Models;

use App\Models\Concerns\HasMaskedRouteKey;
use App\Models\Concerns\RecordsDeletions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Invoice extends Model
{
    use HasMaskedRouteKey, RecordsDeletions, SoftDeletes;

    protected $fillable = [
        'station_id',
        'invoice_number',
        'input_type',
        'text_content',
        'ocr_text',
        'extracted_keywords',
        'ocr_status',
        'payment_status',
        'payment_message',
        'paid_at',
        'paid_by',
        'file_path',
        'original_filename',
        'mime_type',
        'file_size',
    ];

    protected $casts = [
        'extracted_keywords' => 'array',
        'paid_at'            => 'datetime',
    ];

    protected $hidden = ['file_path'];

    protected $appends = ['file_url'];

    public function station(): BelongsTo
    {
        return $this->belongsTo(Station::class);
    }

    public function getFileUrlAttribute(): ?string
    {
        return $this->file_path ? route('api.invoices.file', $this) : null;
    }
}