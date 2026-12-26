<?php

namespace App\Http\Controllers;

use App\Mail\LoginOtpMail;
use App\Mail\ReturnPickupOtpMail;
use App\Mail\StationDiscrepancyReportMail;
use App\Mail\VerifiedReturnPickupMail;
use App\Models\DiscrepancyReportLog;
use App\Models\MasterList;
use App\Models\PublishedAuditLog;
use App\Models\ReturnedPackage;
use App\Models\ReturnPickup;
use App\Models\ScanLog;
use App\Models\SmsNotification;
use App\Models\Station;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminController extends Controller
{
    private const OTP_TTL_MINUTES = 10;
    private const MAX_OTP_ATTEMPTS = 5;

    protected function eatNow(): Carbon
    {
        return Carbon::now('Africa/Nairobi');
    }

    protected function eatToday(): Carbon
    {
        return Carbon::today('Africa/Nairobi');
    }

    protected function isPrivilegedAccount($account): bool
    {
        return $account && in_array($account->role, ['admin', 'superadmin'], true);
    }

    protected function authorizeStationAccess(Request $request, int $targetStationId, string $message = 'You are not authorized to access this station.'): void
    {
        $scopedStationId = $this->stationScopeId($request);
        abort_if($scopedStationId !== null && $targetStationId !== $scopedStationId, 403, $message);
    }

    /**
     * Standalone view for Admin/Superadmin multi-station mass assign (same linehaul).
     */
    public function massAssignReturnsView(Request $request)
    {
        abort_if(
            ! $this->isPrivilegedAccount($request->user()),
            403,
            'Only administrator and superadmin accounts can access multi-station mass assignment.'
        );

        $returns = ReturnedPackage::with(['pickup', 'station'])
            ->where('status', '!=', 'Returned to Jumia Network')
            ->whereNotNull('linehaul_id')
            ->where('linehaul_id', '!=', '')
            ->latest()
            ->get();

        return view('admin.returns_mass_assign', compact('returns'));
    }

    /**
     * Resolve the authenticated actor into nullable user_id and station_id values
     * so foreign key constraints on users vs. stations never collide.
     *
     * @return array{user_id: int|null, station_id: int|null}
     */
    private function resolveActorColumns($account): array
    {
        if ($account instanceof Station) {
            return [
                'user_id' => null,
                'station_id' => (int) $account->id,
            ];
        }

        if ($account instanceof User && User::whereKey($account->id)->exists()) {
            return [
                'user_id' => (int) $account->id,
                'station_id' => null,
            ];
        }

        return [
            'user_id' => null,
            'station_id' => null,
        ];
    }

    protected function hasDeliverableEmailDomain(string $email): bool
    {
        $domain = strtolower(trim((string) substr(strrchr($email, '@') ?: '', 1)));
        if ($domain === '') {
            return false;
        }

        if (! function_exists('checkdnsrr')) {
            return true;
        }

        return @checkdnsrr($domain, 'MX') || @checkdnsrr($domain, 'A');
    }

    /**
     * Safely coerce an arbitrary input array of scalar/string values into
     * clean trimmed strings without throwing validation errors on numeric or special characters.
     *
     * @return array<int, string>
     */
    protected function normalizeScanCodeList(mixed $items): array
    {
        if (! is_array($items)) {
            return [];
        }

        $normalized = [];
        foreach ($items as $item) {
            if (is_scalar($item) || (is_object($item) && method_exists($item, '__toString'))) {
                $trimmed = trim((string) $item);
                if ($trimmed !== '') {
                    $normalized[] = $trimmed;
                }
            }
        }

        return array_values(array_unique($normalized));
    }

    /**
     * Build reconciled discrepancy lists for a station without strict format filtering.
     *
     * @param  array<int, mixed>  $rawMissingOverride
     * @param  array<int, mixed>  $rawUnexpectedOverride
     * @param  array<int, mixed>  $rawFilteredOverride
     * @return array{
     *     missing: array<int, string>,
     *     unexpected: array<int, string>,
     *     filtered_invalid: array<int, string>,
     *     valid_scanned_count: int,
     *     discrepancy_rows: array<int, array<string, string>>
     * }
     */
    protected function buildStationDiscrepancyPayload(
        Station $station,
        array $rawMissingOverride = [],
        bool $hasMissingOverride = false,
        array $rawUnexpectedOverride = [],
        bool $hasUnexpectedOverride = false,
        array $rawFilteredOverride = []
    ): array {
        $filteredInvalid = [];
        foreach ($this->normalizeScanCodeList($rawFilteredOverride) as $badCode) {
            $upper = strtoupper($badCode);
            if (! in_array($upper, $filteredInvalid, true)) {
                $filteredInvalid[] = $upper;
            }
        }

        $masterCodes = MasterList::query()
            ->where('station_id', $station->id)
            ->where('is_active', true)
            ->pluck('tracking_number')
            ->map(static fn ($code): string => strtoupper(trim((string) $code)))
            ->filter(static fn (string $code): bool => $code !== '')
            ->unique()
            ->values();

        $activeScans = ScanLog::query()
            ->where('station_id', $station->id)
            ->where('is_archived', false)
            ->pluck('tracking_number')
            ->map(static fn ($code): string => strtoupper(trim((string) $code)))
            ->filter(static fn (string $code): bool => $code !== '')
            ->unique()
            ->values();

        $scannedCodes = $activeScans->all();

        if ($hasUnexpectedOverride) {
            $unexpected = [];
            foreach ($this->normalizeScanCodeList($rawUnexpectedOverride) as $item) {
                $upper = strtoupper($item);
                if (! in_array($upper, $unexpected, true)) {
                    $unexpected[] = $upper;
                }
            }
        } else {
            $masterLookup = array_flip($masterCodes->all());
            $unexpected = array_values(array_filter(
                $scannedCodes,
                static fn (string $code): bool => ! isset($masterLookup[$code])
            ));
        }

        if ($hasMissingOverride) {
            $missing = [];
            foreach ($this->normalizeScanCodeList($rawMissingOverride) as $item) {
                $upper = strtoupper($item);
                if (! in_array($upper, $missing, true)) {
                    $missing[] = $upper;
                }
            }
        } else {
            $scannedLookup = array_flip($scannedCodes);
            $missing = $masterCodes
                ->reject(static fn (string $code): bool => isset($scannedLookup[$code]))
                ->values()
                ->all();
        }

        $discrepancyRows = [];
        foreach ($missing as $code) {
            $discrepancyRows[] = [
                'code' => $code,
                'type' => 'Missing',
                'detail' => 'Expected on active master list but not scanned',
            ];
        }
        foreach ($unexpected as $code) {
            $discrepancyRows[] = [
                'code' => $code,
                'type' => 'Unexpected',
                'detail' => 'Scanned code not present on active master list',
            ];
        }
        foreach ($filteredInvalid as $code) {
            $discrepancyRows[] = [
                'code' => $code,
                'type' => 'Filtered Typo / Invalid',
                'detail' => 'Marked as filtered/omitted scan',
            ];
        }

        return [
            'missing' => $missing,
            'unexpected' => $unexpected,
            'filtered_invalid' => $filteredInvalid,
            'valid_scanned_count' => count($scannedCodes),
            'discrepancy_rows' => $discrepancyRows,
        ];
    }

    /**
     * Persist a discrepancy report dispatch or CSV export audit entry.
     *
     * @param  array<int, string>  $missingItems
     * @param  array<int, string>  $unexpectedItems
     * @param  array<int, string>  $filteredInvalidScans
     */
    protected function recordDiscrepancyReportLog(
        Station $station,
        string $action,
        ?string $recipient,
        ?string $initiatedBy,
        int $validScannedCount,
        array $missingItems,
        array $unexpectedItems,
        array $filteredInvalidScans
    ): DiscrepancyReportLog {
        return DiscrepancyReportLog::query()->create([
            'station_id' => $station->id,
            'action' => $action,
            'recipient' => $recipient,
            'initiated_by' => $initiatedBy,
            'valid_scanned_count' => $validScannedCount,
            'missing_count' => count($missingItems),
            'unexpected_count' => count($unexpectedItems),
            'filtered_invalid_count' => count($filteredInvalidScans),
            'missing_items' => array_values($missingItems),
            'unexpected_items' => array_values($unexpectedItems),
            'filtered_invalid_scans' => array_values($filteredInvalidScans),
            'recorded_at' => $this->eatNow(),
        ]);
    }

    /**
     * Format recent report and export history rows for a station,
     * optionally filtered by action/channel.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function recentDiscrepancyHistory(int $stationId, int $limit = 15, ?string $actionFilter = null): array
    {
        $normalizedAction = strtolower(trim((string) $actionFilter));
        $allowedActions = ['email', 'phone', 'log', 'csv_export'];

        $query = DiscrepancyReportLog::query()
            ->where('station_id', $stationId);

        if (in_array($normalizedAction, $allowedActions, true)) {
            $query->where('action', $normalizedAction);
        }

        return $query
            ->latest('recorded_at')
            ->latest('id')
            ->limit($limit)
            ->get()
            ->map(function (DiscrepancyReportLog $entry): array {
                $recordedAt = $entry->recorded_at?->timezone('Africa/Nairobi');

                return [
                    'id' => $entry->id,
                    'action' => $entry->action,
                    'recipient' => $entry->recipient ?? '—',
                    'initiated_by' => $entry->initiated_by ?? 'System',
                    'missing_count' => $entry->missing_count,
                    'unexpected_count' => $entry->unexpected_count,
                    'filtered_invalid_count' => $entry->filtered_invalid_count,
                    'recorded_at' => $recordedAt?->toIso8601String(),
                    'recorded_at_label' => $recordedAt ? $recordedAt->format('Y-m-d H:i').' EAT' : '—',
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Preview discrepancy reconciliation for a station before dispatching the report.
     */
    public function previewDiscrepancyReport(Request $request, $stationId): JsonResponse
    {
        $targetStationId = (int) $stationId;
        $this->authorizeStationAccess($request, $targetStationId, 'You are not authorized to preview discrepancy reports for this station.');

        $station = Station::query()->findOrFail($targetStationId);
        $payload = $this->buildStationDiscrepancyPayload($station);
        $stationLabel = $station->unique_identifier ?: ($station->name ?: "Station #{$station->id}");
        $defaultRecipient = trim((string) config('services.discrepancy_report.recipient', $station->email ?? ($station->manager_email ?? '')));
        $actionFilter = (string) $request->query('history_action', '');

        return response()->json([
            'success' => true,
            'station_id' => $station->id,
            'station_identifier' => $stationLabel,
            'recipient' => $defaultRecipient,
            'missing_items' => $payload['missing'],
            'unexpected_items' => $payload['unexpected'],
            'filtered_invalid_scans' => $payload['filtered_invalid'],
            'omitted_count' => count($payload['filtered_invalid']),
            'discrepancies' => $payload['discrepancy_rows'],
            'total_scanned' => $payload['valid_scanned_count'],
            'history' => $this->recentDiscrepancyHistory($station->id, 15, $actionFilter),
        ]);
    }

    /**
     * Stream a CSV export of reconciled station discrepancies.
     */
    public function exportDiscrepancyReportCsv(Request $request, $stationId): StreamedResponse
    {
        $account = $request->user();
        $targetStationId = (int) $stationId;
        $this->authorizeStationAccess($request, $targetStationId, 'You are not authorized to export discrepancy reports for this station.');

        $station = Station::query()->findOrFail($targetStationId);

        $validated = $request->validate([
            'missing_items' => ['nullable', 'array'],
            'missing_items.*' => ['nullable'],
            'unexpected_items' => ['nullable', 'array'],
            'unexpected_items.*' => ['nullable'],
            'filtered_invalid_scans' => ['nullable', 'array'],
            'filtered_invalid_scans.*' => ['nullable'],
        ]);

        $reconciled = $this->buildStationDiscrepancyPayload(
            station: $station,
            rawMissingOverride: $this->normalizeScanCodeList($validated['missing_items'] ?? []),
            hasMissingOverride: $request->has('missing_items'),
            rawUnexpectedOverride: $this->normalizeScanCodeList($validated['unexpected_items'] ?? []),
            hasUnexpectedOverride: $request->has('unexpected_items'),
            rawFilteredOverride: $this->normalizeScanCodeList($validated['filtered_invalid_scans'] ?? [])
        );

        $stationLabel = $station->unique_identifier ?: ($station->name ?: "Station #{$station->id}");
        $generatedAt = $this->eatNow()->toDateTimeString().' EAT';
        $initiatedBy = $account?->email ?? $account?->name ?? 'Admin';
        $safeSlug = preg_replace('/[^A-Za-z0-9_-]+/', '_', $stationLabel) ?: "station_{$station->id}";
        $filename = 'discrepancy_report_'.$safeSlug.'_'.$this->eatNow()->format('Ymd_His').'.csv';

        $this->recordDiscrepancyReportLog(
            station: $station,
            action: 'csv_export',
            recipient: 'CSV Download',
            initiatedBy: $initiatedBy,
            validScannedCount: (int) $reconciled['valid_scanned_count'],
            missingItems: (array) $reconciled['missing'],
            unexpectedItems: (array) $reconciled['unexpected'],
            filteredInvalidScans: (array) $reconciled['filtered_invalid']
        );

        $sanitizeCsvCell = static function (string $value): string {
            $trimmed = trim($value);
            if ($trimmed !== '' && preg_match('/^[=+\-@\t\r]/', $trimmed) === 1) {
                return "'".$trimmed;
            }

            return $trimmed;
        };

        return response()->streamDownload(function () use (
            $stationLabel,
            $generatedAt,
            $reconciled,
            $sanitizeCsvCell
        ): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            fwrite($handle, "\xEF\xBB\xBF");

            fputcsv($handle, ['Station', 'Generated At', 'Scanned Count', 'Missing Count', 'Unexpected Count', 'Omitted Count']);
            fputcsv($handle, [
                $sanitizeCsvCell($stationLabel),
                $sanitizeCsvCell($generatedAt),
                (string) $reconciled['valid_scanned_count'],
                (string) count($reconciled['missing']),
                (string) count($reconciled['unexpected']),
                (string) count($reconciled['filtered_invalid']),
            ]);
            fputcsv($handle, []);

            fputcsv($handle, ['Code', 'Type', 'Detail', 'Station', 'Generated At']);
            foreach ($reconciled['discrepancy_rows'] as $row) {
                fputcsv($handle, [
                    $sanitizeCsvCell((string) ($row['code'] ?? '')),
                    $sanitizeCsvCell((string) ($row['type'] ?? '')),
                    $sanitizeCsvCell((string) ($row['detail'] ?? '')),
                    $sanitizeCsvCell($stationLabel),
                    $sanitizeCsvCell($generatedAt),
                ]);
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }

    /**
     * Compile and dispatch a station discrepancy report for a selected station.
     */
    public function sendDiscrepancyReport(Request $request, $stationId): JsonResponse
    {
        $account = $request->user();
        $targetStationId = (int) $stationId;
        $this->authorizeStationAccess($request, $targetStationId, 'You are not authorized to send discrepancy reports for this station.');

        $station = Station::query()->findOrFail($targetStationId);

        $validated = $request->validate([
            'missing_items' => ['nullable', 'array'],
            'missing_items.*' => ['nullable'],
            'unexpected_items' => ['nullable', 'array'],
            'unexpected_items.*' => ['nullable'],
            'filtered_invalid_scans' => ['nullable', 'array'],
            'filtered_invalid_scans.*' => ['nullable'],
            'discrepancies' => ['nullable', 'array'],
            'recipient' => ['nullable', 'string', 'max:255'],
            'recipient_email' => ['nullable', 'string', 'max:255'],
            'history_action' => ['nullable', 'string', 'max:32'],
        ]);

        $normalizedMissingOverride = $this->normalizeScanCodeList($validated['missing_items'] ?? []);
        $normalizedUnexpectedOverride = $this->normalizeScanCodeList($validated['unexpected_items'] ?? []);
        $normalizedFilteredOverride = $this->normalizeScanCodeList($validated['filtered_invalid_scans'] ?? []);

        $reconciled = $this->buildStationDiscrepancyPayload(
            station: $station,
            rawMissingOverride: $normalizedMissingOverride,
            hasMissingOverride: $request->has('missing_items'),
            rawUnexpectedOverride: $normalizedUnexpectedOverride,
            hasUnexpectedOverride: $request->has('unexpected_items'),
            rawFilteredOverride: $normalizedFilteredOverride
        );

        $missing = $reconciled['missing'];
        $unexpected = $reconciled['unexpected'];
        $filteredInvalid = $reconciled['filtered_invalid'];
        $missingCount = count($missing);
        $unexpectedCount = count($unexpected);
        $omittedCount = count($filteredInvalid);
        $validScannedCount = $reconciled['valid_scanned_count'];

        $emailDiscrepancies = array_values(array_filter(
            $reconciled['discrepancy_rows'],
            static fn (array $row): bool => in_array($row['type'] ?? '', ['Missing', 'Unexpected'], true)
        ));

        $sentAt = $this->eatNow();
        $stationLabel = $station->unique_identifier ?: ($station->name ?: "Station #{$station->id}");
        $reportedBy = $account?->email ?? $account?->name ?? 'Admin';
        $subject = "Discrepancy Report — {$stationLabel} ("
            ."{$missingCount} missing, "
            ."{$unexpectedCount} unexpected, "
            ."{$omittedCount} omitted)";

        $reportBody = "DISCREPANCY REPORT: {$stationLabel}\n"
            ."Generated at: {$sentAt->toDateTimeString()} EAT\n"
            ."Initiated by: {$reportedBy}\n"
            ."Scanned Count: {$validScannedCount}\n"
            ."Missing Items Total: {$missingCount}\n"
            ."Unexpected Items Total: {$unexpectedCount}\n"
            ."Omitted Scans Total: {$omittedCount}\n\n"
            ."MISSING ITEMS ({$missingCount}):\n"
            .($missingCount > 0 ? '- '.implode("\n- ", $missing) : 'None')."\n\n"
            ."UNEXPECTED ITEMS ({$unexpectedCount}):\n"
            .($unexpectedCount > 0 ? '- '.implode("\n- ", $unexpected) : 'None')."\n\n"
            ."TOTALS SUMMARY:\n"
            ."- Missing Items Total: {$missingCount}\n"
            ."- Unexpected Items Total: {$unexpectedCount}\n"
            ."- Omitted Scans Total: {$omittedCount}";

        $rawRecipient = trim((string) (
            $validated['recipient_email']
            ?? $validated['recipient']
            ?? config('services.discrepancy_report.recipient', $station->email ?? ($station->manager_email ?? ''))
        ));
        $deliveryChannel = 'log';
        $recipientAddress = $rawRecipient !== '' ? $rawRecipient : 'system-log';

        if ($rawRecipient !== '' && filter_var($rawRecipient, FILTER_VALIDATE_EMAIL)) {
            $emailAddress = strtolower($rawRecipient);
            try {
                if (class_exists(StationDiscrepancyReportMail::class)) {
                    Mail::to($emailAddress)->send(new StationDiscrepancyReportMail(
                        station: $station,
                        discrepancies: $emailDiscrepancies,
                        missingItems: $missing,
                        unexpectedItems: $unexpected,
                        filteredInvalidScans: $filteredInvalid,
                        generatedAt: $sentAt->toDateTimeString().' EAT',
                        customSubject: $subject
                    ));
                } else {
                    Mail::raw($reportBody, static function ($message) use ($emailAddress, $subject): void {
                        $message->to($emailAddress)->subject($subject);
                    });
                }

                $deliveryChannel = 'email';
                $recipientAddress = $emailAddress;
            } catch (\Throwable $exception) {
                Log::error('Station discrepancy report email delivery failed; falling back to log.', [
                    'station_id' => $station->id,
                    'recipient' => $emailAddress,
                    'error' => $exception->getMessage(),
                ]);
            }
        } elseif ($rawRecipient !== '') {
            $phone = preg_replace('/[\s().-]+/', '', $rawRecipient);
            if (is_string($phone) && preg_match('/^0([17]\d{8})$/D', $phone, $matches) === 1) {
                $phone = '+254'.$matches[1];
            }
            if (is_string($phone) && preg_match('/^\+?[1-9]\d{6,14}$/D', $phone) === 1) {
                $smsDelivery = $this->sendReturnPackageSms($phone, $reportBody);
                SmsNotification::query()->create([
                    'station_id' => $station->id,
                    'recipient_phone' => $phone,
                    'message_content' => $reportBody,
                    'status' => $smsDelivery['status'],
                ]);
                $deliveryChannel = 'phone';
                $recipientAddress = $phone;
            }
        }

        $this->recordDiscrepancyReportLog(
            station: $station,
            action: $deliveryChannel,
            recipient: $recipientAddress,
            initiatedBy: $reportedBy,
            validScannedCount: $validScannedCount,
            missingItems: $missing,
            unexpectedItems: $unexpected,
            filteredInvalidScans: $filteredInvalid
        );

        $actionFilter = (string) ($validated['history_action'] ?? $request->query('history_action', ''));

        return response()->json([
            'success' => true,
            'station_id' => $station->id,
            'station_identifier' => $stationLabel,
            'channel' => $deliveryChannel,
            'recipient' => $recipientAddress,
            'sent_at' => $sentAt->toIso8601String(),
            'missing_items' => $missing,
            'unexpected_items' => $unexpected,
            'filtered_invalid_scans' => $filteredInvalid,
            'missing_count' => $missingCount,
            'unexpected_count' => $unexpectedCount,
            'omitted_count' => $omittedCount,
            'discrepancies' => $emailDiscrepancies,
            'total_scanned' => $validScannedCount,
            'history' => $this->recentDiscrepancyHistory($station->id, 15, $actionFilter),
            'message' => sprintf(
                'Discrepancy report sent for %s (%d missing, %d unexpected, %d omitted item(s)).',
                $stationLabel,
                $missingCount,
                $unexpectedCount,
                $omittedCount
            ),
        ]);
    }

    public function deliverLoginOtpEmail(string $recipientEmail, string $recipientName, string $otpCode): void
    {
        $normalizedEmail = strtolower(trim($recipientEmail));
        if (! filter_var($normalizedEmail, FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException('Enter a valid email address.');
        }

        Mail::to($normalizedEmail)->send(new LoginOtpMail(
            recipientName: trim($recipientName) !== '' ? trim($recipientName) : $normalizedEmail,
            otpCode: $otpCode,
            expiresInMinutes: self::OTP_TTL_MINUTES
        ));
    }

    /**
     * Scan a file on disk using ClamAV before processing or storing it.
     *
     * @return array{clean: bool, message: string}
     */
    protected function scanFileWithClamAv(string $filePath): array
    {
        $enabled = (bool) config('services.clamav.enabled', false);
        if (! $enabled) {
            return ['clean' => true, 'message' => 'ClamAV scanning disabled.'];
        }

        if (! is_file($filePath) || ! is_readable($filePath)) {
            return ['clean' => true, 'message' => 'Scanner bypassed.'];
        }

        $binary = (string) config('services.clamav.binary', 'clamscan');
        $failOpen = (bool) config('services.clamav.fail_open', true);

        if (! function_exists('exec')) {
            return $failOpen
                ? ['clean' => true, 'message' => 'Scanner unavailable (fail-open).']
                : ['clean' => true, 'message' => 'Scanner bypassed.'];
        }

        $command = escapeshellcmd($binary).' --no-summary '.escapeshellarg($filePath).' 2>&1';
        $output = [];
        $exitCode = 0;

        @exec($command, $output, $exitCode);

        if ($exitCode === 1) {
            Log::warning('Malicious file flagged by ClamAV', [
                'file_path' => $filePath,
                'output' => trim(implode("\n", $output)),
            ]);

            return ['clean' => false, 'message' => 'Malicious content detected in uploaded file.'];
        }

        return ['clean' => true, 'message' => 'File accepted.'];
    }

    public function dashboard()
    {
        $stations = Station::all();
        $masterlistCount = MasterList::where('is_active', true)->count();
        $incomingCount = ScanLog::whereDate('created_at', $this->eatToday())->count();
        $returnsCount = ReturnedPackage::where('status', '!=', 'Returned to Jumia Network')->count();
        $otpCount = ReturnPickup::where('otp_verified', true)->count();

        return view('admin.dashboard', compact(
            'stations',
            'masterlistCount',
            'incomingCount',
            'returnsCount',
            'otpCount'
        ));
    }

    public function index(Request $request)
    {
        $stationId = (int) $request->input('station_id');
        if ($stationId > 0) {
            $this->authorizeStationAccess($request, $stationId);
        }

        $scans = ScanLog::when($stationId > 0, fn ($q) => $q->where('station_id', $stationId))
            ->where('is_archived', false)
            ->latest()
            ->get()
            ->map(function ($scan) {
                $timestamp = $scan->scanned_at ?? $scan->created_at;

                return [
                    'id' => $scan->id,
                    'tracking_number' => $scan->tracking_number ?? $scan->code,
                    'status' => $scan->status ?? 'Scanned',
                    'note' => $scan->note ?? '',
                    'scanned_at' => $timestamp
                        ? Carbon::parse($timestamp)->timezone('Africa/Nairobi')->toDateTimeString()
                        : null,
                ];
            });

        return response()->json($scans);
    }

    public function pollReturnPackages(Request $request): JsonResponse
    {
        $stationId = $this->stationScopeId($request);
        $now = $this->eatNow();

        $rawPackages = ReturnedPackage::with(['pickup', 'station'])
            ->when($stationId !== null, fn ($q) => $q->where('station_id', $stationId))
            ->latest()
            ->get();

        $batchGroups = [];
        foreach ($rawPackages as $pkg) {
            $p = $pkg->pickup;
            if (! $p || $p->otp_verified) {
                continue;
            }
            $hasOtp = $p->otp_sent_at !== null || ! empty($p->otp_hash) || ! empty($p->otp_code);
            if (! $hasOtp) {
                continue;
            }

            $batchKey = ! empty($p->otp_code)
                ? sha1(strtolower(trim((string) $p->agent_phone)).'|'.$p->otp_code.'|'.($p->otp_expires_at?->toIso8601String() ?? ''))
                : 'single-'.$p->id;

            $batchGroups[$batchKey][] = [
                'package_id' => $pkg->id,
                'tracking_number' => $pkg->tracking_number,
            ];
        }

        $items = $rawPackages->map(function (ReturnedPackage $ret) use ($batchGroups, $now): array {
            $stationName = $ret->station?->name ?? ($ret->station_id ? "Station #{$ret->station_id}" : 'Unassigned');
            $linehaulId = trim((string) ($ret->linehaul_id ?? ''));
            $p = $ret->pickup;
            $hasPendingOtp = $p !== null
                && ! $p->otp_verified
                && ($p->otp_sent_at !== null || ! empty($p->otp_hash) || ! empty($p->otp_code));
            $isOtpExpired = $p !== null
                && ! $p->otp_verified
                && $p->otp_expires_at !== null
                && $now->greaterThan($p->otp_expires_at);

            $batchKey = '';
            $batchMembers = [];
            if ($hasPendingOtp && $p !== null) {
                $batchKey = ! empty($p->otp_code)
                    ? sha1(strtolower(trim((string) $p->agent_phone)).'|'.$p->otp_code.'|'.($p->otp_expires_at?->toIso8601String() ?? ''))
                    : 'single-'.$p->id;
                $batchMembers = $batchGroups[$batchKey] ?? [];
            }

            return [
                'id' => $ret->id,
                'tracking_number' => $ret->tracking_number,
                'linehaul_id' => $linehaulId,
                'linehaul_key' => strtoupper($linehaulId),
                'station_id' => $ret->station_id,
                'station_name' => $stationName,
                'station_key' => strtolower(trim($stationName)),
                'return_date_label' => $ret->return_date
                    ? Carbon::parse($ret->return_date)->timezone('Africa/Nairobi')->format('Y-m-d H:i:s')
                    : '—',
                'reason' => $ret->reason ?? '—',
                'status' => $ret->status,
                'otp_already_sent' => $hasPendingOtp,
                'otp_expired' => $isOtpExpired,
                'otp_batch_key' => $batchKey,
                'otp_batch_size' => count($batchMembers),
                'otp_batch_package_ids' => array_column($batchMembers, 'package_id'),
                'otp_batch_tracking_numbers' => array_column($batchMembers, 'tracking_number'),
                'report_sent_at' => $ret->report_sent_at ? $ret->report_sent_at->toIso8601String() : null,
                'report_recipient' => $ret->report_recipient,
                'report_channel' => $ret->report_channel,
                'report_sent_at_label' => $ret->report_sent_at
                    ? $ret->report_sent_at->timezone('Africa/Nairobi')->format('Y-m-d H:i')
                    : null,
                'pickup' => $p ? [
                    'id' => $p->id,
                    'agent_name' => $p->agent_name,
                    'agent_phone' => $p->agent_phone,
                    'agent_id_details' => $p->agent_id_details,
                    'otp_verified' => (bool) $p->otp_verified,
                    'otp_expired' => $isOtpExpired,
                    'otp_sent_at' => $p->otp_sent_at?->toIso8601String(),
                    'otp_expires_at' => $p->otp_expires_at?->toIso8601String(),
                ] : null,
            ];
        });

        return response()->json([
            'returns' => $items,
            'total_count' => $items->count(),
            'polled_at' => $now->toIso8601String(),
        ]);
    }

    public function saveManifestNote(Request $request, $stationId)
    {
        $targetStationId = (int) $stationId;
        $this->authorizeStationAccess($request, $targetStationId);

        $request->validate([
            'code' => 'required|string|max:255',
            'note' => 'nullable|string|max:2000',
        ]);

        $trackingNumber = strtoupper(trim($request->code));

        $masterItem = MasterList::where('station_id', $targetStationId)
            ->where('tracking_number', $trackingNumber)
            ->first();

        if ($masterItem) {
            $masterItem->update(['note' => $request->note]);
        }

        $scanLog = ScanLog::updateOrCreate(
            [
                'station_id' => $targetStationId,
                'tracking_number' => $trackingNumber,
            ],
            [
                'note' => $request->note,
                'is_archived' => false,
                'status' => 'Admin Remark / Unscanned',
            ]
        );

        return response()->json([
            'success' => true,
            'message' => 'Admin note saved successfully and queued for tracking.',
            'data' => $scanLog,
        ]);
    }

    /**
     * Normalize an agent contact input as either a lowercase email address
     * or a trimmed phone string.
     *
     * @return array{channel: string, recipient: string}
     */
    private function normalizeOtpContact(string $rawContact): array
    {
        $trimmed = trim($rawContact);
        $email = filter_var($trimmed, FILTER_VALIDATE_EMAIL);

        if ($email) {
            return [
                'channel' => 'email',
                'recipient' => strtolower($email),
            ];
        }

        $phone = preg_replace('/[\s().-]+/', '', $trimmed);
        if (is_string($phone) && preg_match('/^0([17]\d{8})$/D', $phone, $matches) === 1) {
            $phone = '+254'.$matches[1];
        }

        return [
            'channel' => 'phone',
            'recipient' => is_string($phone) && $phone !== '' ? $phone : $trimmed,
        ];
    }

    private function deliverPickupOtpToContact(
        string $channel,
        string $recipient,
        string $otpCode,
        string $context,
        string $agentName = 'Pickup Agent',
        string $stationName = 'Assigned Station'
    ): bool {
        $message = "Your Jumia Return Pickup OTP code is: {$otpCode}. Valid for ".self::OTP_TTL_MINUTES.' minutes. Provide this to station staff upon package handover.';

        if ($channel === 'email') {
            try {
                Mail::to($recipient)->send(new ReturnPickupOtpMail(
                    agentName: $agentName,
                    stationName: $stationName,
                    otpCode: $otpCode,
                    expiresInMinutes: self::OTP_TTL_MINUTES
                ));

                return false;
            } catch (\Throwable $exception) {
                Log::error('Return pickup OTP email delivery failed.', [
                    'context' => $context,
                    'recipient' => $recipient,
                    'exception' => $exception::class,
                    'error' => $exception->getMessage(),
                ]);

                abort(response()->json([
                    'code' => 'OTP_EMAIL_FAILED',
                    'message' => 'The OTP email could not be sent. Check SMTP mail configuration and try again.',
                ], 502));
            }
        }

        $delivery = $this->sendReturnPackageSms($recipient, $message);
        if (! $delivery['sent']) {
            Log::error('Return pickup OTP SMS delivery failed.', [
                'context' => $context,
                'recipient' => $recipient,
                'status' => $delivery['status'],
            ]);

            abort(response()->json([
                'code' => 'OTP_SMS_FAILED',
                'message' => 'The OTP SMS could not be sent. Check SMS gateway settings and try again.',
            ], 502));
        }

        return (bool) $delivery['simulated'];
    }

    private function dispatchPickupOtp(
        ReturnPickup $pickup,
        ?int $stationId,
        string $context,
        ?string $presetOtpCode = null,
        ?string $stationName = null
    ): bool {
        $otpCode = $presetOtpCode ?? (string) random_int(100000, 999999);
        $now = $this->eatNow();
        $contact = $this->normalizeOtpContact((string) $pickup->agent_phone);

        $pickup->forceFill([
            'agent_phone' => $contact['recipient'],
            'otp_code' => $otpCode,
            'otp_hash' => Hash::make($otpCode),
            'otp_expires_at' => $now->copy()->addMinutes(self::OTP_TTL_MINUTES),
            'otp_sent_at' => $now,
            'otp_attempts' => 0,
            'otp_verified' => false,
            'otp_verified_at' => null,
            'verified_by' => null,
            'verified_by_station_id' => null,
        ])->save();

        $resolvedStationName = $stationName
            ?? $pickup->returnedPackage?->station?->name
            ?? ($stationId !== null ? "Station #{$stationId}" : 'Assigned Station');

        $otpSimulated = $this->deliverPickupOtpToContact(
            $contact['channel'],
            $contact['recipient'],
            $otpCode,
            $context,
            (string) ($pickup->agent_name ?: 'Pickup Agent'),
            $resolvedStationName
        );

        if ($stationId !== null) {
            $channelLabel = $contact['channel'] === 'email' ? 'Email' : 'SMS';
            SmsNotification::query()->create([
                'station_id' => $stationId,
                'recipient_phone' => $contact['recipient'],
                'message_content' => "[{$channelLabel} OTP] Your Jumia Return Pickup OTP code is: {$otpCode}. Valid for ".self::OTP_TTL_MINUTES.' minutes.',
                'status' => $otpSimulated ? 'logged' : 'sent',
            ]);
        }

        return $otpSimulated;
    }

    public function createReturnPickup(Request $request, $returnedPackageId): JsonResponse
    {
        $stationId = $this->stationScopeId($request);
        $packageId = (int) $returnedPackageId;

        $validated = $request->validate([
            'agent_name' => ['required', 'string', 'max:255'],
            'agent_phone' => ['required', 'string', 'max:255'],
            'agent_id_details' => ['required', 'string', 'max:255'],
        ]);

        $contact = $this->normalizeOtpContact($validated['agent_phone']);

        $outcome = DB::transaction(function () use ($request, $packageId, $stationId, $validated, $contact): array {
            $returnedPackage = ReturnedPackage::query()
                ->with('station')
                ->lockForUpdate()
                ->findOrFail($packageId);

            if ($stationId !== null && (int) $returnedPackage->station_id !== $stationId) {
                Log::warning('Single return pickup rejected: station mismatch.', [
                    'actor_id' => $request->user()?->id,
                    'scoped_station_id' => $stationId,
                    'package_id' => $packageId,
                    'package_station_id' => $returnedPackage->station_id,
                ]);

                abort(403, 'You can only assign pickup details to packages belonging to your own station.');
            }

            $stationName = $returnedPackage->station?->name
                ?? ($returnedPackage->station_id ? "Station #{$returnedPackage->station_id}" : 'Unassigned');

            $existing = ReturnPickup::query()
                ->where('returned_package_id', $returnedPackage->id)
                ->lockForUpdate()
                ->first();

            if ($existing && $existing->otp_verified) {
                abort(409, 'Pickup details are locked because the handover OTP has already been verified.');
            }

            $alreadySent = $existing
                && ! $existing->otp_verified
                && ($existing->otp_sent_at !== null || ! empty($existing->otp_hash) || ! empty($existing->otp_code));

            if ($alreadySent) {
                return [
                    'already_sent' => true,
                    'pickup' => $existing,
                    'returned_package' => $returnedPackage,
                    'station_name' => $stationName,
                ];
            }

            $now = $this->eatNow();
            $initialOtpCode = (string) random_int(100000, 999999);
            $actor = $this->resolveActorColumns($request->user());

            if (! $existing) {
                $existing = new ReturnPickup([
                    'returned_package_id' => $returnedPackage->id,
                    'assigned_by' => $actor['user_id'],
                    'assigned_by_station_id' => $actor['station_id'],
                ]);
            } else {
                if (! $existing->assigned_by && $actor['user_id']) {
                    $existing->assigned_by = $actor['user_id'];
                }
                if (! $existing->assigned_by_station_id && $actor['station_id']) {
                    $existing->assigned_by_station_id = $actor['station_id'];
                }
            }

            $existing->forceFill([
                'agent_name' => trim($validated['agent_name']),
                'agent_phone' => $contact['recipient'],
                'agent_id_details' => trim($validated['agent_id_details']),
                'otp_code' => $existing->otp_code ?: $initialOtpCode,
                'otp_hash' => $existing->otp_hash ?: Hash::make($initialOtpCode),
                'otp_expires_at' => $existing->otp_expires_at ?: $now->copy()->addMinutes(self::OTP_TTL_MINUTES),
                'otp_attempts' => $existing->otp_attempts ?? 0,
                'otp_verified' => false,
            ])->save();

            $simulated = $this->dispatchPickupOtp(
                $existing,
                $returnedPackage->station_id,
                'return pickup',
                $initialOtpCode,
                $stationName
            );

            return [
                'already_sent' => false,
                'pickup' => $existing->fresh(),
                'simulated' => $simulated,
            ];
        });

        if (! empty($outcome['already_sent'])) {
            /** @var ReturnPickup $existingPickup */
            $existingPickup = $outcome['pickup'];
            /** @var ReturnedPackage $pkg */
            $pkg = $outcome['returned_package'];
            $isExpired = $existingPickup->otp_expires_at !== null
                && $this->eatNow()->greaterThan($existingPickup->otp_expires_at);

            return response()->json([
                'otp_already_sent' => true,
                'otp_expired' => $isExpired,
                'message' => $isExpired
                    ? 'The previous OTP for this package has expired. Resend a new OTP to continue.'
                    : 'OTP already sent for this package. Enter the handover OTP to continue.',
                'pickup_id' => $existingPickup->id,
                'returned_package_id' => $pkg->id,
                'station_id' => $pkg->station_id,
                'station_name' => $outcome['station_name'],
                'pickup' => [
                    'agent_name' => $existingPickup->agent_name,
                    'agent_phone' => $existingPickup->agent_phone,
                    'agent_id_details' => $existingPickup->agent_id_details,
                    'otp_verified' => false,
                    'otp_expired' => $isExpired,
                ],
            ], 409);
        }

        /** @var ReturnPickup $pickup */
        $pickup = $outcome['pickup'];
        $otpSimulated = (bool) $outcome['simulated'];

        $destinationLabel = $contact['channel'] === 'email'
            ? "email ({$contact['recipient']})"
            : "phone ({$contact['recipient']})";

        return response()->json([
            'message' => $otpSimulated
                ? "OTP generated for {$destinationLabel} and logged to storage/logs/laravel.log."
                : "OTP generated and sent to agent {$destinationLabel}.",
            'pickup_id' => $pickup->id,
            'pickup_ids' => [$pickup->id],
            'package_ids' => [$packageId],
            'pickup' => [
                'agent_name' => $pickup->agent_name,
                'agent_phone' => $pickup->agent_phone,
                'agent_id_details' => $pickup->agent_id_details,
                'otp_verified' => (bool) $pickup->otp_verified,
                'otp_expired' => false,
            ],
        ]);
    }

    public function bulkCreateReturnPickup(Request $request): JsonResponse
    {
        $account = $request->user();
        $isAdmin = $this->isPrivilegedAccount($account);
        $scopedStationId = $this->stationScopeId($request);
        $effectiveStationId = $scopedStationId ?? ($account instanceof Station ? (int) $account->id : null);

        if (! $isAdmin && $effectiveStationId === null) {
            return response()->json([
                'code' => 'STATION_REQUIRED',
                'message' => 'Your account is not assigned to a station. Contact an administrator.',
            ], 403);
        }

        $validated = $request->validate([
            'package_ids' => ['required', 'array', 'min:1', 'max:500'],
            'package_ids.*' => ['required', 'integer', 'distinct'],
            'agent_name' => ['required', 'string', 'max:255'],
            'agent_phone' => ['required', 'string', 'max:255'],
            'agent_id_details' => ['required', 'string', 'max:255'],
            'allow_cross_station' => ['nullable', 'boolean'],
        ]);

        $allowCrossStation = $request->boolean('allow_cross_station');
        if ($allowCrossStation && ! $isAdmin) {
            return response()->json([
                'code' => 'CROSS_STATION_FORBIDDEN',
                'message' => 'Only administrator and superadmin accounts may perform cross-station mass assignments.',
            ], 403);
        }

        $packageIds = array_values(array_unique(array_map('intval', $validated['package_ids'])));
        $contact = $this->normalizeOtpContact($validated['agent_phone']);

        try {
            $outcome = DB::transaction(function () use (
                $account,
                $isAdmin,
                $allowCrossStation,
                $packageIds,
                $effectiveStationId,
                $validated,
                $contact
            ): array {
                $enforceStationScope = ! $isAdmin || ! $allowCrossStation;

                $packages = ReturnedPackage::query()
                    ->with('station')
                    ->whereIn('id', $packageIds)
                    ->when($enforceStationScope && $effectiveStationId !== null, fn ($q) => $q->where('station_id', $effectiveStationId))
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                if ($packages->count() !== count($packageIds)) {
                    $foundIds = $packages->pluck('id')->map(fn ($id): int => (int) $id)->all();
                    $missingOrUnauthorizedIds = array_values(array_diff($packageIds, $foundIds));

                    return [
                        'error_response' => response()->json([
                            'code' => 'STATION_MISMATCH',
                            'message' => 'You can only mass-assign pickup details to packages belonging to your own station.',
                            'unauthorized_package_ids' => $missingOrUnauthorizedIds,
                        ], 403),
                    ];
                }

                $distinctStationIds = $packages->pluck('station_id')->filter()->unique()->values();
                if ($distinctStationIds->count() > 1) {
                    if (! $isAdmin) {
                        return [
                            'error_response' => response()->json([
                                'code' => 'MULTI_STATION_FORBIDDEN',
                                'message' => 'Only administrator and superadmin accounts may perform mass assignments across different stations.',
                            ], 403),
                        ];
                    }

                    $distinctLinehauls = $packages
                        ->map(fn (ReturnedPackage $pkg): string => strtoupper(trim((string) ($pkg->linehaul_id ?? ''))))
                        ->unique()
                        ->values();

                    if ($distinctLinehauls->contains('') || $distinctLinehauls->count() > 1) {
                        return [
                            'error_response' => response()->json([
                                'code' => 'LINEHAUL_MISMATCH',
                                'message' => 'Cross-station mass assignment requires all selected packages to share the exact same Linehaul ID.',
                            ], 422),
                        ];
                    }
                }

                $existingPickups = ReturnPickup::query()
                    ->whereIn('returned_package_id', $packageIds)
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('returned_package_id');

                if ($existingPickups->contains(fn (ReturnPickup $p): bool => (bool) $p->otp_verified)) {
                    return [
                        'error_response' => response()->json([
                            'code' => 'OTP_ALREADY_VERIFIED',
                            'message' => 'One or more selected packages already have a verified handover OTP.',
                        ], 409),
                    ];
                }

                $pendingPickup = $existingPickups->first(function (ReturnPickup $p): bool {
                    return ! $p->otp_verified
                        && ($p->otp_sent_at !== null || ! empty($p->otp_hash) || ! empty($p->otp_code));
                });

                if ($pendingPickup) {
                    $anchorPkg = $packages->firstWhere('id', $pendingPickup->returned_package_id) ?? $packages->first();
                    $stationName = $anchorPkg?->station?->name
                        ?? ($anchorPkg?->station_id ? "Station #{$anchorPkg->station_id}" : 'Unassigned');

                    return [
                        'already_sent' => true,
                        'pickup' => $pendingPickup,
                        'package' => $anchorPkg,
                        'station_name' => $stationName,
                    ];
                }

                $now = $this->eatNow();
                $sharedOtpCode = (string) random_int(100000, 999999);
                $sharedOtpHash = Hash::make($sharedOtpCode);
                $expiresAt = $now->copy()->addMinutes(self::OTP_TTL_MINUTES);
                $actor = $this->resolveActorColumns($account);

                $savedPickups = [];
                foreach ($packages as $package) {
                    $pickup = $existingPickups->get($package->id) ?? new ReturnPickup([
                        'returned_package_id' => $package->id,
                        'assigned_by' => $actor['user_id'],
                        'assigned_by_station_id' => $actor['station_id'],
                    ]);

                    if (! $pickup->assigned_by && $actor['user_id']) {
                        $pickup->assigned_by = $actor['user_id'];
                    }
                    if (! $pickup->assigned_by_station_id && $actor['station_id']) {
                        $pickup->assigned_by_station_id = $actor['station_id'];
                    }

                    $pickup->forceFill([
                        'agent_name' => trim($validated['agent_name']),
                        'agent_phone' => $contact['recipient'],
                        'agent_id_details' => trim($validated['agent_id_details']),
                        'otp_code' => $sharedOtpCode,
                        'otp_hash' => $sharedOtpHash,
                        'otp_expires_at' => $expiresAt,
                        'otp_sent_at' => $now,
                        'otp_attempts' => 0,
                        'otp_verified' => false,
                        'otp_verified_at' => null,
                        'verified_by' => null,
                        'verified_by_station_id' => null,
                    ])->save();

                    $savedPickups[] = $pickup->fresh();
                }

                $stationSummary = $packages
                    ->map(fn (ReturnedPackage $pkg): string => $pkg->station?->name
                        ?? ($pkg->station_id ? "Station #{$pkg->station_id}" : 'Unassigned'))
                    ->unique()
                    ->implode(', ');

                $simulated = $this->deliverPickupOtpToContact(
                    $contact['channel'],
                    $contact['recipient'],
                    $sharedOtpCode,
                    'bulk return pickup',
                    trim($validated['agent_name']),
                    $stationSummary !== '' ? $stationSummary : 'Assigned Station'
                );

                foreach ($distinctStationIds as $pkgStationId) {
                    $channelLabel = $contact['channel'] === 'email' ? 'Email' : 'SMS';
                    $count = count($savedPickups);
                    SmsNotification::query()->create([
                        'station_id' => $pkgStationId,
                        'recipient_phone' => $contact['recipient'],
                        'message_content' => "[{$channelLabel} OTP] Your Jumia Return Pickup OTP code for {$count} package(s) is: {$sharedOtpCode}. Valid for ".self::OTP_TTL_MINUTES.' minutes.',
                        'status' => $simulated ? 'logged' : 'sent',
                    ]);
                }

                return [
                    'already_sent' => false,
                    'pickups' => $savedPickups,
                    'simulated' => $simulated,
                ];
            });
        } catch (\Throwable $exception) {
            if (! ($exception instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface)) {
                Log::error('Unexpected error during bulk return pickup assignment.', [
                    'actor_id' => $account?->id,
                    'scoped_station_id' => $effectiveStationId,
                    'package_ids' => $packageIds,
                    'exception' => $exception::class,
                    'error' => $exception->getMessage(),
                ]);
            }

            throw $exception;
        }

        if (isset($outcome['error_response']) && $outcome['error_response'] instanceof JsonResponse) {
            return $outcome['error_response'];
        }

        if (! empty($outcome['already_sent'])) {
            /** @var ReturnPickup $existingPickup */
            $existingPickup = $outcome['pickup'];
            /** @var ReturnedPackage|null $anchorPkg */
            $anchorPkg = $outcome['package'];
            $isExpired = $existingPickup->otp_expires_at !== null
                && $this->eatNow()->greaterThan($existingPickup->otp_expires_at);

            return response()->json([
                'otp_already_sent' => true,
                'otp_expired' => $isExpired,
                'message' => $isExpired
                    ? 'The previous OTP for one or more selected packages has expired. Resend a new OTP to continue.'
                    : 'OTP already sent for one or more selected packages. Enter the handover OTP to continue.',
                'pickup_id' => $existingPickup->id,
                'returned_package_id' => $anchorPkg?->id,
                'station_id' => $anchorPkg?->station_id,
                'station_name' => $outcome['station_name'],
                'pickup' => [
                    'agent_name' => $existingPickup->agent_name,
                    'agent_phone' => $existingPickup->agent_phone,
                    'agent_id_details' => $existingPickup->agent_id_details,
                    'otp_verified' => false,
                    'otp_expired' => $isExpired,
                ],
            ], 409);
        }

        $pickups = $outcome['pickups'];
        $otpSimulated = (bool) $outcome['simulated'];
        $primaryPickup = $pickups[0];
        $count = count($pickups);
        $destinationLabel = $contact['channel'] === 'email'
            ? "email ({$contact['recipient']})"
            : "phone ({$contact['recipient']})";

        return response()->json([
            'message' => $otpSimulated
                ? "OTP generated for {$count} package(s) ({$destinationLabel}) and logged to storage/logs/laravel.log."
                : "OTP generated for {$count} package(s) and sent to agent {$destinationLabel}.",
            'pickup_id' => $primaryPickup->id,
            'pickup_ids' => collect($pickups)->pluck('id')->values()->all(),
            'package_ids' => $packageIds,
            'pickups_by_package' => collect($pickups)->mapWithKeys(fn (ReturnPickup $p): array => [
                $p->returned_package_id => [
                    'pickup_id' => $p->id,
                    'agent_name' => $p->agent_name,
                    'agent_phone' => $p->agent_phone,
                    'agent_id_details' => $p->agent_id_details,
                    'otp_verified' => (bool) $p->otp_verified,
                    'otp_expired' => false,
                ],
            ])->all(),
            'pickup' => [
                'agent_name' => $primaryPickup->agent_name,
                'agent_phone' => $primaryPickup->agent_phone,
                'agent_id_details' => $primaryPickup->agent_id_details,
                'otp_verified' => false,
                'otp_expired' => false,
            ],
        ]);
    }

    public function updateReturnPickup(Request $request, $pickupId): JsonResponse
    {
        $validated = $request->validate([
            'agent_name' => ['required', 'string', 'max:255'],
            'agent_phone' => ['required', 'string', 'max:255'],
            'agent_id_details' => ['required', 'string', 'max:255'],
        ]);
        $stationId = $this->stationScopeId($request);
        $id = (int) $pickupId;
        $contact = $this->normalizeOtpContact($validated['agent_phone']);

        return DB::transaction(function () use ($id, $stationId, $validated, $contact): JsonResponse {
            $pickup = ReturnPickup::query()
                ->with('returnedPackage.station')
                ->lockForUpdate()
                ->findOrFail($id);

            abort_if($stationId !== null && (int) $pickup->returnedPackage?->station_id !== $stationId, 403);

            if ($pickup->otp_verified) {
                return response()->json([
                    'message' => 'Pickup details are locked because the handover OTP has already been verified.',
                ], 409);
            }

            $newContact = $contact['recipient'];
            $contactChanged = $pickup->agent_phone !== $newContact;

            $pickup->fill([
                'agent_name' => trim($validated['agent_name']),
                'agent_phone' => $newContact,
                'agent_id_details' => trim($validated['agent_id_details']),
            ])->save();

            $otpSimulated = false;
            if ($contactChanged) {
                $stationName = $pickup->returnedPackage?->station?->name
                    ?? ($pickup->returnedPackage?->station_id !== null
                        ? "Station #{$pickup->returnedPackage->station_id}"
                        : 'Assigned Station');

                $otpSimulated = $this->dispatchPickupOtp(
                    $pickup,
                    $pickup->returnedPackage?->station_id,
                    'return pickup update',
                    null,
                    $stationName
                );
                $pickup->refresh();
            }

            $isExpired = $pickup->otp_expires_at !== null
                && $this->eatNow()->greaterThan($pickup->otp_expires_at);

            $message = 'Pickup details updated.';
            if ($contactChanged) {
                $destinationLabel = $contact['channel'] === 'email'
                    ? "email ({$newContact})"
                    : "phone ({$newContact})";
                $message = $otpSimulated
                    ? "Pickup details updated and a replacement OTP for {$destinationLabel} was logged to storage/logs/laravel.log."
                    : "Pickup details updated and a replacement OTP was sent to {$destinationLabel}.";
            }

            return response()->json([
                'success' => true,
                'otp_resent' => $contactChanged,
                'message' => $message,
                'pickup_id' => $pickup->id,
                'pickup' => [
                    'agent_name' => $pickup->agent_name,
                    'agent_phone' => $pickup->agent_phone,
                    'agent_id_details' => $pickup->agent_id_details,
                    'otp_verified' => (bool) $pickup->otp_verified,
                    'otp_expired' => $isExpired,
                ],
            ]);
        });
    }

    public function resendReturnOtp(Request $request, $pickupId): JsonResponse
    {
        $request->validate([
            'pickup_ids' => 'nullable|array',
            'pickup_ids.*' => 'integer',
            'package_ids' => 'nullable|array',
            'package_ids.*' => 'integer',
        ]);

        $stationId = $this->stationScopeId($request);
        $id = (int) $pickupId;

        return DB::transaction(function () use ($id, $stationId, $request): JsonResponse {
            $pickup = ReturnPickup::query()
                ->with('returnedPackage.station')
                ->lockForUpdate()
                ->findOrFail($id);

            $anchorPackage = $pickup->returnedPackage;
            $anchorStationId = $anchorPackage?->station_id !== null ? (int) $anchorPackage->station_id : null;

            abort_if($stationId !== null && $anchorStationId !== $stationId, 403);

            if ($pickup->otp_verified) {
                return response()->json([
                    'message' => 'This pickup OTP has already been verified.',
                ], 409);
            }

            $normalizedRecipient = strtolower(trim((string) $pickup->agent_phone));
            $requestedPickupIds = array_values(array_unique(array_filter(
                array_map('intval', (array) $request->input('pickup_ids', [])),
                fn (int $v): bool => $v > 0
            )));
            $requestedPackageIds = array_values(array_unique(array_filter(
                array_map('intval', (array) $request->input('package_ids', [])),
                fn (int $v): bool => $v > 0
            )));

            $batchPickups = ReturnPickup::query()
                ->with('returnedPackage.station')
                ->where('otp_verified', false)
                ->whereRaw('LOWER(TRIM(agent_phone)) = ?', [$normalizedRecipient])
                ->when($stationId !== null, function ($q) use ($stationId): void {
                    $q->whereHas('returnedPackage', fn ($pkgQuery) => $pkgQuery->where('station_id', $stationId));
                })
                ->where(function ($query) use ($pickup, $anchorStationId, $requestedPickupIds, $requestedPackageIds): void {
                    $query->whereKey($pickup->id);

                    if (! empty($pickup->otp_code)) {
                        $query->orWhere(function ($sub) use ($pickup): void {
                            $sub->where('otp_code', $pickup->otp_code)
                                ->where('otp_expires_at', $pickup->otp_expires_at);
                        });
                    }

                    if (! empty($requestedPickupIds) || ! empty($requestedPackageIds)) {
                        $query->orWhere(function ($matchSub) use ($anchorStationId, $requestedPickupIds, $requestedPackageIds): void {
                            $matchSub->whereHas('returnedPackage', function ($pkgQuery) use ($anchorStationId): void {
                                if ($anchorStationId !== null) {
                                    $pkgQuery->where('station_id', $anchorStationId);
                                } else {
                                    $pkgQuery->whereNull('station_id');
                                }
                            })->where(function ($inner) use ($requestedPickupIds, $requestedPackageIds): void {
                                if (! empty($requestedPickupIds)) {
                                    $inner->orWhereIn('id', $requestedPickupIds);
                                }
                                if (! empty($requestedPackageIds)) {
                                    $inner->orWhereIn('returned_package_id', $requestedPackageIds);
                                }
                            });
                        });
                    }
                })
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($batchPickups->isEmpty()) {
                $batchPickups = collect([$pickup]);
            }

            $stationNames = $batchPickups
                ->map(fn (ReturnPickup $p): string => $p->returnedPackage?->station?->name
                    ?? ($p->returnedPackage?->station_id ? "Station #{$p->returnedPackage->station_id}" : 'Assigned Station'))
                ->unique()
                ->values();
            $stationName = $stationNames->count() > 1
                ? $stationNames->implode(', ')
                : ($stationNames->first() ?? 'Assigned Station');

            $newOtpCode = (string) random_int(100000, 999999);
            $newOtpHash = Hash::make($newOtpCode);
            $now = $this->eatNow();
            $expiresAt = $now->copy()->addMinutes(self::OTP_TTL_MINUTES);
            $contact = $this->normalizeOtpContact((string) $pickup->agent_phone);

            foreach ($batchPickups as $item) {
                $item->forceFill([
                    'agent_phone' => $contact['recipient'],
                    'otp_code' => $newOtpCode,
                    'otp_hash' => $newOtpHash,
                    'otp_expires_at' => $expiresAt,
                    'otp_sent_at' => $now,
                    'otp_attempts' => 0,
                    'otp_verified' => false,
                    'otp_verified_at' => null,
                    'verified_by' => null,
                    'verified_by_station_id' => null,
                ])->save();
            }

            $simulated = $this->deliverPickupOtpToContact(
                $contact['channel'],
                $contact['recipient'],
                $newOtpCode,
                'return pickup resend',
                (string) ($pickup->agent_name ?: 'Pickup Agent'),
                $stationName
            );

            $distinctStationIds = $batchPickups
                ->map(fn (ReturnPickup $p) => $p->returnedPackage?->station_id)
                ->filter()
                ->unique()
                ->values();

            foreach ($distinctStationIds as $pkgStationId) {
                $channelLabel = $contact['channel'] === 'email' ? 'Email' : 'SMS';
                $count = $batchPickups->count();
                SmsNotification::query()->create([
                    'station_id' => $pkgStationId,
                    'recipient_phone' => $contact['recipient'],
                    'message_content' => "[{$channelLabel} Resend OTP] Your new Jumia Return Pickup OTP code for {$count} package(s) is: {$newOtpCode}. Valid for ".self::OTP_TTL_MINUTES.' minutes.',
                    'status' => $simulated ? 'logged' : 'sent',
                ]);
            }

            $destinationLabel = $contact['channel'] === 'email'
                ? "email ({$contact['recipient']})"
                : "phone ({$contact['recipient']})";

            return response()->json([
                'success' => true,
                'otp_resent' => true,
                'otp_expired' => false,
                'message' => $simulated
                    ? "New OTP generated for {$destinationLabel} and logged to storage/logs/laravel.log."
                    : "New OTP sent to {$destinationLabel}. Valid for ".self::OTP_TTL_MINUTES.' minutes.',
                'pickup_id' => $pickup->id,
                'pickup_ids' => $batchPickups->pluck('id')->all(),
                'package_ids' => $batchPickups->pluck('returned_package_id')->filter()->unique()->values()->all(),
                'otp_sent_at' => $now->toIso8601String(),
                'otp_expires_at' => $expiresAt->toIso8601String(),
            ]);
        });
    }

    public function storeReturnPackage(Request $request)
    {
        $assignedStationId = $this->stationScopeId($request);
        $validated = $request->validate([
            'station' => 'nullable|string',
            'station_id' => 'nullable|integer|exists:stations,id',
            'linehaul_id' => 'required|string|max:255',
            'tracking_numbers' => 'required|array|min:1',
            'tracking_numbers.*' => 'required|string|max:255',
        ]);

        $stationId = $assignedStationId ?? ($validated['station_id'] ?? null);
        if (! $stationId && ! empty($validated['station'])) {
            $station = Station::query()
                ->where('name', $validated['station'])
                ->orWhere('unique_identifier', $validated['station'])
                ->first();
            $stationId = $station?->id;
        }
        if (! $stationId) {
            return back()->withErrors(['station' => 'Select a station before saving the scanned packages.']);
        }

        $savedCount = 0;
        $eatTimestamp = $this->eatNow()->toDateTimeString();
        $seenTrackingNumbers = [];

        DB::transaction(function () use ($validated, $stationId, $eatTimestamp, &$savedCount, &$seenTrackingNumbers): void {
            foreach ($validated['tracking_numbers'] as $rawCode) {
                $trackingNumber = strtoupper(trim($rawCode));
                if ($trackingNumber === '' || isset($seenTrackingNumbers[$trackingNumber])) {
                    continue;
                }
                $seenTrackingNumbers[$trackingNumber] = true;

                ReturnedPackage::query()->updateOrCreate(
                    ['tracking_number' => $trackingNumber],
                    [
                        'station_id' => $stationId,
                        'linehaul_id' => $validated['linehaul_id'],
                        'reason' => 'Scanned return package',
                        'status' => 'Scanned for Return',
                        'return_date' => $eatTimestamp,
                    ]
                );
                $savedCount++;
            }
        });

        $message = "Saved {$savedCount} scanned return package(s).";

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'saved_count' => $savedCount,
                'message' => $message,
            ], 201);
        }

        return back()->with('success', $message);
    }

    public function sendReturnPackageReport(Request $request): JsonResponse
    {
        $stationId = $this->stationScopeId($request);
        $validated = $request->validate([
            'package_ids' => ['required', 'array', 'min:1', 'max:500'],
            'package_ids.*' => ['required', 'integer', 'distinct'],
            'contact' => ['required', 'string', 'max:255'],
        ]);

        $contact = trim($validated['contact']);
        $email = filter_var($contact, FILTER_VALIDATE_EMAIL);
        $phone = preg_replace('/[\s().-]+/', '', $contact);
        if (! $email && is_string($phone) && preg_match('/^0([17]\d{8})$/D', $phone, $matches) === 1) {
            $phone = '+254'.$matches[1];
        }

        $requestedIds = array_map('intval', $validated['package_ids']);
        $uniqueRequestedIds = array_values(array_unique($requestedIds));

        return DB::transaction(function () use ($stationId, $uniqueRequestedIds, $email, $phone, $contact): JsonResponse {
            $packages = ReturnedPackage::query()
                ->with('station')
                ->whereIn('id', $uniqueRequestedIds)
                ->when($stationId !== null, fn ($query) => $query->where('station_id', $stationId))
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $orderedPackages = $packages->keyBy('id')->only($uniqueRequestedIds)->values();
            $lines = $orderedPackages->map(function (ReturnedPackage $pkg): string {
                $stationLabel = $pkg->station?->name ?? ($pkg->station_id ? "Station #{$pkg->station_id}" : 'Unassigned Station');

                return "{$pkg->tracking_number} (Station: {$stationLabel})";
            });
            $packageCount = $lines->count();
            $messageBody = "Return package report\nTotal packages: {$packageCount}\nTracking numbers:\n- ".$lines->implode("\n- ");
            $recipient = $email ? strtolower((string) $email) : ((is_string($phone) && $phone !== '') ? $phone : $contact);

            if ($email) {
                try {
                    Mail::raw($messageBody, function ($mail) use ($recipient, $packageCount): void {
                        $mail->to($recipient)
                            ->subject("Return package report ({$packageCount} packages)");
                    });
                } catch (\Throwable $exception) {
                    Log::error('Return package report email delivery failed.', [
                        'recipient' => $recipient,
                        'exception' => $exception::class,
                        'error' => $exception->getMessage(),
                        'package_count' => $packageCount,
                    ]);

                    return response()->json(['message' => 'The email could not be sent. Check the SMTP mail configuration and try again.'], 502);
                }

                $channel = 'email';
                $deliveryStatus = 'emailed';
            } else {
                $delivery = $this->sendReturnPackageSms($recipient, $messageBody);
                $notificationStationId = $packages->pluck('station_id')->filter()->first();
                if ($notificationStationId !== null) {
                    SmsNotification::query()->create([
                        'station_id' => $notificationStationId,
                        'recipient_phone' => $recipient,
                        'message_content' => $messageBody,
                        'status' => $delivery['status'],
                    ]);
                }

                if (! $delivery['sent']) {
                    return response()->json(['message' => 'The SMS could not be sent. Check the SMS gateway settings and try again.'], 502);
                }

                $channel = 'phone';
                $deliveryStatus = $delivery['simulated'] ? 'logged to the local SMS log' : 'sent';
            }

            $sentAt = $this->eatNow();
            $verifiedPackageIds = $orderedPackages->pluck('id')->map(fn ($id): int => (int) $id)->all();
            if (! empty($verifiedPackageIds)) {
                ReturnedPackage::query()->whereIn('id', $verifiedPackageIds)->update([
                    'report_recipient' => $recipient,
                    'report_channel' => $channel,
                    'report_sent_at' => $sentAt,
                    'updated_at' => $sentAt,
                ]);
            }

            return response()->json([
                'success' => true,
                'channel' => $channel,
                'recipient' => $recipient,
                'package_ids' => $verifiedPackageIds,
                'sent_at' => $sentAt->toIso8601String(),
                'sent_at_label' => $sentAt->format('Y-m-d H:i'),
                'package_count' => $packageCount,
                'message' => "The {$packageCount}-package list was {$deliveryStatus} to {$recipient}.",
            ]);
        });
    }

    /**
     * @return array{sent: bool, simulated: bool, status: string}
     */
    private function sendReturnPackageSms(string $phone, string $message): array
    {
        if ((bool) config('services.sms_gateway.simulate', true)) {
            Log::channel('single')->info('LOCAL SMS SIMULATION', [
                'purpose' => 'return package report',
                'to' => $phone,
                'body' => $message,
            ]);

            return ['sent' => true, 'simulated' => true, 'status' => 'logged'];
        }

        if (config('services.sms_gateway.driver', 'log') !== 'africastalking') {
            Log::channel('single')->info('RETURN PACKAGE SMS LOG', ['to' => $phone, 'body' => $message]);

            return ['sent' => true, 'simulated' => true, 'status' => 'logged'];
        }

        try {
            $payload = [
                'username' => config('services.sms_gateway.username'),
                'to' => $phone,
                'message' => $message,
            ];
            $senderId = config('services.sms_gateway.sender_id');
            if (is_string($senderId) && $senderId !== '') {
                $payload['from'] = $senderId;
            }

            $response = Http::asForm()
                ->withHeaders([
                    'apiKey' => (string) config('services.sms_gateway.api_key'),
                    'Accept' => 'application/json',
                ])
                ->timeout(15)
                ->post('https://api.africastalking.com/version1/messaging', $payload);

            $recipient = data_get($response->json(), 'SMSMessageData.Recipients.0');
            $status = strtoupper((string) data_get($recipient, 'status', ''));
            $sent = $response->successful() && in_array($status, ['SUCCESS', 'SENT', 'QUEUED'], true);

            return ['sent' => $sent, 'simulated' => false, 'status' => $sent ? 'sent' : 'failed'];
        } catch (\Throwable $exception) {
            Log::error('Return package report SMS delivery failed.', [
                'exception' => $exception::class,
            ]);

            return ['sent' => false, 'simulated' => false, 'status' => 'failed'];
        }
    }

    public function verifyReturnOtp(Request $request, $pickupId): JsonResponse
    {
        if (! $request->has('otp_code') && $request->has('otp')) {
            $request->merge(['otp_code' => trim((string) $request->input('otp'))]);
        }

        $request->validate([
            'otp_code' => 'required|string|max:20',
            'pickup_ids' => 'nullable|array',
            'pickup_ids.*' => 'integer',
            'scan_ids' => 'nullable|array',
            'scan_ids.*' => 'integer',
            'package_ids' => 'nullable|array',
            'package_ids.*' => 'integer',
            'tracking_numbers' => 'nullable|array',
            'tracking_numbers.*' => 'string|max:255',
        ]);
        $stationId = $this->stationScopeId($request);
        $id = (int) $pickupId;

        return DB::transaction(function () use ($id, $stationId, $request): JsonResponse {
            $pickup = ReturnPickup::query()
                ->with('returnedPackage.station')
                ->lockForUpdate()
                ->findOrFail($id);

            $anchorPackage = $pickup->returnedPackage;
            $anchorStationId = $anchorPackage?->station_id !== null ? (int) $anchorPackage->station_id : null;

            abort_if($stationId !== null && $anchorStationId !== $stationId, 403);

            if ($pickup->otp_verified) {
                return response()->json(['message' => 'This pickup OTP has already been verified.'], 409);
            }

            if ((int) ($pickup->otp_attempts ?? 0) >= self::MAX_OTP_ATTEMPTS) {
                return response()->json([
                    'otp_expired' => true,
                    'message' => 'Maximum OTP verification attempts reached. Click Resend OTP to generate a fresh code.',
                ], 429);
            }

            $now = $this->eatNow();
            if ($pickup->otp_expires_at !== null && $now->greaterThan($pickup->otp_expires_at)) {
                return response()->json([
                    'otp_expired' => true,
                    'message' => 'This handover OTP has expired. Click Resend OTP to generate a new code.',
                ], 422);
            }

            $normalizedRecipient = strtolower(trim((string) $pickup->agent_phone));

            $requestedPickupIds = array_values(array_unique(array_filter(
                array_map('intval', (array) $request->input('pickup_ids', [])),
                fn (int $v): bool => $v > 0
            )));

            $requestedPackageIds = array_values(array_unique(array_filter(
                array_map('intval', (array) $request->input('package_ids', $request->input('scan_ids', []))),
                fn (int $v): bool => $v > 0
            )));

            $batchPickups = ReturnPickup::query()
                ->with('returnedPackage.station')
                ->where('otp_verified', false)
                ->whereRaw('LOWER(TRIM(agent_phone)) = ?', [$normalizedRecipient])
                ->when($stationId !== null, function ($q) use ($stationId): void {
                    $q->whereHas('returnedPackage', fn ($pkgQuery) => $pkgQuery->where('station_id', $stationId));
                })
                ->where(function ($query) use ($pickup): void {
                    $query->whereKey($pickup->id);

                    if (! empty($pickup->otp_code)) {
                        $query->orWhere(function ($sub) use ($pickup): void {
                            $sub->where('otp_code', $pickup->otp_code)
                                ->where('otp_expires_at', $pickup->otp_expires_at);
                        });
                    }
                })
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($batchPickups->isEmpty()) {
                $batchPickups = collect([$pickup]);
            }

            $batchPackageIds = $batchPickups->pluck('returned_package_id')->filter()->unique()->map(fn ($v): int => (int) $v)->all();

            if (! empty($requestedPackageIds) && count($batchPackageIds) > 1) {
                $missingPackageIds = array_values(array_diff($batchPackageIds, $requestedPackageIds));
                if (! empty($missingPackageIds)) {
                    $missingTrackings = ReturnedPackage::query()
                        ->whereIn('id', $missingPackageIds)
                        ->pluck('tracking_number')
                        ->values()
                        ->all();

                    return response()->json([
                        'incomplete_otp_batch' => true,
                        'required_package_ids' => $batchPackageIds,
                        'missing_package_ids' => $missingPackageIds,
                        'missing_tracking_numbers' => $missingTrackings,
                        'message' => 'Please select all order numbers awaiting this OTP before confirming handover.',
                    ], 422);
                }
            }

            if (! empty($requestedPickupIds)) {
                $allowedPickupIds = $batchPickups->pluck('id')->map(fn ($v): int => (int) $v)->all();
                $invalidRequestedPickups = array_values(array_diff($requestedPickupIds, $allowedPickupIds));
                if (! empty($invalidRequestedPickups)) {
                    return response()->json([
                        'message' => 'One or more requested pickups do not match this OTP batch.',
                    ], 422);
                }
            }

            $submittedCode = trim((string) $request->input('otp_code'));
            $matchesHash = ! empty($pickup->otp_hash) && Hash::check($submittedCode, (string) $pickup->otp_hash);
            $matchesLegacyCode = ! empty($pickup->otp_code) && hash_equals((string) $pickup->otp_code, $submittedCode);

            if ($matchesHash || $matchesLegacyCode) {
                $recipientEmail = filter_var($normalizedRecipient, FILTER_VALIDATE_EMAIL)
                    ? $normalizedRecipient
                    : null;

                $verifiedPickupIds = $batchPickups->pluck('id')->all();
                $verifiedPackageIds = $batchPackageIds;
                $actor = $this->resolveActorColumns($request->user());

                ReturnPickup::query()->whereIn('id', $verifiedPickupIds)->update([
                    'otp_verified' => true,
                    'otp_verified_at' => $now,
                    'verified_by' => $actor['user_id'],
                    'verified_by_station_id' => $actor['station_id'],
                    'otp_hash' => null,
                    'updated_at' => $now,
                ]);

                if (! empty($verifiedPackageIds)) {
                    ReturnedPackage::query()
                        ->whereIn('id', $verifiedPackageIds)
                        ->when($stationId !== null, fn ($q) => $q->where('station_id', $stationId))
                        ->update(['status' => 'Returned to Jumia Network']);
                }

                $stationNames = $batchPickups
                    ->map(fn (ReturnPickup $p): string => $p->returnedPackage?->station?->name
                        ?? ($p->returnedPackage?->station_id ? "Station #{$p->returnedPackage->station_id}" : 'Unassigned Station'))
                    ->unique()
                    ->values();
                $stationName = $stationNames->count() > 1
                    ? $stationNames->implode(', ')
                    : ($stationNames->first() ?? 'Unassigned Station');

                $verifiedItems = $batchPickups
                    ->map(function (ReturnPickup $p) use ($stationName): ?array {
                        $pkg = $p->returnedPackage;
                        $code = strtoupper(trim((string) ($pkg?->tracking_number ?? '')));
                        if ($code === '') {
                            return null;
                        }
                        $pkgStation = $pkg?->station?->name ?? $stationName;

                        return [
                            'tracking_number' => $code,
                            'station_name' => $pkgStation,
                            'line' => "{$code} (Picked from: {$pkgStation})",
                        ];
                    })
                    ->filter()
                    ->unique('tracking_number')
                    ->values();

                $emailedTrackingNumbers = $verifiedItems->pluck('tracking_number')->all();
                $reportEmailed = false;

                if ($recipientEmail && $verifiedItems->isNotEmpty()) {
                    $packageRows = $verifiedItems
                        ->map(fn (array $item): array => [
                            'tracking_number' => $item['tracking_number'],
                            'station_name' => $item['station_name'],
                        ])
                        ->values()
                        ->all();

                    try {
                        Mail::to($recipientEmail)->send(new VerifiedReturnPickupMail(
                            stationSummary: $stationName,
                            agentName: (string) $pickup->agent_name,
                            agentIdDetails: (string) $pickup->agent_id_details,
                            verifiedAt: $now->toDateTimeString(),
                            packages: $packageRows
                        ));
                        $reportEmailed = true;
                    } catch (\Throwable $exception) {
                        Log::error('Failed to email selected scan items after OTP verification.', [
                            'pickup_id' => $pickup->id,
                            'recipient' => $recipientEmail,
                            'station_id' => $anchorStationId,
                            'exception' => $exception::class,
                            'error' => $exception->getMessage(),
                        ]);
                    }
                }

                if ($reportEmailed && $recipientEmail && ! empty($verifiedPackageIds)) {
                    ReturnedPackage::query()
                        ->whereIn('id', $verifiedPackageIds)
                        ->when($stationId !== null, fn ($q) => $q->where('station_id', $stationId))
                        ->whereNull('report_sent_at')
                        ->update([
                            'report_recipient' => $recipientEmail,
                            'report_channel' => 'email',
                            'report_sent_at' => $now,
                            'updated_at' => $now,
                        ]);
                }

                $message = "OTP verified successfully for {$stationName}. Package return acknowledged and locked.";
                if ($reportEmailed && $recipientEmail) {
                    $message .= " Verified scan items from {$stationName} were sent to {$recipientEmail}.";
                }

                return response()->json([
                    'message' => $message,
                    'pickup_id' => $pickup->id,
                    'pickup_ids' => $verifiedPickupIds,
                    'package_ids' => $verifiedPackageIds,
                    'station_id' => $anchorStationId,
                    'station_name' => $stationName,
                    'otp_verified' => true,
                    'report_emailed' => $reportEmailed,
                    'report_recipient' => $recipientEmail,
                    'channel' => 'email',
                    'recipient' => $recipientEmail,
                    'sent_at' => $now->toIso8601String(),
                    'sent_at_label' => $now->format('Y-m-d H:i'),
                    'emailed_items' => $emailedTrackingNumbers,
                ]);
            }

            ReturnPickup::query()
                ->whereIn('id', $batchPickups->pluck('id')->all())
                ->increment('otp_attempts');

            $remainingAttempts = max(0, self::MAX_OTP_ATTEMPTS - ((int) ($pickup->otp_attempts ?? 0) + 1));

            return response()->json([
                'message' => $remainingAttempts > 0
                    ? "Invalid OTP code provided. {$remainingAttempts} attempt(s) remaining."
                    : 'Invalid OTP code provided. Maximum attempts reached; please resend OTP.',
            ], 400);
        });
    }

    private function stationScopeId(Request $request): ?int
    {
        $account = $request->user();
        if (! $account || $this->isPrivilegedAccount($account)) {
            return null;
        }

        if ($account instanceof Station) {
            return (int) $account->id;
        }

        if ($account instanceof User && $account->current_station_id) {
            return (int) $account->current_station_id;
        }

        return null;
    }

    public function processCustomerSmsReminders(Request $request, $stationId)
    {
        $targetStationId = (int) $stationId;
        $this->authorizeStationAccess($request, $targetStationId);

        $station = Station::with('masterLists')->findOrFail($targetStationId);
        $eatNow = $this->eatNow();

        $sentCount = 0;
        foreach ($station->masterLists as $item) {
            if (! empty($item->customer_phone) && ! empty($item->expiration_date)) {
                $expiration = Carbon::parse($item->expiration_date, 'Africa/Nairobi');
                $daysRemaining = $eatNow->diffInDays($expiration, false);

                if ($daysRemaining <= 2 && $daysRemaining >= 0) {
                    $message = "Dear {$item->customer_name}, your package {$item->tracking_number} is expiring soon at our station. Please collect it before {$expiration->format('Y-m-d')}.";

                    SmsNotification::create([
                        'station_id' => $station->id,
                        'recipient_phone' => $item->customer_phone,
                        'message_content' => $message,
                        'status' => 'sent',
                    ]);
                    $sentCount++;
                }
            }
        }

        return back()->with('success', "Successfully dispatched {$sentCount} automated SMS reminders to customers.");
    }

    public function indexStations()
    {
        $user = request()->user();
        if ($user instanceof User && ! $this->isPrivilegedAccount($user) && $user->current_station_id) {
            return response()->json(Station::withCount(['masterLists', 'scanLogs'])->whereKey($user->current_station_id)->get());
        }
        if ($user instanceof Station && ! $this->isPrivilegedAccount($user)) {
            return response()->json(Station::withCount(['masterLists', 'scanLogs'])->whereKey($user->id)->get());
        }

        return response()->json(Station::withCount(['masterLists', 'scanLogs'])->get());
    }

    public function getStationDetails($stationId)
    {
        $targetStationId = (int) $stationId;
        $this->authorizeStationAccess(request(), $targetStationId);

        $station = Station::with(['masterLists' => function ($query) {
            $query->where('is_active', true);
        }])->findOrFail($targetStationId);

        $masterList = $station->masterLists->map(function ($item) {
            return [
                'tracking_number' => $item->tracking_number,
                'hub' => $item->hub ?? 'KE-3PL-Flexcom',
                'aging' => $item->aging ?? 0,
                'arrival_date' => $item->arrival_date ?? $item->created_at,
                'note' => $item->note ?? '',
            ];
        });

        return response()->json([
            'station' => $station,
            'master_list' => $masterList,
        ]);
    }

    public function updateStationSettings(Request $request)
    {
        abort_if(! $this->isPrivilegedAccount($request->user()), 403, 'Only administrators can update station security settings.');

        $request->validate([
            'station_ids' => 'required',
            'disable_manual' => 'required|boolean',
        ]);

        $stationIds = $request->input('station_ids');
        $disableManual = $request->input('disable_manual');

        if ($stationIds === 'all' || (is_array($stationIds) && in_array('all', $stationIds))) {
            Station::query()->update(['disable_manual' => $disableManual]);
            $count = Station::count();
        } else {
            $ids = is_array($stationIds) ? $stationIds : [$stationIds];
            Station::whereIn('id', $ids)->update(['disable_manual' => $disableManual]);
            $count = count($ids);
        }

        return response()->json([
            'status' => 'success',
            'message' => "Security settings successfully updated for {$count} station(s).",
        ]);
    }

    protected function resolveMasterListUploadedFile(Request $request): ?UploadedFile
    {
        foreach (['file', 'csv_file', 'master_list', 'upload', 'document'] as $key) {
            $candidate = $request->file($key);
            if ($candidate instanceof UploadedFile) {
                return $candidate;
            }
            if (is_array($candidate)) {
                foreach ($candidate as $item) {
                    if ($item instanceof UploadedFile) {
                        return $item;
                    }
                }
            }
        }

        $allFiles = $request->allFiles();
        $iterator = new \RecursiveIteratorIterator(new \RecursiveArrayIterator($allFiles));
        foreach ($iterator as $file) {
            if ($file instanceof UploadedFile) {
                return $file;
            }
        }

        return null;
    }

    protected function resolveMasterListStationId(Request $request, $stationId = null): ?int
    {
        $raw = $stationId
            ?? $request->input('station_id')
            ?? $request->input('station')
            ?? $request->query('station_id');

        if ($raw === null || $raw === '') {
            return null;
        }

        if (is_numeric($raw)) {
            $id = (int) $raw;
            if (Station::query()->whereKey($id)->exists()) {
                return $id;
            }
        }

        $trimmed = trim((string) $raw);
        if ($trimmed !== '') {
            $station = Station::query()
                ->where('unique_identifier', $trimmed)
                ->orWhere('name', $trimmed)
                ->first();

            if ($station) {
                return (int) $station->id;
            }
        }

        return null;
    }

    public function uploadMasterList(Request $request, $stationId = null)
    {
        return $this->processMasterListUpload(
            $request,
            $stationId,
            $request->expectsJson() || $request->wantsJson() || $request->ajax()
        );
    }

    public function getMasterListItems(Request $request, $stationId)
    {
        $resolvedId = $this->resolveMasterListStationId($request, $stationId) ?? (int) $stationId;
        $this->authorizeStationAccess($request, $resolvedId);

        $masterList = MasterList::where('station_id', $resolvedId)
            ->where('is_active', true)
            ->latest()
            ->get();

        return response()->json([
            'status' => 'success',
            'master_list' => $masterList,
        ]);
    }

    public function clearMasterList(Request $request, $stationId)
    {
        $resolvedId = $this->resolveMasterListStationId($request, $stationId) ?? (int) $stationId;
        $this->authorizeStationAccess($request, $resolvedId);

        MasterList::where('station_id', $resolvedId)
            ->where('is_active', true)
            ->update(['is_active' => false]);

        ScanLog::where('station_id', $resolvedId)
            ->where('is_archived', false)
            ->update(['is_archived' => true]);

        return response()->json([
            'status' => 'success',
            'message' => 'Master list table and active scans reset to blank. Records archived safely.',
        ]);
    }

    public function indexHistoricalMasterLists(Request $request)
    {
        $stations = Station::all();
        $stationId = $request->input('station_id');

        $query = MasterList::with('station')->latest();

        if ($stationId) {
            $query->where('station_id', $stationId);
        }

        $historicalMasterLists = $query->paginate(50);

        return view('admin.historical_master_lists', compact('historicalMasterLists', 'stations', 'stationId'));
    }

    public function indexScanLogs(Request $request)
    {
        $stations = Station::all();
        $stationId = $request->input('station_id');
        $date = $request->input('date');

        $query = ScanLog::with('station')->latest();

        if ($stationId) {
            $query->where('station_id', $stationId);
        }
        if ($date) {
            $query->whereDate('scanned_at', $date);
        }

        $scanLogs = $query->paginate(50);

        return view('admin.scan_logs', compact('scanLogs', 'stations', 'stationId', 'date'));
    }

    public function saveAndArchiveBatch(Request $request, $stationId)
    {
        $targetStationId = (int) $stationId;
        $this->authorizeStationAccess($request, $targetStationId);

        $station = Station::findOrFail($targetStationId);

        DB::transaction(function () use ($station): void {
            $activeLogs = ScanLog::where('station_id', $station->id)
                ->where('is_archived', false)
                ->get();

            if ($activeLogs->isNotEmpty()) {
                PublishedAuditLog::create([
                    'station_id' => $station->id,
                    'audit_date' => $this->eatToday(),
                    'snapshot_data' => $activeLogs->toArray(),
                    'published_by' => Auth::id() ?? $station->id,
                ]);

                ScanLog::where('station_id', $station->id)
                    ->where('is_archived', false)
                    ->update(['is_archived' => true]);
            }

            MasterList::where('station_id', $station->id)
                ->where('is_active', true)
                ->update(['is_active' => false]);
        });

        return response()->json([
            'status' => 'success',
            'message' => 'Batch successfully saved, locked for future reference, and cleared from the client PWA.',
        ]);
    }

    public function saveAndArchiveBatchForm(Request $request)
    {
        $request->validate([
            'station_id' => 'required|exists:stations,id',
        ]);

        $stationId = (int) $request->station_id;
        $this->authorizeStationAccess($request, $stationId);

        $station = Station::findOrFail($stationId);

        DB::transaction(function () use ($station): void {
            $activeLogs = ScanLog::where('station_id', $station->id)
                ->where('is_archived', false)
                ->get();

            if ($activeLogs->isNotEmpty()) {
                PublishedAuditLog::create([
                    'station_id' => $station->id,
                    'audit_date' => $this->eatToday(),
                    'snapshot_data' => $activeLogs->toArray(),
                    'published_by' => Auth::id() ?? $station->id,
                ]);

                ScanLog::where('station_id', $station->id)
                    ->where('is_archived', false)
                    ->update(['is_archived' => true]);
            }

            MasterList::where('station_id', $station->id)
                ->where('is_active', true)
                ->update(['is_active' => false]);
        });

        return back()->with('success', 'Batch successfully saved, locked for future reference, and cleared from the client PWA.');
    }

    public function storeStation(Request $request)
    {
        $validated = $request->validate([
            'unique_identifier' => 'required|unique:stations',
            'name' => 'required',
            'email' => 'required|email|unique:stations',
            'password' => 'required|min:6',
            'role' => 'required',
        ]);

        $validated['password'] = bcrypt($validated['password']);
        $station = Station::create($validated);

        return response()->json(['message' => 'Station created successfully', 'station' => $station]);
    }

    public function updateStation(Request $request, $id)
    {
        $station = Station::findOrFail($id);

        $validated = $request->validate([
            'unique_identifier' => 'required|unique:stations,unique_identifier,'.$id,
            'name' => 'required',
            'email' => 'required|email|unique:stations,email,'.$id,
            'role' => 'required',
        ]);

        if ($request->filled('password')) {
            $validated['password'] = bcrypt($request->password);
        }

        $station->update($validated);

        return response()->json(['message' => 'Station updated successfully', 'station' => $station]);
    }

    public function indexStationsView()
    {
        $stations = Station::withCount(['masterLists', 'scanLogs'])->get();

        return view('admin.stations', compact('stations'));
    }

    public function storeStationForm(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'unique_identifier' => 'required|string|unique:stations,unique_identifier',
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:stations,email',
            'password' => 'required|min:6',
            'role' => 'required|string',
        ]);
        $validated = $validator->validateWithBag('createStation');

        $validated['password'] = bcrypt($validated['password']);
        try {
            Station::create($validated);
        } catch (QueryException $exception) {
            Log::error('Station account creation failed at the database layer.', [
                'sql_state' => $exception->errorInfo[0] ?? null,
                'driver_code' => $exception->errorInfo[1] ?? null,
            ]);

            return back()
                ->withInput($request->except('password'))
                ->with('create_station_error', 'The station could not be saved because of a database error. Please try again or contact support.');
        }

        return back()->with('success', 'Station created successfully.');
    }

    public function updateStationForm(Request $request, $id)
    {
        $station = Station::findOrFail($id);

        $validated = $request->validate([
            'unique_identifier' => 'required|string|unique:stations,unique_identifier,'.$id,
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:stations,email,'.$id,
            'role' => 'required|string',
        ]);

        if ($request->filled('password')) {
            $validated['password'] = bcrypt($request->password);
        }

        $station->update($validated);

        return back()->with('success', 'Station updated successfully.');
    }

    public function destroyStationForm($id)
    {
        $station = Station::findOrFail($id);
        $station->delete();

        return back()->with('success', 'Station deleted successfully.');
    }

    public function destroyStation($id)
    {
        $station = Station::findOrFail($id);
        $station->delete();

        return response()->json(['message' => 'Station deleted successfully']);
    }

    public function manageAccounts()
    {
        return response()->json(Station::with('masterLists')->get());
    }

    public function storeAccount(Request $request)
    {
        $validated = $request->validate([
            'unique_identifier' => 'required|unique:stations',
            'name' => 'required',
            'email' => 'required|email|unique:stations',
            'password' => 'required|min:6',
            'role' => 'required',
        ]);

        $validated['password'] = bcrypt($validated['password']);
        $station = Station::create($validated);

        return response()->json(['message' => 'Account created successfully', 'station' => $station]);
    }

    public function uploadMasterListForm(Request $request)
    {
        return $this->processMasterListUpload(
            $request,
            $request->input('station_id'),
            $request->expectsJson() || $request->wantsJson() || $request->ajax()
        );
    }

    protected function processMasterListUpload(Request $request, $stationId, $isApi)
    {
        $resolvedStationId = $this->resolveMasterListStationId($request, $stationId);
        if (! $resolvedStationId) {
            $scoped = $this->stationScopeId($request);
            $station = $scoped !== null ? Station::query()->find($scoped) : Station::query()->first();
            $resolvedStationId = $station?->id;
        } else {
            $station = Station::query()->find($resolvedStationId);
        }

        if (! $station) {
            $msg = 'Select a valid station before uploading a master list.';

            return $isApi
                ? response()->json(['message' => $msg, 'errors' => ['station_id' => [$msg]]], 422)
                : back()->withErrors(['station_id' => $msg]);
        }

        $this->authorizeStationAccess($request, (int) $station->id, 'You are not authorized to upload a master list for this station.');

        $uploadedFile = $this->resolveMasterListUploadedFile($request);
        $path = $uploadedFile?->getRealPath();

        if (! $uploadedFile || ! $path || ! is_file($path)) {
            $fileErrorCode = $uploadedFile?->getError();
            $allFileKeys = array_keys($request->allFiles());
            $contentLength = (int) $request->server('CONTENT_LENGTH', 0);

            Log::warning('Master list upload missing file on server', [
                'station_id' => $station->id,
                'all_file_keys' => $allFileKeys,
                'php_upload_error_code' => $fileErrorCode,
                'content_length' => $contentLength,
                'upload_max_filesize' => ini_get('upload_max_filesize'),
                'post_max_size' => ini_get('post_max_size'),
                'upload_tmp_dir' => ini_get('upload_tmp_dir') ?: sys_get_temp_dir(),
            ]);

            if ($fileErrorCode === UPLOAD_ERR_NO_TMP_DIR) {
                $msg = 'Server PHP upload error (code 6): missing or unwritable temporary upload directory (upload_tmp_dir). Configure a writable upload_tmp_dir in cPanel PHP Options.';
            } elseif ($contentLength > 0 && empty($allFileKeys)) {
                $msg = 'The server received the request body but no file reached PHP (check post_max_size, upload_max_filesize, or server/proxy multipart limits).';
            } else {
                $msg = 'Please choose a master list file to upload.';
            }

            return $isApi
                ? response()->json([
                    'message' => $msg,
                    'errors' => ['file' => [$msg]],
                    'debug' => [
                        'file_keys' => $allFileKeys,
                        'upload_error' => $fileErrorCode,
                        'content_length' => $contentLength,
                    ],
                ], 422)
                : back()->withErrors(['file' => $msg]);
        }

        $scanResult = $this->scanFileWithClamAv($path);
        if (! $scanResult['clean']) {
            return $isApi
                ? response()->json(['message' => $scanResult['message'], 'errors' => ['file' => [$scanResult['message']]]], 422)
                : back()->withErrors(['file' => $scanResult['message']]);
        }

        $handle = fopen($path, 'r');
        if (! $handle) {
            $msg = 'Unable to open uploaded file for reading.';

            return $isApi
                ? response()->json(['message' => $msg], 500)
                : back()->withErrors(['file' => $msg]);
        }

        $count = 0;

        try {
            DB::transaction(function () use ($handle, $station, &$count): void {
                MasterList::where('station_id', $station->id)
                    ->where('is_active', true)
                    ->update(['is_active' => false]);

                ScanLog::where('station_id', $station->id)
                    ->where('is_archived', false)
                    ->update(['is_archived' => true]);

                $eatNow = $this->eatNow();
                $rowIndex = 0;

                while (($row = fgetcsv($handle)) !== false) {
                    $rowIndex++;
                    if (! is_array($row) || count($row) === 0) {
                        continue;
                    }

                    $firstCell = isset($row[0]) ? preg_replace('/^\xEF\xBB\xBF/', '', (string) $row[0]) : '';
                    $trackingNumber = strtoupper(trim((string) $firstCell));
                    if ($trackingNumber === '') {
                        continue;
                    }

                    if ($rowIndex === 1 && in_array(strtolower($trackingNumber), ['tracking_number', 'tracking number', 'tracking', 'code', 'order_number', 'order number', 'awb'], true)) {
                        continue;
                    }

                    $hub = isset($row[1]) && trim((string) $row[1]) !== ''
                        ? trim((string) $row[1])
                        : 'KE-3PL-Flexcom';
                    $agingDays = isset($row[2]) && is_numeric(trim((string) $row[2]))
                        ? max(0, (int) trim((string) $row[2]))
                        : 0;
                    $arrivalDate = $eatNow->copy()->subDays($agingDays);

                    MasterList::updateOrCreate(
                        ['station_id' => $station->id, 'tracking_number' => $trackingNumber],
                        [
                            'hub' => $hub,
                            'aging' => $agingDays,
                            'arrival_date' => $arrivalDate,
                            'expiration_date' => $arrivalDate->copy()->addDays(10),
                            'is_active' => true,
                        ]
                    );
                    $count++;
                }
            });
        } finally {
            fclose($handle);
        }

        if ($isApi) {
            return response()->json([
                'status' => 'success',
                'station_id' => $station->id,
                'imported_count' => $count,
                'message' => "Successfully imported {$count} records.",
            ]);
        }

        return back()->with('success', "Successfully imported {$count} records into the station master list.");
    }

    public function publishAuditLogForm(Request $request)
    {
        $request->validate([
            'audit_date' => 'required|date',
        ]);

        $scopedStationId = $this->stationScopeId($request);
        $station = $scopedStationId !== null ? Station::find($scopedStationId) : Station::first();
        if (! $station) {
            return back()->with('error', 'Please create a station account first before publishing audit logs.');
        }

        $date = $request->input('audit_date');

        $logs = ScanLog::where('station_id', $station->id)
            ->whereDate('scanned_at', $date)
            ->get();

        PublishedAuditLog::create([
            'station_id' => $station->id,
            'audit_date' => $date,
            'snapshot_data' => $logs->toArray(),
            'published_by' => Auth::id() ?? $station->id,
        ]);

        return back()->with('success', 'Audit log locked & published successfully for '.$date);
    }

    public function publishAuditLog(Request $request, $stationId)
    {
        $targetStationId = (int) $stationId;
        $this->authorizeStationAccess($request, $targetStationId);

        $date = $request->input('audit_date', $this->eatToday()->toDateString());
        $logs = ScanLog::where('station_id', $targetStationId)
            ->whereDate('scanned_at', $date)
            ->get();

        $published = PublishedAuditLog::create([
            'station_id' => $targetStationId,
            'audit_date' => $date,
            'snapshot_data' => $logs->toArray(),
            'published_by' => Auth::id() ?? $targetStationId,
        ]);

        return response()->json(['message' => 'Audit log locked & published successfully.', 'published' => $published]);
    }
}