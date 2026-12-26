<?php

namespace App\Models;

use App\Models\Concerns\RecordsDeletions;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

class DeliveryNote extends Model
{
    use HasFactory;
    use RecordsDeletions;
    use SoftDeletes;

    protected $table = 'delivery_notes';

    protected $fillable = [
        'station_id',
        'type',
        'file_path',
        'original_filename',
    ];

    protected $appends = [
        'hashed_id',
    ];

    public function station()
    {
        return $this->belongsTo(Station::class);
    }

    public static function encodeHashId(int|string $id): string
    {
        $payload = 'delivery_note:'.$id;
        $hmac = hash_hmac('sha256', $payload, (string) config('app.key'));

        return substr($hmac, 0, 16);
    }

    public function getHashedIdAttribute(): string
    {
        return static::encodeHashId($this->getKey());
    }

    public function resolveRouteBinding($value, $field = null)
    {
        if ($field !== null) {
            return parent::resolveRouteBinding($value, $field);
        }

        if (ctype_digit((string) $value)) {
            return static::query()->whereKey((int) $value)->firstOrFail();
        }

        $candidate = static::withTrashed()
            ->get()
            ->first(fn (self $note): bool => hash_equals($note->hashed_id, (string) $value));

        if (! $candidate) {
            abort(404);
        }

        return $candidate;
    }

    /**
     * Called by RecordsDeletions only when force-deleted (permanent purge).
     */
    public function afterForceDeletedCleanup(string $filePath): void
    {
        $cleanPath = ltrim($filePath, '/');
        if ($cleanPath !== '' && Storage::disk('public')->exists($cleanPath)) {
            Storage::disk('public')->delete($cleanPath);
        }
    }
}