<?php

namespace App\Services;

use App\Models\MasterlistContact;
use App\Models\SmsCampaign;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Smalot\PdfParser\Parser as PdfParser;

class MasterlistProcessorService
{
    public const MASTERLIST_EXPIRY_MINUTES = 30;

    /**
     * Keywords that indicate a package should NOT receive an SMS.
     */
    private array $excludedKeywords = [
        'jumiapaypost',
    ];

    /**
     * Known column header aliases for CSV parsing.
     */
    private array $knownHeaders = [
        'phone',
        'mobile',
        'contact',
        'phone_number',
        'msisdn',
        'notes',
        'note',
        'remarks',
        'status',
        'name',
        'customer_name',
        'customer',
    ];

    /**
     * Archive existing contacts and reset campaign counters without touching message templates
     * or interfering with subsequent uploads.
     */
    public function resetMasterlist(SmsCampaign $campaign): array
    {
        return DB::transaction(function () use ($campaign) {
            $campaign->contacts()
                ->where('is_archived', false)
                ->update([
                    'is_archived' => true,
                    'archived_at' => now(),
                ]);

            $campaign->update([
                'status' => 'draft',
                'laravel_batch_id' => null,
                'total_extracted' => 0,
                'total_eligible' => 0,
                'total_excluded' => 0,
                'total_sent' => 0,
                'total_failed' => 0,
            ]);

            return [
                'total_extracted' => 0,
                'total_eligible' => 0,
                'total_excluded' => 0,
            ];
        });
    }

    /**
     * Archive and reset the active masterlist if its oldest active record is more than
     * 30 minutes old (discarding previous unarchived rows even if SMS were not sent).
     */
    public function expireIfOlderThanThirtyMinutes(SmsCampaign $campaign): bool
    {
        $oldestActiveCreatedAt = $campaign->contacts()
            ->where('is_archived', false)
            ->min('created_at');

        if (! $oldestActiveCreatedAt) {
            return false;
        }

        if (Carbon::parse($oldestActiveCreatedAt)->lte(now()->subMinutes(self::MASTERLIST_EXPIRY_MINUTES))) {
            $this->resetMasterlist($campaign);
            return true;
        }

        return false;
    }

    /**
     * Extract, clean, validate, filter, deduplicate within the new file / fresh 30-minute window,
     * and ensure a customer receives at most one SMS per calendar day across daily uploads.
     */
    public function importContacts(SmsCampaign $campaign, UploadedFile $file): array
    {
        $rows = $this->extractRowsFromFile($file);
        $now = now();
        $todayStart = $now->copy()->startOfDay();
        $todayEnd = $now->copy()->endOfDay();
        $freshCutoff = $now->copy()->subMinutes(self::MASTERLIST_EXPIRY_MINUTES);

        return DB::transaction(function () use (
            $campaign,
            $rows,
            $now,
            $todayStart,
            $todayEnd,
            $freshCutoff
        ) {
            // Reset/archive masterlist if more than 30 minutes old (even if SMS were not sent)
            $this->expireIfOlderThanThirtyMinutes($campaign);

            // Numbers that already received a 'sent' SMS today across all campaigns
            $alreadySentTodayPhones = MasterlistContact::query()
                ->where('sms_status', 'sent')
                ->whereNotNull('phone')
                ->whereBetween('sent_at', [$todayStart, $todayEnd])
                ->pluck('phone')
                ->flip()
                ->all();

            // Numbers already queued/pending/sent today so a customer receives at most one SMS per day
            // across multiple daily masterlist uploads (ignoring previous days)
            $alreadyTargetedTodayPhones = MasterlistContact::query()
                ->where('is_archived', false)
                ->whereNotNull('phone')
                ->where('eligibility_status', 'eligible')
                ->whereIn('sms_status', ['pending', 'queued', 'sent'])
                ->whereBetween('created_at', [$todayStart, $todayEnd])
                ->pluck('phone')
                ->flip()
                ->all();

            // Only check duplicates on active masterlists within the last 30 minutes (ignore >30m old)
            $recentActivePhones = MasterlistContact::query()
                ->where('sms_campaign_id', $campaign->id)
                ->where('is_archived', false)
                ->where('created_at', '>=', $freshCutoff)
                ->whereNotNull('phone')
                ->pluck('phone')
                ->flip()
                ->all();

            $uploadBatchId = (string) Str::uuid();
            $seenEligiblePhonesInBatch = [];
            $recordsToInsert = [];

            $batchExtracted = 0;
            $batchEligible = 0;
            $batchExcluded = 0;
            $batchSentToday = 0;

            foreach ($rows as $row) {
                $batchExtracted++;

                $rawPhone = (string) ($row['phone'] ?? '');
                $notes = trim((string) ($row['notes'] ?? ''));
                $customerName = trim((string) ($row['name'] ?? ''));
                $searchableText = trim($rawPhone . ' ' . $customerName . ' ' . $notes);

                $normalizedPhone = $this->normalizePhone($rawPhone, keepOnlyFirst: true, sortNumbers: false);
                $exclusionReason = $this->detectExclusionReason($searchableText, $notes);

                if ($normalizedPhone === null) {
                    $eligibilityStatus = 'invalid';
                    $exclusionReason = 'Invalid phone format (must be +254, 254, 07, or 01)';
                    $smsStatus = 'skipped';
                    $batchExcluded++;
                } elseif ($exclusionReason !== null) {
                    $eligibilityStatus = 'excluded';
                    $smsStatus = 'skipped';
                    $batchExcluded++;
                } elseif (isset($alreadySentTodayPhones[$normalizedPhone])) {
                    $eligibilityStatus = 'duplicate';
                    $exclusionReason = 'SMS already sent today';
                    $smsStatus = 'skipped';
                    $batchExcluded++;
                    $batchSentToday++;
                } elseif (isset($alreadyTargetedTodayPhones[$normalizedPhone])) {
                    $eligibilityStatus = 'duplicate';
                    $exclusionReason = 'Already queued or eligible for SMS today';
                    $smsStatus = 'skipped';
                    $batchExcluded++;
                } elseif (
                    isset($seenEligiblePhonesInBatch[$normalizedPhone]) ||
                    isset($recentActivePhones[$normalizedPhone])
                ) {
                    $eligibilityStatus = 'duplicate';
                    $exclusionReason = 'Duplicate contact number';
                    $smsStatus = 'skipped';
                    $batchExcluded++;
                } else {
                    $seenEligiblePhonesInBatch[$normalizedPhone] = true;
                    $eligibilityStatus = 'eligible';
                    $smsStatus = 'pending';
                    $batchEligible++;
                }

                $recordsToInsert[] = [
                    'sms_campaign_id' => $campaign->id,
                    'upload_batch_id' => $uploadBatchId,
                    'raw_phone' => $rawPhone,
                    'phone' => $normalizedPhone,
                    'customer_name' => $customerName !== '' ? $customerName : null,
                    'notes' => $notes !== '' ? $notes : null,
                    'raw_row' => json_encode($row),
                    'eligibility_status' => $eligibilityStatus,
                    'exclusion_reason' => $exclusionReason,
                    'sms_status' => $smsStatus,
                    'is_archived' => false,
                    'archived_at' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            foreach (array_chunk($recordsToInsert, 250) as $chunk) {
                MasterlistContact::insert($chunk);
            }

            $activeContacts = $campaign->contacts()->where('is_archived', false);

            $totalExtracted = (clone $activeContacts)->count();
            $totalEligible = (clone $activeContacts)->where('eligibility_status', 'eligible')->count();
            $totalExcluded = (clone $activeContacts)->where('eligibility_status', '!=', 'eligible')->count();

            $campaign->update([
                'status' => 'draft',
                'total_extracted' => $totalExtracted,
                'total_eligible' => $totalEligible,
                'total_excluded' => $totalExcluded,
            ]);

            // Return stats specifically for the newly uploaded list
            return [
                'upload_batch_id' => $uploadBatchId,
                'total_extracted' => $batchExtracted,
                'total_eligible' => $batchEligible,
                'total_excluded' => $batchExcluded,
                'skipped_sent_today' => $batchSentToday,
                'campaign_total_extracted' => $totalExtracted,
                'campaign_total_eligible' => $totalEligible,
                'campaign_total_excluded' => $totalExcluded,
            ];
        });
    }

    /**
     * Clean and normalize the first valid Kenyan phone number without commas or secondary numbers.
     * Example: "+254119995958 / +254119995958" -> "0119995958"
     */
    public function normalizePhone(?string $rawPhone, bool $keepOnlyFirst = true, bool $sortNumbers = false): ?string
    {
        if (blank($rawPhone)) {
            return null;
        }

        $cleanedInput = ltrim(trim($rawPhone), '=');
        $parts = preg_split('/\s*\/\s*/', $cleanedInput) ?: [];

        $normalizedList = [];

        foreach ($parts as $part) {
            $digits = preg_replace('/\D+/', '', $part);

            if (blank($digits)) {
                continue;
            }

            $normalized = $this->normalizeSingleKenyanNumber($digits);

            if ($normalized !== null && !in_array($normalized, $normalizedList, true)) {
                $normalizedList[] = $normalized;

                if ($keepOnlyFirst) {
                    break;
                }
            }
        }

        if (empty($normalizedList)) {
            return null;
        }

        if ($keepOnlyFirst) {
            return $normalizedList[0];
        }

        if ($sortNumbers) {
            sort($normalizedList, SORT_STRING);
        }

        return implode(',', $normalizedList);
    }

    private function normalizeSingleKenyanNumber(string $digits): ?string
    {
        if (Str::startsWith($digits, '254') && strlen($digits) === 12) {
            $local = '0' . substr($digits, 3);
        } elseif (strlen($digits) === 10 && (Str::startsWith($digits, '07') || Str::startsWith($digits, '01'))) {
            $local = $digits;
        } elseif (strlen($digits) === 9 && (Str::startsWith($digits, '7') || Str::startsWith($digits, '1'))) {
            $local = '0' . $digits;
        } else {
            return null;
        }

        if (!preg_match('/^0(?:7\d|1\d)\d{7}$/', $local)) {
            return null;
        }

        return $local;
    }

    /**
     * Returns all unique normalized numbers (e.g. ["0723859310", "0751440986"]).
     *
     * @return array<int, string>
     */
    public function extractNormalizedPhones(?string $rawPhone): array
    {
        if (blank($rawPhone)) {
            return [];
        }

        $cleanedInput = ltrim(trim($rawPhone), '=');
        $parts = preg_split('/\s*\/\s*/', $cleanedInput) ?: [];
        $numbers = [];

        foreach ($parts as $part) {
            $digits = preg_replace('/\D+/', '', $part);
            if (blank($digits)) {
                continue;
            }

            $normalized = $this->normalizeSingleKenyanNumber($digits);
            if ($normalized !== null && !in_array($normalized, $numbers, true)) {
                $numbers[] = $normalized;
            }
        }

        return $numbers;
    }

    /**
     * Checks for excluded keywords (e.g., JumiaPayPost) or ID / passport numbers
     * in the notes indicating the package has already been picked.
     */
    public function detectExclusionReason(string $fullText, string $notes): ?string
    {
        $lowerFull = strtolower($fullText);
        foreach ($this->excludedKeywords as $keyword) {
            if (str_contains($lowerFull, strtolower($keyword))) {
                return "Excluded keyword detected: {$keyword}";
            }
        }

        $targetNote = trim($notes);
        if ($targetNote !== '' && $this->containsPickedDocumentNumber($targetNote)) {
            return 'ID or passport number detected in notes (package already picked)';
        }

        return null;
    }

    /**
     * Detects Kenyan National IDs (7-8 digits), Maisha Namba (9 digits),
     * or passport numbers in notes while avoiding false positives on mobile phone numbers.
     */
    private function containsPickedDocumentNumber(string $text): bool
    {
        $sanitized = preg_replace('/\+?254[\s\-]?(?:7|1)[\d\s\-]{7,12}|\b0[17][\d\s\-]{8,11}\b/', ' ', $text) ?? $text;

        $normalizedUpper = strtoupper($sanitized);
        if (preg_match('/(?:^|[^A-Z0-9])(?:AK|BK|CK)[-\s]?\d{7}(?:[^A-Z0-9]|$)/', $normalizedUpper)) {
            return true;
        }
        if (preg_match('/(?:^|[^A-Z0-9])(?:ID|NATIONAL\s*ID|MAISHA|PASSPORT|PP|NO)[:#\s.-]*([A-Z]{1,2}[-\s]?\d{6,7}|\d{7,9})(?:[^A-Z0-9]|$)/i', $normalizedUpper)) {
            return true;
        }

        if (preg_match('/(?:^|[^\d])(\d{7,9})(?:[^\d]|$)/', $sanitized)) {
            return true;
        }

        return false;
    }

    /**
     * Extract structured rows from CSV, TXT, or PDF.
     */
    private function extractRowsFromFile(UploadedFile $file): array
    {
        $extension = strtolower($file->getClientOriginalExtension());

        return match ($extension) {
            'csv' => $this->parseCsv($file->getRealPath()),
            'txt' => $this->parseTextLines(file_get_contents($file->getRealPath()) ?: ''),
            'pdf' => $this->parsePdf($file->getRealPath()),
            default => throw new \InvalidArgumentException('Unsupported file format. Please upload a CSV, TXT, or PDF file.'),
        };
    }

    private function parseCsv(string $path): array
    {
        $handle = fopen($path, 'r');
        if (!$handle) {
            throw new \RuntimeException('Unable to open uploaded CSV file.');
        }

        $headers = null;
        $rows = [];

        while (($line = fgetcsv($handle)) !== false) {
            if (count(array_filter($line, fn ($v) => trim((string) $v) !== '')) === 0) {
                continue;
            }

            $normalizedCells = array_map(
                fn ($h) => strtolower(preg_replace('/\s+/', '_', trim((string) $h))),
                $line
            );

            if ($headers === null) {
                $matchedHeaders = array_intersect($normalizedCells, $this->knownHeaders);
                if (count($matchedHeaders) >= 1 && (in_array('phone', $matchedHeaders, true) || in_array('mobile', $matchedHeaders, true) || in_array('contact', $matchedHeaders, true) || in_array('phone_number', $matchedHeaders, true) || in_array('msisdn', $matchedHeaders, true))) {
                    $headers = $normalizedCells;
                    continue;
                }
                $headers = [];
            }

            $assoc = [];
            foreach ($line as $idx => $value) {
                $key = $headers[$idx] ?? "col_{$idx}";
                $assoc[$key] = trim((string) $value);
            }

            $phone = $assoc['phone']
                ?? $assoc['mobile']
                ?? $assoc['contact']
                ?? $assoc['phone_number']
                ?? $assoc['msisdn']
                ?? $this->findPhoneInValues(array_values($assoc));

            $notes = $assoc['notes']
                ?? $assoc['note']
                ?? $assoc['remarks']
                ?? $assoc['status']
                ?? '';

            $name = $assoc['name']
                ?? $assoc['customer_name']
                ?? $assoc['customer']
                ?? '';

            $rows[] = [
                'phone' => $phone,
                'name' => $name,
                'notes' => $notes,
                'extra' => $assoc,
            ];
        }

        fclose($handle);
        return $rows;
    }

    private function parsePdf(string $path): array
    {
        $parser = new PdfParser();
        $pdf = $parser->parseFile($path);

        return $this->parseTextLines($pdf->getText());
    }

    private function parseTextLines(string $text): array
    {
        $lines = preg_split('/\r\n|\r|\n/', $text) ?: [];
        $rows = [];

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '') {
                continue;
            }

            $phone = $this->findPhoneInString($trimmed);
            if ($phone === null && $this->detectExclusionReason($trimmed, $trimmed) === null) {
                continue;
            }

            $notes = $trimmed;
            if ($phone !== null) {
                $notes = trim(preg_replace('/' . preg_quote($phone, '/') . '/', ' ', $trimmed, 1) ?? $trimmed);
                $notes = preg_replace('/\s{2,}/', ' ', $notes) ?? $notes;
            }

            $rows[] = [
                'phone' => $phone ?? '',
                'name' => null,
                'notes' => $notes,
                'extra' => ['line' => $trimmed],
            ];
        }

        return $rows;
    }

    private function findPhoneInValues(array $values): ?string
    {
        foreach ($values as $val) {
            $found = $this->findPhoneInString((string) $val);
            if ($found !== null) {
                return $found;
            }
        }
        return null;
    }

    private function findPhoneInString(string $text): ?string
    {
        if (preg_match('/(?:^|[^\d])(=?\+?254[\s\-]?(?:7|1)\d[\d\s\-]{6,10}|=?(?:07|01)\d[\d\s\-]{6,9})(?:[^\d]|$)/', $text, $match)) {
            return trim($match[1]);
        }
        return null;
    }
}