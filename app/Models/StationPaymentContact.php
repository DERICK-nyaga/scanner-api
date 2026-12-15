<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StationPaymentContact extends Model
{
    protected $fillable = [
        'station_id',
        'node_name',
        'normalized_node_name',
        'phone_number',
        'contact_person',
        'payment_method',
        'account_reference',
        'region',
        'notes',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public static function normalizeNodeName(string $name): string
    {
        $clean = strtolower(trim($name));
        $clean = preg_replace('/\s*-\s*/', '-', $clean);
        $clean = preg_replace('/\s+/', ' ', $clean);

        return $clean;
    }
}