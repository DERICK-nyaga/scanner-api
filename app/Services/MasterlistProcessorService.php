<?php

namespace App\Services;

use App\Models\MasterlistContact;
use App\Models\SmsCampaign;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Smalot\PdfParser\Parser as PdfParser;

class MasterlistProcessorService
{
    /**
     * Keywords that indicate a package should NOT receive an SMS.
     */
    private array $excludedKeywords = [
        'jumiapaypost',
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
     * Extract, clean, filter, deduplicate within the new file, and skip numbers
     * that already received a 'sent' SMS on the same calendar day.
     */
    public function importContacts(SmsCampaign $campaign, UploadedFile $file): array
    {
        $rows = $this->extractRowsFromFile($file);
        $today = now()->toDateString();

        // Numbers that already have a 'sent' SMS today (across campaign/history)
        $alreadySentTodayPhones = MasterlistContact::query()
            ->where('sms_campaign_id', $campaign->id)
            ->where('sms_status', 'sent')
            ->whereNotNull('phone')
            ->whereDate('sent_at', $today)
            ->pluck('phone')
            ->flip()
            ->all();

        return DB::transaction(function () use ($campaign, $rows, $alreadySentTodayPhones) {
            $uploadBatchId = (string) Str::uuid();
            $seenEligiblePhonesInBatch = [];

            $batchExtracted = 0;
            $batchEligible = 0;
            $batchExcluded = 0;
            $batchSentToday = 0;

            foreach ($rows as $row) {
                $batchExtracted++;

                $rawPhone = (string) ($row['phone'] ?? '');
                $notes = trim((string) ($row['notes'] ?? ''));
                $customerName = trim((string) ($row['name'] ?? ''));
                $combinedText = trim($rawPhone . ' ' . $notes . ' ' . json_encode($row['extra'] ?? []));

                $normalizedPhone = $this->normalizePhone($rawPhone, keepOnlyFirst: true, sortNumbers: false);
                $exclusionReason = $this->detectExclusionReason($combinedText, $notes);

                if ($exclusionReason !== null) {
                    $eligibilityStatus = 'excluded';
                    $smsStatus = 'skipped';
                    $batchExcluded++;
                } elseif ($normalizedPhone === null) {
                    $eligibilityStatus = 'invalid';
                    $exclusionReason = 'Invalid phone format (must be +254, 254, 07, or 01)';
                    $smsStatus = 'skipped';
                    $batchExcluded++;
                } elseif (isset($alreadySentTodayPhones[$normalizedPhone])) {
                    $eligibilityStatus = 'duplicate';
                    $exclusionReason = 'SMS already sent today';
                    $smsStatus = 'skipped';
                    $batchExcluded++;
                    $batchSentToday++;
                } elseif (isset($seenEligiblePhonesInBatch[$normalizedPhone])) {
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

                MasterlistContact::create([
                    'sms_campaign_id' => $campaign->id,
                    'upload_batch_id' => $uploadBatchId,
                    'raw_phone' => $rawPhone,
                    'phone' => $normalizedPhone,
                    'customer_name' => $customerName ?: null,
                    'notes' => $notes ?: null,
                    'raw_row' => $row,
                    'eligibility_status' => $eligibilityStatus,
                    'exclusion_reason' => $exclusionReason,
                    'sms_status' => $smsStatus,
                    'is_archived' => false,
                    'archived_at' => null,
                ]);
            }

            $activeContacts = $campaign->contacts()->where('is_archived', false);

            $campaign->update([
                'status' => 'draft',
                'total_extracted' => (clone $activeContacts)->count(),
                'total_eligible' => (clone $activeContacts)->where('eligibility_status', 'eligible')->count(),
                'total_excluded' => (clone $activeContacts)->where('eligibility_status', '!=', 'eligible')->count(),
            ]);

            // Return stats specifically for the newly uploaded list
            return [
                'upload_batch_id' => $uploadBatchId,
                'total_extracted' => $batchExtracted,
                'total_eligible' => $batchEligible,
                'total_excluded' => $batchExcluded,
                'skipped_sent_today' => $batchSentToday,
                'campaign_total_extracted' => (int) $campaign->total_extracted,
                'campaign_total_eligible' => (int) $campaign->total_eligible,
                'campaign_total_excluded' => (int) $campaign->total_excluded,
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
     * Extract structured rows from CSV or PDF.
     */
    private function extractRowsFromFile(UploadedFile $file): array
    {
        $extension = strtolower($file->getClientOriginalExtension());

        if ($extension === 'csv') {
            return $this->parseCsv($file->getRealPath());
        }

        if ($extension === 'pdf') {
            return $this->parsePdf($file->getRealPath());
        }

        throw new \InvalidArgumentException('Unsupported file format. Please upload a CSV or PDF file.');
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

            if ($headers === null) {
                $joined = strtolower(implode(' ', $line));
                if (
                    str_contains($joined, 'phone') ||
                    str_contains($joined, 'mobile') ||
                    str_contains($joined, 'contact') ||
                    str_contains($joined, 'note') ||
                    str_contains($joined, 'remark') ||
                    str_contains($joined, 'msisdn')
                ) {
                    $headers = array_map(fn ($h) => strtolower(trim((string) $h)), $line);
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
        $text = $pdf->getText();

        $lines = preg_split('/\r\n|\r|\n/', $text) ?: [];
        $rows = [];

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '') {
                continue;
            }

            $phone = $this->findPhoneInString($trimmed);
            if ($phone === null && !$this->detectExclusionReason($trimmed, $trimmed)) {
                continue;
            }

            $notes = '';
            if ($phone !== null && preg_match('/' . preg_quote($phone, '/') . '(.*)$/', $trimmed, $m)) {
                $notes = trim($m[1]);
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
        if (preg_match('/=?\+?254[\s\-]?(?:7|1)[\d\s\-]{7,12}|=?(?:07|01)[\d\s\-]{7,11}/', $text, $match)) {
            return trim($match[0]);
        }
        return null;
    }
}