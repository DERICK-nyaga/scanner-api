<?php

namespace App\Http\Controllers;

use App\Mail\LoginOtpMail;
use App\Mail\ReturnPickupOtpMail;
use App\Mail\StationDiscrepancyReportMail;
use App\Mail\VerifiedReturnPickupMail;
use App\Models\DeliveryNote;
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
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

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
     * Validate whether a scanned or master-list code matches either:
     * - An order number (e.g. 387798515)
     * - A full tracking number (e.g. JE-SAO-387798515-0336)
     */
    protected function isValidOrderOrTn(string $code): bool
    {
        $normalized = strtoupper(trim($code));
        if ($normalized === '') {
            return false;
        }

        return preg_match('/^\d{6,15}$/D', $normalized) === 1
            || preg_match('/^[A-Z0-9]{2,8}-[A-Z0-9]{2,8}-\d{6,15}-[A-Z0-9]{2,8}$/D', $normalized) === 1;
    }

    /**
     * Build reconciled discrepancy lists and filter invalid scans/typos for a station.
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
        $recordInvalid = static function (string $raw) use (&$filteredInvalid): void {
            $upper = strtoupper(trim($raw));
            if ($upper !== '' && ! in_array($upper, $filteredInvalid, true)) {
                $filteredInvalid[] = $upper;
            }
        };

        foreach ($rawFilteredOverride as $badCode) {
            $recordInvalid((string) $badCode);
        }

        $masterCodes = MasterList::query()
            ->where('station_id', $station->id)
            ->where('is_active', true)
            ->pluck('tracking_number')
            ->map(static fn ($code): string => strtoupper(trim((string) $code)))
            ->filter(fn (string $code): bool => $code !== '' && $this->isValidOrderOrTn($code))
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

        $validScannedSet = [];
        foreach ($activeScans as $scanCode) {
            if ($this->isValidOrderOrTn($scanCode)) {
                $validScannedSet[$scanCode] = true;
            } else {
                $recordInvalid($scanCode);
            }
        }

        if ($hasUnexpectedOverride) {
            $unexpected = [];
            foreach ($rawUnexpectedOverride as $item) {
                $upper = strtoupper(trim((string) $item));
                if ($upper === '') {
                    continue;
                }
                if ($this->isValidOrderOrTn($upper) && ! in_array($upper, $unexpected, true)) {
                    $unexpected[] = $upper;
                } elseif (! $this->isValidOrderOrTn($upper)) {
                    $recordInvalid($upper);
                }
            }
        } else {
            $masterLookup = array_flip($masterCodes->all());
            $unexpected = array_values(array_filter(
                array_keys($validScannedSet),
                static fn (string $code): bool => ! isset($masterLookup[$code])
            ));
        }

        if ($hasMissingOverride) {
            $missing = [];
            foreach ($rawMissingOverride as $item) {
                $upper = strtoupper(trim((string) $item));
                if ($upper === '') {
                    continue;
                }
                if ($this->isValidOrderOrTn($upper) && ! in_array($upper, $missing, true)) {
                    $missing[] = $upper;
                } elseif (! $this->isValidOrderOrTn($upper)) {
                    $recordInvalid($upper);
                }
            }
        } else {
            $missing = $masterCodes
                ->reject(static fn (string $code): bool => isset($validScannedSet[$code]))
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
                'detail' => 'Valid scan not present on active master list',
            ];
        }
        foreach ($filteredInvalid as $code) {
            $discrepancyRows[] = [
                'code' => $code,
                'type' => 'Filtered Typo / Invalid',
                'detail' => 'Excluded because format does not match Order # or Full TN',
            ];
        }

        return [
            'missing' => $missing,
            'unexpected' => $unexpected,
            'filtered_invalid' => $filteredInvalid,
            'valid_scanned_count' => count($validScannedSet),
            'discrepancy_rows' => $discrepancyRows,
        ];
    }

    /**
     * Preview discrepancy reconciliation for a station before dispatching the report.
     */
    public function previewDiscrepancyReport(Request $request, $stationId): JsonResponse
    {
        $scopedStationId = $this->stationScopeId($request);
        $targetStationId = (int) $stationId;

        abort_if($scopedStationId !== null && $targetStationId !== $scopedStationId, 403, 'You are not authorized to preview discrepancy reports for this station.');

        $station = Station::query()->findOrFail($targetStationId);
        $payload = $this->buildStationDiscrepancyPayload($station);
        $stationLabel = $station->unique_identifier ?: ($station->name ?: "Station #{$station->id}");
        $defaultRecipient = trim((string) config('services.discrepancy_report.recipient', $station->email ?? ''));

        return response()->json([
            'success' => true,
            'station_id' => $station->id,
            'station_identifier' => $stationLabel,
            'recipient' => $defaultRecipient,
            'missing_items' => $payload['missing'],
            'unexpected_items' => $payload['unexpected'],
            'filtered_invalid_scans' => $payload['filtered_invalid'],
            'discrepancies' => $payload['discrepancy_rows'],
            'total_scanned' => $payload['valid_scanned_count'],
        ]);
    }

    /**
     * Compile and dispatch a station discrepancy report for a selected station,
     * filtering out scans or typed typos that do not match a valid order number
     * or full tracking number.
     */
    public function sendDiscrepancyReport(Request $request, $stationId): JsonResponse
    {
        $account = $request->user();
        $scopedStationId = $this->stationScopeId($request);
        $targetStationId = (int) $stationId;

        abort_if($scopedStationId !== null && $targetStationId !== $scopedStationId, 403, 'You are not authorized to send discrepancy reports for this station.');

        $station = Station::query()->findOrFail($targetStationId);

        $validated = $request->validate([
            'missing_items' => ['nullable', 'array'],
            'missing_items.*' => ['nullable', 'string', 'max:255'],
            'unexpected_items' => ['nullable', 'array'],
            'unexpected_items.*' => ['nullable', 'string', 'max:255'],
            'filtered_invalid_scans' => ['nullable', 'array'],
            'filtered_invalid_scans.*' => ['nullable', 'string', 'max:255'],
            'discrepancies' => ['nullable', 'array'],
            'recipient' => ['nullable', 'string', 'max:255'],
            'recipient_email' => ['nullable', 'email', 'max:255'],
        ]);

        $reconciled = $this->buildStationDiscrepancyPayload(
            station: $station,
            rawMissingOverride: (array) ($validated['missing_items'] ?? []),
            hasMissingOverride: array_key_exists('missing_items', $validated) && ! empty($validated['missing_items']),
            rawUnexpectedOverride: (array) ($validated['unexpected_items'] ?? []),
            hasUnexpectedOverride: array_key_exists('unexpected_items', $validated) && ! empty($validated['unexpected_items']),
            rawFilteredOverride: (array) ($validated['filtered_invalid_scans'] ?? [])
        );

        $missing = $reconciled['missing'];
        $unexpected = $reconciled['unexpected'];
        $filteredInvalid = $reconciled['filtered_invalid'];
        $validScannedCount = $reconciled['valid_scanned_count'];
        $discrepancies = ! empty($validated['discrepancies'])
            ? (array) $validated['discrepancies']
            : $reconciled['discrepancy_rows'];

        $sentAt = $this->eatNow();
        $stationLabel = $station->unique_identifier ?: ($station->name ?: "Station #{$station->id}");
        $reportedBy = $account?->email ?? $account?->name ?? 'Admin';
        $subject = "Discrepancy Report — {$stationLabel} (".count($missing).' missing, '.count($unexpected).' unexpected)';

        $reportBody = "DISCREPANCY REPORT: {$stationLabel}\n"
            ."Generated at: {$sentAt->toDateTimeString()} EAT\n"
            ."Initiated by: {$reportedBy}\n"
            .'Valid Scanned Count: '.$validScannedCount."\n"
            .'Filtered Typos/Invalid Scans Excluded: '.count($filteredInvalid)."\n\n"
            .'MISSING ITEMS ('.count($missing)."):\n"
            .(count($missing) > 0 ? '- '.implode("\n- ", $missing) : 'None')."\n\n"
            .'UNEXPECTED VALID ITEMS ('.count($unexpected)."):\n"
            .(count($unexpected) > 0 ? '- '.implode("\n- ", $unexpected) : 'None')."\n\n"
            .'FILTERED TYPOS / INVALID SCANS ('.count($filteredInvalid)."):\n"
            .(count($filteredInvalid) > 0 ? implode(', ', $filteredInvalid) : 'None');

        $rawRecipient = trim((string) (
            $validated['recipient_email']
            ?? $validated['recipient']
            ?? config('services.discrepancy_report.recipient', $station->email ?? '')
        ));
        $deliveryChannel = 'log';
        $recipientAddress = $rawRecipient !== '' ? $rawRecipient : 'system-log';

        if ($rawRecipient !== '' && filter_var($rawRecipient, FILTER_VALIDATE_EMAIL)) {
            $emailAddress = strtolower($rawRecipient);
            if ($this->hasDeliverableEmailDomain($emailAddress)) {
                try {
                    if (class_exists(StationDiscrepancyReportMail::class)) {
                        Mail::to($emailAddress)->send(new StationDiscrepancyReportMail(
                            station: $station,
                            discrepancies: $discrepancies,
                            missingItems: $missing,
                            unexpectedItems: $unexpected,
                            filteredInvalidScans: $filteredInvalid,
                            generatedAt: $sentAt->toDateTimeString().' EAT',
                            customSubject: $subject
                        ));
                    } else {
                        Mail::raw($reportBody, static function ($mail) use ($emailAddress, $subject): void {
                            $mail->to($emailAddress)->subject($subject);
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

        Log::info('Station discrepancy report compiled and dispatched.', [
            'station_id' => $station->id,
            'station_identifier' => $stationLabel,
            'delivery_channel' => $deliveryChannel,
            'recipient' => $recipientAddress,
            'missing_count' => count($missing),
            'unexpected_count' => count($unexpected),
            'filtered_invalid_count' => count($filteredInvalid),
            'missing_items' => $missing,
            'unexpected_items' => $unexpected,
            'filtered_invalid_scans' => $filteredInvalid,
        ]);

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
            'discrepancies' => $discrepancies,
            'total_scanned' => $validScannedCount,
            'message' => sprintf(
                'Discrepancy report compiled for %s (%d missing, %d unexpected, %d typos/invalid scans filtered).',
                $stationLabel,
                count($missing),
                count($unexpected),
                count($filteredInvalid)
            ),
        ]);
    }

    public function deliverLoginOtpEmail(string $recipientEmail, string $recipientName, string $otpCode): void
    {
        $normalizedEmail = strtolower(trim($recipientEmail));
        if (! filter_var($normalizedEmail, FILTER_VALIDATE_EMAIL) || ! $this->hasDeliverableEmailDomain($normalizedEmail)) {
            throw new \InvalidArgumentException('Enter a valid deliverable email address.');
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
        $enabled = (bool) config('services.clamav.enabled', true);
        if (! $enabled) {
            return ['clean' => true, 'message' => 'ClamAV scanning disabled.'];
        }

        if (! is_file($filePath) || ! is_readable($filePath)) {
            return ['clean' => false, 'message' => 'Uploaded file could not be read for antivirus scanning.'];
        }

        $binary = (string) config('services.clamav.binary', 'clamscan');
        $failOpen = (bool) config('services.clamav.fail_open', false);

        if (! function_exists('exec')) {
            Log::warning('ClamAV scan skipped: PHP exec() is disabled in this environment.');

            return $failOpen
                ? ['clean' => true, 'message' => 'Scanner unavailable (fail-open).']
                : ['clean' => false, 'message' => 'Antivirus scanner execution is unavailable on the server.'];
        }

        $command = escapeshellcmd($binary).' --no-summary '.escapeshellarg($filePath).' 2>&1';
        $output = [];
        $exitCode = 1;

        @exec($command, $output, $exitCode);
        $outputText = trim(implode("\n", $output));

        if ($exitCode === 0) {
            return ['clean' => true, 'message' => 'File clean.'];
        }

        if ($exitCode === 1) {
            Log::warning('Malicious file blocked by ClamAV', [
                'file_path' => $filePath,
                'output' => $outputText,
            ]);

            return ['clean' => false, 'message' => 'Malicious content detected in uploaded file. Upload blocked.'];
        }

        Log::error('ClamAV scan returned an error exit code', [
            'exit_code' => $exitCode,
            'output' => $outputText,
            'file_path' => $filePath,
        ]);

        if ($failOpen) {
            return ['clean' => true, 'message' => 'ClamAV error bypassed (fail-open).'];
        }

        return ['clean' => false, 'message' => 'Unable to verify file safety with ClamAV scanner.'];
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
        $stationId = $request->input('station_id');

        $scans = ScanLog::where('station_id', $stationId)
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

    public function indexDeliveryNotes(Request $request)
    {
        $stationId = $this->stationScopeId($request);
        $stations = $stationId === null ? Station::query()->get() : Station::query()->whereKey($stationId)->get();
        $deliveryNotesQuery = DeliveryNote::with('station')->latest();
        if ($stationId !== null) {
            $deliveryNotesQuery->where('station_id', $stationId);
        }
        $deliveryNotes = $deliveryNotesQuery->get();

        return view('admin.delivery_notes', compact('deliveryNotes', 'stations') + ['assignedStationId' => $stationId]);
    }

    public function storeDeliveryNote(Request $request)
    {
        $stationId = $this->stationScopeId($request);
        if ($stationId !== null) {
            $request->merge(['station_id' => $stationId]);
        }
        $request->validate([
            'station_id' => 'required|exists:stations,id',
            'delivery_note' => [
                'required',
                'file',
                'mimes:pdf,jpg,jpeg,png',
                'mimetypes:application/pdf,image/jpeg,image/png',
                'max:5120',
            ],
        ]);

        $file = $request->file('delivery_note');
        $scanResult = $this->scanFileWithClamAv($file->getRealPath());
        if (! $scanResult['clean']) {
            return back()->withErrors(['delivery_note' => $scanResult['message']]);
        }

        $originalName = $file->getClientOriginalName();
        $ext = strtolower($file->getClientOriginalExtension());
        $safeBaseName = (string) Str::uuid();

        if ($ext === 'pdf') {
            $rawContent = file_get_contents($file->getRealPath());
            if ($rawContent === false || ! str_starts_with(ltrim($rawContent), '%PDF-')) {
                return back()->withErrors(['delivery_note' => 'Invalid PDF file structure.']);
            }

            $storedPath = "delivery_notes/{$safeBaseName}.pdf";
            Storage::disk('public')->put($storedPath, $rawContent);
        } else {
            $rawContent = file_get_contents($file->getRealPath());
            $resource = $rawContent !== false ? @imagecreatefromstring($rawContent) : false;

            if ($resource === false) {
                return back()->withErrors(['delivery_note' => 'Corrupted or invalid image file.']);
            }

            if ($ext === 'png') {
                $storedPath = "delivery_notes/{$safeBaseName}.png";
                ob_start();
                imagepng($resource, null, 6);
                $cleanBytes = ob_get_clean();
            } else {
                $storedPath = "delivery_notes/{$safeBaseName}.jpg";
                ob_start();
                imagejpeg($resource, null, 85);
                $cleanBytes = ob_get_clean();
            }

            imagedestroy($resource);

            if ($cleanBytes === false || $cleanBytes === '') {
                return back()->withErrors(['delivery_note' => 'Unable to process image safely.']);
            }

            Storage::disk('public')->put($storedPath, $cleanBytes);
        }

        DeliveryNote::create([
            'station_id' => $request->station_id,
            'original_filename' => $originalName,
            'file_path' => $storedPath,
        ]);

        return back()->with('success', 'Delivery note/waybill uploaded successfully.');
    }

    public function saveManifestNote(Request $request, $stationId)
    {
        $request->validate([
            'code' => 'required|string',
            'note' => 'nullable|string',
        ]);

        $trackingNumber = strtoupper(trim($request->code));

        $masterItem = MasterList::where('station_id', $stationId)
            ->where('tracking_number', $trackingNumber)
            ->first();

        if ($masterItem) {
            $masterItem->update(['note' => $request->note]);
        }

        $scanLog = ScanLog::updateOrCreate(
            [
                'station_id' => $stationId,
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
     * or an E.164/Kenyan phone number.
     *
     * @return array{channel: string, recipient: string}
     */
    private function normalizeOtpContact(string $rawContact): array
    {
        $trimmed = trim($rawContact);
        $email = filter_var($trimmed, FILTER_VALIDATE_EMAIL);

        if ($email) {
            $normalizedEmail = strtolower($email);
            if (! $this->hasDeliverableEmailDomain($normalizedEmail)) {
                abort(response()->json([
                    'message' => 'Enter a valid email address with a reachable mail domain.',
                    'errors' => [
                        'agent_phone' => ['Enter a valid email address with a reachable mail domain.'],
                    ],
                ], 422));
            }

            return [
                'channel' => 'email',
                'recipient' => $normalizedEmail,
            ];
        }

        $phone = preg_replace('/[\s().-]+/', '', $trimmed);
        if (is_string($phone) && preg_match('/^0([17]\d{8})$/D', $phone, $matches) === 1) {
            $phone = '+254'.$matches[1];
        }

        if (! is_string($phone) || preg_match('/^\+?[1-9]\d{6,14}$/D', $phone) !== 1) {
            abort(response()->json([
                'message' => 'Enter a valid agent phone number or email address.',
                'errors' => [
                    'agent_phone' => ['Enter a valid agent phone number or email address.'],
                ],
            ], 422));
        }

        return [
            'channel' => 'phone',
            'recipient' => $phone,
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
                    'message' => 'The OTP email could not be sent. Check SMTP mail configuration and try again.',
                ], 502));
            }
        }

        $delivery = $this->sendReturnPackageSms($recipient, $message);
        if (! $delivery['sent']) {
            abort(response()->json([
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

            abort_if($stationId !== null && (int) $returnedPackage->station_id !== $stationId, 403);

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
        $stationId = $this->stationScopeId($request);

        $validated = $request->validate([
            'package_ids' => ['required', 'array', 'min:1', 'max:500'],
            'package_ids.*' => ['required', 'integer', 'distinct'],
            'agent_name' => ['required', 'string', 'max:255'],
            'agent_phone' => ['required', 'string', 'max:255'],
            'agent_id_details' => ['required', 'string', 'max:255'],
            'allow_cross_station' => ['nullable', 'boolean'],
        ]);

        $packageIds = array_values(array_unique(array_map('intval', $validated['package_ids'])));
        $contact = $this->normalizeOtpContact($validated['agent_phone']);

        $outcome = DB::transaction(function () use ($account, $isAdmin, $packageIds, $stationId, $validated, $contact): array {
            $packages = ReturnedPackage::query()
                ->with('station')
                ->whereIn('id', $packageIds)
                ->when(! $isAdmin && $stationId !== null, fn ($q) => $q->where('station_id', $stationId))
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            abort_if($packages->count() !== count($packageIds), 403, 'One or more selected packages are unavailable for this account.');

            $distinctStationIds = $packages->pluck('station_id')->filter()->unique()->values();
            if ($distinctStationIds->count() > 1) {
                if (! $isAdmin) {
                    abort(403, 'Only administrator accounts may perform mass assignments across different stations.');
                }

                $distinctLinehauls = $packages->map(fn (ReturnedPackage $pkg): string => strtoupper(trim((string) ($pkg->linehaul_id ?? ''))))
                    ->unique()
                    ->values();

                if ($distinctLinehauls->contains('') || $distinctLinehauls->count() > 1) {
                    $stationSummaries = $packages->groupBy(fn (ReturnedPackage $pkg): string => $pkg->station?->name ?? ($pkg->station_id ? "Station #{$pkg->station_id}" : 'Unassigned'))
                        ->map(function ($group, string $stName): string {
                            $lhs = $group->map(fn (ReturnedPackage $p): string => trim((string) ($p->linehaul_id ?? '')) ?: 'No Linehaul')
                                ->unique()
                                ->implode(', ');

                            return "{$stName} ({$lhs})";
                        })
                        ->values()
                        ->implode('; ');

                    abort(response()->json([
                        'linehaul_mismatch' => true,
                        'message' => "Cannot send a shared OTP across stations that do not share the same linehaul: {$stationSummaries}. Select packages from the same linehaul or assign each station separately.",
                    ], 422));
                }
            }

            $existingPickups = ReturnPickup::query()
                ->whereIn('returned_package_id', $packageIds)
                ->lockForUpdate()
                ->get()
                ->keyBy('returned_package_id');

            if ($existingPickups->contains(fn (ReturnPickup $p): bool => (bool) $p->otp_verified)) {
                abort(409, 'One or more selected packages already have a verified handover OTP.');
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
        $duplicateCount = 0;
        $conflictCount = 0;
        $seenTrackingNumbers = [];

        DB::transaction(function () use ($validated, $stationId, $eatTimestamp, &$savedCount, &$duplicateCount, &$conflictCount, &$seenTrackingNumbers): void {
            foreach ($validated['tracking_numbers'] as $rawCode) {
                $trackingNumber = strtoupper(trim($rawCode));
                if ($trackingNumber === '' || isset($seenTrackingNumbers[$trackingNumber])) {
                    $duplicateCount++;

                    continue;
                }
                $seenTrackingNumbers[$trackingNumber] = true;

                $existingPackage = ReturnedPackage::query()
                    ->where('tracking_number', $trackingNumber)
                    ->first();

                if ($existingPackage) {
                    if ((int) $existingPackage->station_id !== (int) $stationId) {
                        $conflictCount++;
                    } else {
                        $duplicateCount++;
                    }

                    continue;
                }

                ReturnedPackage::query()->create([
                    'station_id' => $stationId,
                    'tracking_number' => $trackingNumber,
                    'linehaul_id' => $validated['linehaul_id'],
                    'reason' => 'Scanned return package',
                    'status' => 'Scanned for Return',
                    'return_date' => $eatTimestamp,
                ]);
                $savedCount++;
            }
        });

        $message = "Saved {$savedCount} scanned return package(s).";
        if ($duplicateCount > 0) {
            $message .= " Skipped {$duplicateCount} duplicate package(s).";
        }
        if ($conflictCount > 0) {
            $message .= " Skipped {$conflictCount} package(s) already assigned to another station.";
        }

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'saved_count' => $savedCount,
                'duplicate_count' => $duplicateCount,
                'conflict_count' => $conflictCount,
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
        if ($email && ! $this->hasDeliverableEmailDomain((string) $email)) {
            return response()->json(['message' => 'Enter a valid manager email address with a reachable mail domain.'], 422);
        }

        $phone = preg_replace('/[\s().-]+/', '', $contact);
        if (! $email && is_string($phone) && preg_match('/^0([17]\d{8})$/D', $phone, $matches) === 1) {
            $phone = '+254'.$matches[1];
        }
        if (! $email && (! is_string($phone) || preg_match('/^\+?[1-9]\d{6,14}$/D', $phone) !== 1)) {
            return response()->json(['message' => 'Enter a valid manager phone number or email address.'], 422);
        }

        $requestedIds = array_map('intval', $validated['package_ids']);
        $uniqueRequestedIds = array_values(array_unique($requestedIds));
        if (count($uniqueRequestedIds) !== count($requestedIds)) {
            return response()->json(['message' => 'A package was selected more than once. Refresh the list and try again.'], 422);
        }

        return DB::transaction(function () use ($stationId, $uniqueRequestedIds, $email, $phone): JsonResponse {
            $packages = ReturnedPackage::query()
                ->with('station')
                ->whereIn('id', $uniqueRequestedIds)
                ->when($stationId !== null, fn ($query) => $query->where('station_id', $stationId))
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($packages->count() !== count($uniqueRequestedIds)) {
                return response()->json(['message' => 'One or more selected packages are unavailable for this station. Refresh the list and try again.'], 403);
            }

            if ($packages->contains(fn (ReturnedPackage $package): bool => $package->report_sent_at !== null)) {
                return response()->json(['message' => 'One or more selected package lists have already been sent. Refresh the list and select unsent packages only.'], 409);
            }

            $orderedPackages = $packages->keyBy('id')->only($uniqueRequestedIds)->values();
            $lines = $orderedPackages->map(function (ReturnedPackage $pkg): string {
                $stationLabel = $pkg->station?->name ?? ($pkg->station_id ? "Station #{$pkg->station_id}" : 'Unassigned Station');

                return "{$pkg->tracking_number} (Station: {$stationLabel})";
            });
            $packageCount = $lines->count();
            $messageBody = "Return package report\nTotal packages: {$packageCount}\nTracking numbers:\n- ".$lines->implode("\n- ");
            $recipient = $email ? strtolower((string) $email) : (string) $phone;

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
            ReturnedPackage::query()->whereIn('id', $uniqueRequestedIds)->update([
                'report_recipient' => $recipient,
                'report_channel' => $channel,
                'report_sent_at' => $sentAt,
                'updated_at' => $sentAt,
            ]);

            return response()->json([
                'success' => true,
                'channel' => $channel,
                'recipient' => $recipient,
                'package_ids' => $uniqueRequestedIds,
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
            'otp_code' => 'required|digits:6',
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

            if ($pickup->otp_expires_at && $this->eatNow()->greaterThan($pickup->otp_expires_at)) {
                return response()->json([
                    'otp_expired' => true,
                    'pickup_id' => $pickup->id,
                    'message' => 'This handover OTP has expired. Click Resend OTP to issue a new code.',
                ], 422);
            }

            if ((int) $pickup->otp_attempts >= self::MAX_OTP_ATTEMPTS) {
                return response()->json([
                    'otp_expired' => true,
                    'pickup_id' => $pickup->id,
                    'message' => 'Maximum OTP verification attempts reached. Click Resend OTP to issue a replacement OTP.',
                ], 429);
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
                ->where(function ($query) use ($pickup, $anchorStationId, $requestedPickupIds, $requestedPackageIds): void {
                    $query->whereKey($pickup->id);

                    if (! empty($pickup->otp_code)) {
                        $query->orWhere(function ($sub) use ($pickup): void {
                            $sub->where('otp_code', $pickup->otp_code)
                                ->where('otp_expires_at', $pickup->otp_expires_at);
                        });
                    }

                    $query->orWhere(function ($sameStationSub) use ($anchorStationId, $requestedPickupIds, $requestedPackageIds): void {
                        $sameStationSub->whereHas('returnedPackage', function ($pkgQuery) use ($anchorStationId): void {
                            if ($anchorStationId !== null) {
                                $pkgQuery->where('station_id', $anchorStationId);
                            } else {
                                $pkgQuery->whereNull('station_id');
                            }
                        });

                        $sameStationSub->where(function ($inner) use ($requestedPickupIds, $requestedPackageIds): void {
                            if (! empty($requestedPickupIds)) {
                                $inner->orWhereIn('id', $requestedPickupIds);
                            }
                            if (! empty($requestedPackageIds)) {
                                $inner->orWhereIn('returned_package_id', $requestedPackageIds);
                            }
                        });
                    });
                })
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if (! empty($requestedPackageIds)) {
                $allBatchPackageIds = $batchPickups->pluck('returned_package_id')
                    ->map(fn ($v): int => (int) $v)
                    ->filter()
                    ->unique()
                    ->values()
                    ->all();

                $missingPackageIds = array_values(array_diff($allBatchPackageIds, $requestedPackageIds));

                if (! empty($missingPackageIds)) {
                    $missingTrackingNumbers = $batchPickups
                        ->filter(fn (ReturnPickup $p): bool => in_array((int) $p->returned_package_id, $missingPackageIds, true))
                        ->map(fn (ReturnPickup $p): string => (string) ($p->returnedPackage?->tracking_number ?? "#{$p->returned_package_id}"))
                        ->unique()
                        ->values()
                        ->all();

                    return response()->json([
                        'incomplete_otp_batch' => true,
                        'message' => 'Reminder: You have not selected all order numbers currently awaiting this OTP ('
                            .implode(', ', $missingTrackingNumbers)
                            .'). Select all '
                            .count($allBatchPackageIds)
                            .' order numbers in this OTP batch so incomplete packages are not verified or sent.',
                        'missing_package_ids' => $missingPackageIds,
                        'missing_tracking_numbers' => $missingTrackingNumbers,
                        'required_package_ids' => $allBatchPackageIds,
                    ], 422);
                }
            }

            $submittedCode = (string) $request->input('otp_code');
            $matchesHash = ! empty($pickup->otp_hash) && Hash::check($submittedCode, (string) $pickup->otp_hash);
            $matchesLegacyCode = ! empty($pickup->otp_code) && hash_equals((string) $pickup->otp_code, $submittedCode);

            if ($matchesHash || $matchesLegacyCode) {
                $now = $this->eatNow();

                $recipientEmail = filter_var($normalizedRecipient, FILTER_VALIDATE_EMAIL)
                    ? $normalizedRecipient
                    : null;

                $verifiedPickupIds = $batchPickups->pluck('id')->all();
                $verifiedPackageIds = $batchPickups->pluck('returned_package_id')->filter()->unique()->values()->all();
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
                } elseif (! $recipientEmail) {
                    Log::info('Skipped verified return pickup email because contact is not an email address.', [
                        'pickup_id' => $pickup->id,
                        'contact' => $normalizedRecipient,
                    ]);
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

            $pickup->increment('otp_attempts');

            return response()->json(['message' => 'Invalid OTP code provided.'], 400);
        });
    }

    private function stationScopeId(Request $request): ?int
    {
        $account = $request->user();
        if ($this->isPrivilegedAccount($account)) {
            return null;
        }

        if ($account instanceof Station) {
            return (int) $account->id;
        }

        if ($account instanceof User && $account->current_station_id) {
            return (int) $account->current_station_id;
        }

        abort(403);
    }

    public function processCustomerSmsReminders(Request $request, $stationId)
    {
        $station = Station::with('masterLists')->findOrFail($stationId);
        $eatNow = $this->eatNow();

        $sentCount = 0;
        foreach ($station->masterLists as $item) {
            if (! empty($item->customer_phone)) {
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
        if ($user instanceof User && ! $this->isPrivilegedAccount($user)) {
            return response()->json(Station::withCount(['masterLists', 'scanLogs'])->whereKey($user->current_station_id)->get());
        }
        if ($user instanceof Station && ! $this->isPrivilegedAccount($user)) {
            return response()->json(Station::withCount(['masterLists', 'scanLogs'])->whereKey($user->id)->get());
        }

        return response()->json(Station::withCount(['masterLists', 'scanLogs'])->get());
    }

    public function getStationDetails($stationId)
    {
        $user = request()->user();
        if ($user instanceof User && ! $this->isPrivilegedAccount($user) && (int) $stationId !== (int) $user->current_station_id) {
            return response()->json(['message' => 'This account is assigned to one station only.'], 403);
        }
        if ($user instanceof Station && ! $this->isPrivilegedAccount($user) && (int) $stationId !== (int) $user->id) {
            return response()->json(['message' => 'This account is assigned to one station only.'], 403);
        }
        $station = Station::with(['masterLists' => function ($query) {
            $query->where('is_active', true);
        }])->findOrFail($stationId);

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

    public function uploadMasterList(Request $request, $stationId)
    {
        $request->validate([
            'file' => [
                'required',
                'file',
                'mimes:csv,txt',
                'mimetypes:text/plain,text/csv,application/csv',
                'max:10240',
            ],
        ]);

        return $this->processMasterListUpload($request, $stationId, false);
    }

    public function getMasterListItems(Request $request, $stationId)
    {
        $masterList = MasterList::where('station_id', $stationId)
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
        MasterList::where('station_id', $stationId)
            ->where('is_active', true)
            ->update(['is_active' => false]);

        ScanLog::where('station_id', $stationId)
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
        $station = Station::findOrFail($stationId);

        $activeLogs = ScanLog::where('station_id', $stationId)
            ->where('is_archived', false)
            ->get();

        if ($activeLogs->isNotEmpty()) {
            PublishedAuditLog::create([
                'station_id' => $station->id,
                'audit_date' => $this->eatToday(),
                'snapshot_data' => $activeLogs->toArray(),
                'published_by' => Auth::id() ?? $station->id,
            ]);

            ScanLog::where('station_id', $stationId)
                ->where('is_archived', false)
                ->update(['is_archived' => true]);
        }

        MasterList::where('station_id', $stationId)
            ->where('is_active', true)
            ->update(['is_active' => false]);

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

        $stationId = $request->station_id;
        $station = Station::findOrFail($stationId);

        $activeLogs = ScanLog::where('station_id', $stationId)
            ->where('is_archived', false)
            ->get();

        if ($activeLogs->isNotEmpty()) {
            PublishedAuditLog::create([
                'station_id' => $station->id,
                'audit_date' => $this->eatToday(),
                'snapshot_data' => $activeLogs->toArray(),
                'published_by' => Auth::id() ?? $station->id,
            ]);

            ScanLog::where('station_id', $stationId)
                ->where('is_archived', false)
                ->update(['is_archived' => true]);
        }

        MasterList::where('station_id', $stationId)
            ->where('is_active', true)
            ->update(['is_active' => false]);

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
            'role' => 'required|in:superadmin,admin,user',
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
            'role' => 'required|in:superadmin,admin,user',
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
        $request->validate([
            'station_id' => 'required|exists:stations,id',
            'file' => [
                'required',
                'file',
                'mimes:csv,txt',
                'mimetypes:text/plain,text/csv,application/csv',
                'max:10240',
            ],
        ]);

        return $this->processMasterListUpload($request, $request->station_id, false);
    }

    protected function processMasterListUpload(Request $request, $stationId, $isApi)
    {
        $uploadedFile = $request->file('file');
        $path = $uploadedFile->getRealPath();

        $scanResult = $this->scanFileWithClamAv($path);
        if (! $scanResult['clean']) {
            return $isApi
                ? response()->json(['message' => $scanResult['message']], 422)
                : back()->withErrors(['file' => $scanResult['message']]);
        }

        $rawSample = file_get_contents($path, false, null, 0, 4096);
        if ($rawSample === false || str_contains($rawSample, "\0")) {
            return $isApi
                ? response()->json(['message' => 'Invalid or binary file content detected.'], 422)
                : back()->withErrors(['file' => 'Invalid or binary file content detected.']);
        }

        $file = fopen($path, 'r');
        if (! $file) {
            return $isApi
                ? response()->json(['message' => 'Unable to read uploaded file.'], 500)
                : back()->withErrors(['file' => 'Unable to read uploaded file.']);
        }

        try {
            $header = fgetcsv($file);

            MasterList::where('station_id', $stationId)
                ->where('is_active', true)
                ->update(['is_active' => false]);

            ScanLog::where('station_id', $stationId)
                ->where('is_archived', false)
                ->update(['is_archived' => true]);

            $count = 0;
            $eatNow = $this->eatNow();
            while (($row = fgetcsv($file)) !== false) {
                $trackingNumber = trim($row[0] ?? '');
                if (empty($trackingNumber)) {
                    continue;
                }

                $hub = trim($row[1] ?? 'KE-3PL-Flexcom');
                $agingDays = intval($row[2] ?? 0);

                $arrivalDate = $eatNow->copy()->subDays($agingDays);

                MasterList::updateOrCreate(
                    ['station_id' => $stationId, 'tracking_number' => $trackingNumber],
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
        } finally {
            fclose($file);
        }

        if ($isApi) {
            return response()->json(['message' => "Successfully imported {$count} records."]);
        }

        return back()->with('success', "Successfully imported {$count} records into the station master list.");
    }

    public function publishAuditLogForm(Request $request)
    {
        $request->validate([
            'audit_date' => 'required|date',
        ]);

        $station = Station::first();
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
            'published_by' => $station->id,
        ]);

        return back()->with('success', 'Audit log locked & published successfully for '.$date);
    }

    public function publishAuditLog(Request $request, $stationId)
    {
        $date = $request->input('audit_date', $this->eatToday()->toDateString());
        $logs = ScanLog::where('station_id', $stationId)
            ->whereDate('scanned_at', $date)
            ->get();

        $published = PublishedAuditLog::create([
            'station_id' => $stationId,
            'audit_date' => $date,
            'snapshot_data' => $logs->toArray(),
            'published_by' => 1,
        ]);

        return response()->json(['message' => 'Audit log locked & published successfully.', 'published' => $published]);
    }
}
<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\Api\AccessTelemetryController;
use App\Http\Controllers\Api\SmsCampaignApiController;
use App\Http\Controllers\Auth\PasswordlessAuthController;
use App\Http\Controllers\InviteAccessController;
use App\Http\Controllers\LinehaulDispatchController;
use App\Http\Controllers\ScanController;
use App\Http\Controllers\ScanLogController;
use App\Models\Station;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;

// 1. AUTHENTICATION API ENDPOINTS
Route::post('/login/request-access', [PasswordlessAuthController::class, 'authenticateByEmail'])->middleware(['web', 'throttle:8,1']);
Route::post('/logout', [PasswordlessAuthController::class, 'logout'])->middleware(['web', 'workspace']);

// 2. SCANNER & LINEHAUL DISPATCH API
Route::prefix('scans')->middleware(['web', 'workspace'])->group(function () {
    Route::get('/', [ScanController::class, 'index']);
    Route::post('/bulk', [ScanLogController::class, 'storeBulk']);
    Route::get('/export', [ScanController::class, 'export']);
    Route::delete('/{clientId}', [ScanController::class, 'destroy']);
});

// Station Manager & Admin Linehaul Handover / Return Package API
Route::prefix('linehaul')->middleware(['web', 'workspace'])->group(function () {
    Route::post('/dispatches', [LinehaulDispatchController::class, 'storeBatchDispatch']);
    Route::post('/dispatches/{id}/verify-otp', [LinehaulDispatchController::class, 'verifyOtp']);
    Route::get('/partners', [LinehaulDispatchController::class, 'getLinehaulPartners']);
});

// 3. ADMIN & STATION MANAGEMENT JSON API
Route::prefix('admin')->middleware(['web', 'workspace', 'administrator'])->group(function () {
    Route::get('/accounts', [AdminController::class, 'manageAccounts']);
    Route::post('/accounts', [AdminController::class, 'storeAccount']);

    Route::get('/stations', [AdminController::class, 'indexStations']);
    Route::post('/stations', [AdminController::class, 'storeStation']);

    // CRITICAL: Place static/action paths BEFORE wildcard parameter routes ({stationId})
    Route::put('/stations/bulk-update', [AdminController::class, 'bulkUpdateStations']);
    Route::put('/stations/settings', [AdminController::class, 'updateStationSettings']);

    // Parameterized Station Routes
    Route::get('/stations/{stationId}/details', [AdminController::class, 'getStationDetails']);
    Route::get('/stations/{stationId}/master-list/items', [AdminController::class, 'getMasterListItems']);
    Route::delete('/stations/{stationId}/master-list/clear', [AdminController::class, 'clearMasterList']);
    Route::post('/stations/{stationId}/save-batch', [AdminController::class, 'saveAndArchiveBatch']);

    // ADDED: Route for saving administrative notes to the station manifest
    Route::post('/stations/{stationId}/notes', [AdminController::class, 'saveManifestNote']);

    // ADDED: Discrepancy report email dispatch endpoint
    Route::post('/stations/{stationId}/discrepancy-report', function (Request $request, $stationId) {
        $station = Station::findOrFail($stationId);
        $discrepancies = $request->input('discrepancies', []);

        Mail::send('emails.discrepancy-report', ['station' => $station, 'discrepancies' => $discrepancies], function ($message) use ($station) {
            $message->to($station->manager_email ?? 'flexcoment@gmail.com')
                ->subject("Discrepancy Report: {$station->unique_identifier} - ".now()->format('Y-m-d'));
        });

        return response()->json(['success' => true, 'message' => 'Report sent successfully.']);
    });

    // ADDED: Controller-backed discrepancy report route with order/TN validation
    Route::post('/stations/{stationId}/discrepancy-report/send', [AdminController::class, 'sendDiscrepancyReport']);

    Route::put('/stations/{id}', [AdminController::class, 'updateStation']);
    Route::delete('/stations/{id}', [AdminController::class, 'destroyStation']);

    Route::post('/stations/{stationId}/master-list', [AdminController::class, 'uploadMasterList']);
    Route::post('/stations/{stationId}/publish-audit', [AdminController::class, 'publishAuditLog']);

    Route::post('/stations/{stationId}/sms-reminders', [AdminController::class, 'processCustomerSmsReminders']);
    Route::post('/returns/{returnedPackageId}/pickup', [AdminController::class, 'createReturnPickup']);
    Route::post('/returns/pickups/{pickupId}/verify-otp', [AdminController::class, 'verifyReturnOtp']);
    Route::post('/returns/pickups/{pickupId}/resend-otp', [AdminController::class, 'resendReturnOtp']);
});

// 4. UTILITY & USER CONTEXT API
Route::get('/user-context', function (Request $request) {
    $user = $request->user();

    return response()->json([
        'id' => $user?->id,
        'name' => $user?->name,
        'role' => $user?->role ?? null,
        'station_id' => $user instanceof User ? $user->current_station_id : ($user instanceof Station ? $user->id : null),
    ]);
})->middleware(['web', 'workspace']);

Route::prefix('sms')->middleware(['web', 'workspace', 'administrator'])->group(function () {
    // Template CRUD
    Route::get('/templates', [SmsCampaignApiController::class, 'templates']);
    Route::post('/templates', [SmsCampaignApiController::class, 'storeTemplate']);
    Route::match(['put', 'patch'], '/templates/{template}', [SmsCampaignApiController::class, 'updateTemplate']);
    Route::delete('/templates/{template}', [SmsCampaignApiController::class, 'destroyTemplate']);

    // Campaign & Masterlist actions
    Route::post('/campaigns/{campaign}/masterlist', [SmsCampaignApiController::class, 'uploadMasterlist']);
    Route::post('/campaigns/{campaign}/send', [SmsCampaignApiController::class, 'sendBatches']);
    Route::get('/campaigns/{campaign}/audit', [SmsCampaignApiController::class, 'audit']);
    Route::get('/campaigns/{campaign}/contacts', [SmsCampaignApiController::class, 'contacts']);
    Route::delete('/campaigns/{campaign}/contacts/{contact}', [SmsCampaignApiController::class, 'destroyContact']);
    Route::post('/campaigns/{campaign}/reset', [SmsCampaignApiController::class, 'resetMasterlist']);
});

Route::post('/sms/campaigns/{campaign}/retry-failed', [SmsCampaignApiController::class, 'retryFailed'])->middleware(['web', 'workspace', 'administrator']);
Route::post('/sms/webhooks/dlr', [SmsCampaignApiController::class, 'deliveryReportWebhook']);

// Telemetry & Admin Access routes with web session + activity logging
Route::middleware(['web', 'workspace'])->group(function () {
    Route::post('/returns/send-contact', [AdminController::class, 'sendReturnPackageReport'])
        ->middleware('throttle:15,1')
        ->name('api.operations.returns.send-contact');
    Route::post('/returns/{returnedPackageId}/pickup', [AdminController::class, 'createReturnPickup'])
        ->middleware('throttle:25,1')
        ->name('api.operations.returns.pickup');
    Route::patch('/returns/pickups/{pickupId}', [AdminController::class, 'updateReturnPickup'])
        ->middleware('throttle:25,1')
        ->name('api.operations.returns.update-pickup');
    Route::post('/returns/pickups/{pickupId}/verify-otp', [AdminController::class, 'verifyReturnOtp'])
        ->middleware('throttle:10,1')
        ->name('api.operations.returns.verify-otp');
    Route::post('/returns/pickups/{pickupId}/resend-otp', [AdminController::class, 'resendReturnOtp'])
        ->middleware('throttle:8,1')
        ->name('api.operations.returns.resend-otp');

    Route::post('/telemetry/action', fn () => response()->json(['recorded' => true]))
        ->name('api.telemetry.action');

    Route::post('/station/switch', [AccessTelemetryController::class, 'switchStation'])
        ->name('api.station.switch');

    Route::post('/telemetry/pwa-installed', [AccessTelemetryController::class, 'recordPwaInstall'])
        ->name('api.telemetry.pwa-installed');

    Route::get('/admin/telemetry/summary', [AccessTelemetryController::class, 'dashboardSummary'])->middleware('administrator')
        ->name('api.admin.telemetry.summary');

    Route::prefix('admin/access')->middleware('administrator')->name('api.admin.access.')->group(function () {
        Route::post('/stations/{targetStation}/deactivate', [InviteAccessController::class, 'deactivateStation'])->name('stations.deactivate');
        Route::post('/stations/{targetStation}/reactivate', [InviteAccessController::class, 'reactivateStation'])->name('stations.reactivate');
        Route::post('/security-blacklist/{type}/{key}/revoke', [AccessTelemetryController::class, 'revokeSecurityBlacklist'])
            ->name('security-blacklist.revoke');
    });
});

// Operators see only their assigned station. Admin accounts can still use the full admin station endpoints above.
Route::middleware(['web', 'workspace'])->group(function () {
    Route::get('/admin/stations', [AdminController::class, 'indexStations']);
    Route::get('/admin/stations/{stationId}/details', [AdminController::class, 'getStationDetails']);
    Route::post('/admin/stations/{stationId}/discrepancy-report', function (Request $request, int $stationId) {
        $station = Station::findOrFail($stationId);
        $discrepancies = $request->input('discrepancies', []);

        Mail::send('emails.discrepancy-report', ['station' => $station, 'discrepancies' => $discrepancies], function ($message) use ($station): void {
            $message->to($station->manager_email ?? 'flexcoment@gmail.com')
                ->subject("Discrepancy Report: {$station->unique_identifier} - ".now()->format('Y-m-d'));
        });

        return response()->json(['success' => true, 'message' => 'Report sent successfully.']);
    });
});
@extends('layouts.app')

@section('title', 'PickUp Hub | Station Admin Dashboard')

@section('content')
<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-8">

    <!-- PAGE HEADER -->
    <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4 bg-white p-6 rounded-2xl border border-slate-200 shadow-sm">
        <div>
            <span class="bg-hub-50 text-hub-700 border border-hub-200 text-[10px] font-bold px-2.5 py-1 rounded-md uppercase tracking-wider">Control Panel</span>
            <h1 class="text-2xl font-bold text-slate-900 mt-1 flex items-center gap-2">
                <i class="fa-solid fa-chart-line text-hub-600"></i> Station Admin Dashboard
            </h1>
            <p class="text-xs text-slate-500 mt-0.5">Manage live manifests, reverse logistics, audit snapshots, and operator security controls.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2.5">
            <a href="/app/" target="_blank" class="bg-slate-900 hover:bg-slate-800 text-white text-xs font-medium px-3.5 py-2 rounded-lg shadow-sm transition flex items-center gap-2">
                <i class="fa-solid fa-box-open"></i> Open Station PWA Scanner
            </a>
            <a href="{{ route('admin.historical.master') }}" class="bg-white border border-slate-300 hover:border-slate-400 text-slate-700 text-xs font-medium px-3.5 py-2 rounded-lg shadow-sm transition flex items-center gap-2">
                <i class="fa-solid fa-clock-rotate-left"></i> Historical Master Lists
            </a>
            <a href="{{ route('admin.stations.index') }}" class="bg-hub-600 hover:bg-hub-700 text-white text-xs font-medium px-3.5 py-2 rounded-lg shadow-sm transition flex items-center gap-2">
                <i class="fa-solid fa-building-shield"></i> Manage Stations
            </a>
        </div>
    </div>

    <!-- SESSION FEEDBACK ALERTS -->
    @if(session('success'))
        <div class="bg-emerald-50 border border-emerald-200 text-emerald-800 px-4 py-3 rounded-xl text-xs flex justify-between items-center shadow-sm">
            <div class="flex items-center gap-2">
                <i class="fa-solid fa-circle-check text-emerald-600 text-sm"></i>
                <span>{{ session('success') }}</span>
            </div>
            <button type="button" class="text-emerald-600 hover:text-emerald-800 font-bold" onclick="this.parentElement.remove()">&times;</button>
        </div>
    @endif
    @if(session('error'))
        <div class="bg-red-50 border border-red-200 text-red-800 px-4 py-3 rounded-xl text-xs flex justify-between items-center shadow-sm">
            <div class="flex items-center gap-2">
                <i class="fa-solid fa-circle-exclamation text-red-600 text-sm"></i>
                <span>{{ session('error') }}</span>
            </div>
            <button type="button" class="text-red-600 hover:text-red-800 font-bold" onclick="this.parentElement.remove()">&times;</button>
        </div>
    @endif

    <!-- QUICK ACCESS METRIC / NAVIGATION CARDS -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
        
        <!-- Returns & Jumia Reverse Logistics Portal -->
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 flex flex-col justify-between hover:border-rose-300 transition group">
            <div>
                <div class="w-10 h-10 rounded-xl bg-rose-50 text-rose-600 flex items-center justify-center text-lg mb-4 group-hover:scale-110 transition">
                    <i class="fa-solid fa-rotate-left"></i>
                </div>
                <h3 class="text-sm font-bold text-slate-900">Returns & OTP Portal</h3>
                <p class="text-xs text-slate-500 mt-1 leading-relaxed">Manage packages returning to Jumia network, assign pickup agents, and verify OTP codes.</p>
            </div>
            <a href="{{ route('operations.returns.index') }}" class="mt-6 w-full bg-rose-50 hover:bg-rose-600 text-rose-700 hover:text-white text-xs font-semibold py-2 px-3 rounded-lg text-center transition flex items-center justify-center gap-1.5">
                <span>Open Returns Portal</span>
                <i class="fa-solid fa-arrow-right text-[10px]"></i>
            </a>
        </div>

        <!-- Published & Locked Audit Logs -->
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 flex flex-col justify-between hover:border-emerald-300 transition group">
            <div>
                <div class="w-10 h-10 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center text-lg mb-4 group-hover:scale-110 transition">
                    <i class="fa-solid fa-shield-halved"></i>
                </div>
                <h3 class="text-sm font-bold text-slate-900">Published Audit Logs</h3>
                <p class="text-xs text-slate-500 mt-1 leading-relaxed">View immutable, locked historical daily scan snapshots for auditing and compliance.</p>
            </div>
            <a href="{{ route('admin.audit.logs') }}" class="mt-6 w-full bg-emerald-50 hover:bg-emerald-600 text-emerald-700 hover:text-white text-xs font-semibold py-2 px-3 rounded-lg text-center transition flex items-center justify-center gap-1.5">
                <span>View Audit Logs</span>
                <i class="fa-solid fa-arrow-right text-[10px]"></i>
            </a>
        </div>

        <!-- Delivery Notes / Waybills -->
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 flex flex-col justify-between hover:border-blue-300 transition group">
            <div>
                <div class="w-10 h-10 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center text-lg mb-4 group-hover:scale-110 transition">
                    <i class="fa-solid fa-file-lines"></i>
                </div>
                <h3 class="text-sm font-bold text-slate-900">Delivery Notes / Waybills</h3>
                <p class="text-xs text-slate-500 mt-1 leading-relaxed">Upload and review scanned waybills and proofs of dispatch for station packages.</p>
            </div>
            <a href="{{ route('operations.delivery-notes.index') }}" class="mt-6 w-full bg-blue-50 hover:bg-blue-600 text-blue-700 hover:text-white text-xs font-semibold py-2 px-3 rounded-lg text-center transition flex items-center justify-center gap-1.5">
                <span>View Delivery Notes</span>
                <i class="fa-solid fa-arrow-right text-[10px]"></i>
            </a>
        </div>

        <!-- Customer SMS Notification History -->
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 flex flex-col justify-between hover:border-amber-300 transition group">
            <div>
                <div class="w-10 h-10 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center text-lg mb-4 group-hover:scale-110 transition">
                    <i class="fa-solid fa-comments"></i>
                </div>
                <h3 class="text-sm font-bold text-slate-900">SMS Reminder Logs</h3>
                <p class="text-xs text-slate-500 mt-1 leading-relaxed">Track automated customer reminder messages, expiration alerts, and delivery statuses.</p>
            </div>
            <a href="{{ route('admin.sms.logs') }}" class="mt-6 w-full bg-amber-50 hover:bg-amber-500 text-amber-800 hover:text-white text-xs font-semibold py-2 px-3 rounded-lg text-center transition flex items-center justify-center gap-1.5">
                <span>View SMS History</span>
                <i class="fa-solid fa-arrow-right text-[10px]"></i>
            </a>
        </div>

    </div>

    <!-- STATION DISCREPANCY REPORT DISPATCH CARD -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 sm:p-8">
        <div class="mb-4">
            <h3 class="text-base font-bold text-slate-900 flex items-center gap-2">
                <i class="fa-solid fa-triangle-exclamation text-amber-600"></i> Station Discrepancy Report
            </h3>
            <p class="text-xs text-slate-500 mt-1">Select a specific station to reconcile active scans against its master list and send the discrepancy report. Scans or typed typos that do not match an Order Number or Full TN are filtered out before reporting.</p>
        </div>

        <div id="discrepancyAlert" class="hidden rounded-xl p-3 text-xs mb-4"></div>

        <div class="grid grid-cols-1 md:grid-cols-12 gap-4 items-end">
            <div class="md:col-span-6">
                <label class="block text-xs font-medium text-slate-700 uppercase tracking-wider mb-1.5">Select Station (Required)</label>
                <select id="discrepancyStationSelect" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-xs focus:ring-2 focus:ring-hub-500 bg-white">
                    <option value="" disabled selected>Select station...</option>
                    @foreach($stations as $station)
                        <option value="{{ $station->id }}">{{ $station->unique_identifier }}</option>
                    @endforeach
                </select>
            </div>
            <div class="md:col-span-6">
                <button type="button" id="sendDiscrepancyBtn" class="w-full bg-teal-600 hover:bg-teal-700 text-white font-medium py-2.5 px-4 rounded-lg text-xs shadow-sm transition flex items-center justify-center gap-2">
                    <i class="fa-solid fa-paper-plane"></i>
                    <span>Send Discrepancy Report</span>
                </button>
            </div>
        </div>

        <div id="discrepancySummaryBox" class="hidden mt-4 p-4 bg-slate-50 border border-slate-200 rounded-xl text-xs text-slate-700 space-y-1">
            <div><strong>Missing Items:</strong> <span id="discMissingList" class="font-mono text-rose-700">None</span></div>
            <div><strong>Unexpected Valid Items:</strong> <span id="discUnexpectedList" class="font-mono text-amber-700">None</span></div>
            <div><strong>Filtered Typos / Invalid Scans Excluded:</strong> <span id="discFilteredList" class="font-mono text-slate-500">None</span></div>
        </div>
    </div>

    <!-- STATION MANIFEST NOTES & REMARKS (ADMIN MANAGED) -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 sm:p-8">
        <div class="mb-4">
            <h3 class="text-base font-bold text-slate-900 flex items-center gap-2">
                <i class="fa-solid fa-note-sticky text-teal-600"></i> Station Manifest Notes & Remarks
            </h3>
            <p class="text-xs text-slate-500 mt-1">Attach administrative notes or handling instructions to specific package tracking numbers across any station manifest.</p>
        </div>

        <div id="adminNoteAlert" class="hidden rounded-xl p-3 text-xs mb-4"></div>

        <div class="grid grid-cols-1 md:grid-cols-12 gap-4 items-end">
            <div class="md:col-span-3">
                <label class="block text-xs font-medium text-slate-700 uppercase tracking-wider mb-1.5">Select Station</label>
                <select id="adminNoteStation" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-xs focus:ring-2 focus:ring-hub-500 bg-white">
                    <option value="" disabled selected>Select station...</option>
                    @foreach($stations as $station)
                        <option value="{{ $station->id }}">{{ $station->unique_identifier }}</option>
                    @endforeach
                </select>
            </div>
            <div class="md:col-span-3">
                <label class="block text-xs font-medium text-slate-700 uppercase tracking-wider mb-1.5">Tracking Number</label>
                <input type="text" id="adminNoteCode" placeholder="Enter tracking code..." class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-xs font-mono focus:ring-2 focus:ring-hub-500 bg-white">
            </div>
            <div class="md:col-span-4">
                <label class="block text-xs font-medium text-slate-700 uppercase tracking-wider mb-1.5">Administrative Note</label>
                <input type="text" id="adminNoteText" placeholder="Enter note remark..." class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-xs focus:ring-2 focus:ring-hub-500 bg-white">
            </div>
            <div class="md:col-span-2">
                <button type="button" id="saveAdminNoteBtn" class="w-full bg-teal-600 hover:bg-teal-700 text-white font-medium py-2.5 px-4 rounded-lg text-xs shadow-sm transition flex items-center justify-center gap-1.5">
                    <i class="fa-solid fa-floppy-disk"></i>
                    <span>Save Note</span>
                </button>
            </div>
        </div>
    </div>

    <!-- ADMIN BATCH SAVE & PERMANENT ARCHIVE CARD -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 sm:p-8">
        <div class="mb-4">
            <h3 class="text-base font-bold text-slate-900 flex items-center gap-2">
                <i class="fa-solid fa-box-archive text-amber-600"></i> Admin Batch Save & Permanent Archive
            </h3>
            <p class="text-xs text-slate-500 mt-1">Save current active scans for future reference. Once saved, records become immutable and the active board resets to a blank page for your next import.</p>
        </div>
        <form action="{{ route('admin.batch.save') }}" method="POST" onsubmit="return confirm('Are you sure you want to save and lock this batch? This will clear active records from the PWA, archive the active master list, and lock records permanently.');">
            @csrf
            <div class="grid grid-cols-1 md:grid-cols-12 gap-4 items-end">
                <div class="md:col-span-8">
                    <label class="block text-xs font-medium text-slate-700 uppercase tracking-wider mb-1.5">Select Station Batch to Archive & Reset</label>
                    <select name="station_id" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-xs focus:ring-2 focus:ring-hub-500 focus:border-hub-500 bg-white" required>
                        <option value="" disabled selected>Select station...</option>
                        @foreach($stations as $station)
                            <option value="{{ $station->id }}">{{ $station->unique_identifier }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="md:col-span-4">
                    <button type="submit" class="w-full bg-slate-900 hover:bg-slate-800 text-white font-medium py-2.5 px-4 rounded-lg text-xs shadow-sm transition flex items-center justify-center gap-2">
                        <i class="fa-solid fa-floppy-disk"></i>
                        <span>Save Batch & Reset Page</span>
                    </button>
                </div>
            </div>
        </form>
    </div>

    <!-- MASTER LIST REAL-TIME MANAGEMENT & RESET CARD -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 sm:p-8">
        <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 mb-6">
            <div>
                <h3 class="text-base font-bold text-slate-900 flex items-center gap-2">
                    <i class="fa-solid fa-list-check text-hub-600"></i> Station Master List & Real-Time Reset
                </h3>
                <p class="text-xs text-slate-500 mt-1">Upload, view active expected packages in real-time, or clear/reset the master list once scans are completed.</p>
            </div>
            <div>
                <a href="{{ route('admin.scan.logs') }}" class="inline-flex items-center gap-1.5 text-xs font-medium text-slate-600 hover:text-slate-900 bg-slate-100 hover:bg-slate-200 px-3 py-2 rounded-lg transition">
                    <i class="fa-solid fa-scroll"></i> Retrieve Historical Scan Logs
                </a>
            </div>
        </div>

        <div id="masterListAlert" class="hidden rounded-xl p-3 text-xs mb-4"></div>

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
            <!-- Station Selector & Upload Box -->
            <div class="lg:col-span-4 space-y-4">
                <div>
                    <label class="block text-xs font-medium text-slate-700 uppercase tracking-wider mb-1.5">Select Station to Inspect</label>
                    <select id="masterStationSelect" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-xs focus:ring-2 focus:ring-hub-500 bg-white">
                        <option value="" disabled selected>Select station...</option>
                        @foreach($stations as $station)
                            <option value="{{ $station->id }}">{{ $station->unique_identifier }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="p-4 bg-slate-50 border border-slate-200 rounded-xl space-y-3">
                    <h4 class="text-xs font-bold text-slate-800 flex items-center gap-1.5">
                        <i class="fa-solid fa-file-arrow-up text-hub-600"></i> Upload New Master List (CSV)
                    </h4>
                    <form id="masterUploadForm" action="{{ route('admin.master.upload') }}" method="POST" enctype="multipart/form-data" class="space-y-3">
                        @csrf
                        <input type="hidden" name="station_id" id="formStationId">
                        <div>
                            <input type="file" name="file" class="block w-full text-xs text-slate-500 file:mr-3 file:py-2 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-hub-50 file:text-hub-700 hover:file:bg-hub-100 cursor-pointer border border-slate-300 rounded-lg bg-white" accept=".csv,.txt" required>
                        </div>
                        <button type="submit" class="w-full bg-hub-600 hover:bg-hub-700 text-white font-medium py-2 px-3 rounded-lg text-xs shadow-sm transition">
                            Save & Import Master List
                        </button>
                    </form>

                    <button id="clearMasterBtn" class="w-full bg-rose-50 hover:bg-rose-100 text-rose-700 font-medium py-2 px-3 rounded-lg text-xs border border-rose-200 transition flex items-center justify-center gap-1.5 disabled:opacity-50 disabled:cursor-not-allowed" disabled>
                        <i class="fa-solid fa-trash-can"></i>
                        <span>Clear / Reset Master List (Blank)</span>
                    </button>
                </div>
            </div>

            <!-- Real-Time Master List Preview Table -->
            <div class="lg:col-span-8 flex flex-col">
                <label class="block text-xs font-medium text-slate-700 uppercase tracking-wider mb-1.5">
                    Live Master List Preview (<span id="masterCount" class="font-bold text-hub-600">0</span> items loaded)
                </label>
                <div class="flex-1 border border-slate-200 rounded-xl bg-white overflow-hidden flex flex-col min-h-[250px]">
                    <div class="overflow-x-auto flex-1 max-h-[320px]">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-slate-50 text-slate-600 font-semibold uppercase tracking-wider border-b border-slate-200 sticky top-0">
                                <tr>
                                    <th class="p-3">#</th>
                                    <th class="p-3">Tracking Number</th>
                                    <th class="p-3">Hub</th>
                                    <th class="p-3">Aging</th>
                                    <th class="p-3">Arrival Date</th>
                                </tr>
                            </thead>
                            <tbody id="masterTableBody" class="divide-y divide-slate-100 text-slate-700">
                                <tr>
                                    <td colspan="5" class="p-8 text-center text-slate-400">Select a station above to view its live master list.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- PUBLISH & LOCK AUDIT LOG CARD -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 sm:p-8">
        <h3 class="text-base font-bold text-slate-900 mb-1 flex items-center gap-2">
            <i class="fa-solid fa-lock text-slate-700"></i> Publish & Lock Daily Audit Log
        </h3>
        <p class="text-xs text-slate-500 mb-4">Publishing locks the scan logs for this date, making them permanently read-only and preventing any modifications or deletions.</p>
        
        <form action="{{ route('admin.audit.publish') }}" method="POST">
            @csrf
            <div class="grid grid-cols-1 md:grid-cols-12 gap-4 items-end">
                <div class="md:col-span-9">
                    <label class="block text-xs font-medium text-slate-700 uppercase tracking-wider mb-1.5">Select Audit Date to Lock</label>
                    <input type="date" name="audit_date" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-xs focus:ring-2 focus:ring-hub-500 bg-white" value="{{ date('Y-m-d') }}" required>
                </div>
                <div class="md:col-span-3">
                    <button type="submit" class="w-full bg-slate-900 hover:bg-slate-800 text-white font-medium py-2.5 px-4 rounded-lg text-xs shadow-sm transition">
                        Lock & Publish Audit Log
                    </button>
                </div>
            </div>
        </form>
    </div>

    <!-- STATION SECURITY & ACCESS CONTROL MANAGEMENT CARD -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 sm:p-8">
        <div class="mb-4">
            <h3 class="text-base font-bold text-slate-900 flex items-center gap-2">
                <i class="fa-solid fa-shield-cat text-hub-600"></i> Station Security & Access Controls
            </h3>
            <p class="text-xs text-slate-500 mt-1">Configure restriction policies for scanner PWA operators across one, multiple, or all distribution stations.</p>
        </div>

        <div id="securityAlert" class="hidden rounded-xl p-3 text-xs mb-4"></div>

        <div class="grid grid-cols-1 md:grid-cols-12 gap-6 items-center">
            <div class="md:col-span-5 space-y-2">
                <div class="flex justify-between items-center">
                    <label class="block text-xs font-medium text-slate-700 uppercase tracking-wider">Select Target Station(s)</label>
                    <div class="flex items-center gap-1.5">
                        <input class="w-3.5 h-3.5 text-hub-600 rounded border-slate-300 focus:ring-hub-500 cursor-pointer" type="checkbox" id="selectAllStations">
                        <label for="selectAllStations" class="text-xs text-slate-500 cursor-pointer select-none">Select All</label>
                    </div>
                </div>
                <select id="securityStationSelect" class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs focus:ring-2 focus:ring-hub-500 bg-white" multiple size="5">
                    @foreach($stations as $station)
                        <option value="{{ $station->id }}">{{ $station->unique_identifier }}</option>
                    @endforeach
                </select>
                <p class="text-[11px] text-slate-400">Hold Ctrl (Windows) or Cmd (Mac) to select multiple stations.</p>
            </div>

            <div class="md:col-span-7 space-y-4">
                <div class="p-4 bg-slate-50 border border-slate-200 rounded-xl flex items-center justify-between gap-4">
                    <div>
                        <h4 class="text-xs font-bold text-slate-800">Disable Manual Type-in for Normal Users</h4>
                        <p class="text-[11px] text-slate-500 mt-0.5">Prevents station operators from typing tracking numbers manually. Forces physical barcode/QR scanning across selected hubs.</p>
                    </div>
                    <label class="relative inline-flex items-center cursor-pointer">
                        <input type="checkbox" id="disableManualToggle" class="sr-only peer">
                        <div class="w-9 h-5 bg-slate-300 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:bg-hub-600"></div>
                    </label>
                </div>

                <button id="saveSecurityBtn" class="w-full bg-hub-600 hover:bg-hub-700 text-white font-medium py-2.5 px-4 rounded-lg text-xs shadow-sm transition flex items-center justify-center gap-2">
                    <i class="fa-solid fa-floppy-disk"></i>
                    <span>Save & Broadcast Security Changes</span>
                </button>
            </div>
        </div>
    </div>

</div> 

<script> 
document.addEventListener('DOMContentLoaded', () => { 
    // --- STATION DISCREPANCY REPORT HANDLER ---
    const discrepancyStationSelect = document.getElementById('discrepancyStationSelect');
    const sendDiscrepancyBtn = document.getElementById('sendDiscrepancyBtn');
    const discrepancyAlert = document.getElementById('discrepancyAlert');
    const discrepancySummaryBox = document.getElementById('discrepancySummaryBox');
    const discMissingList = document.getElementById('discMissingList');
    const discUnexpectedList = document.getElementById('discUnexpectedList');
    const discFilteredList = document.getElementById('discFilteredList');

    const ORDER_NUMBER_REGEX = /^\d{6,15}$/;
    const FULL_TN_REGEX = /^[A-Z0-9]{2,8}-[A-Z0-9]{2,8}-\d{6,15}-[A-Z0-9]{2,8}$/;

    function isValidOrderOrTn(code) {
        const normalized = String(code || '').trim().toUpperCase();
        return ORDER_NUMBER_REGEX.test(normalized) || FULL_TN_REGEX.test(normalized);
    }

    function showDiscrepancyAlert(message, type = 'success') {
        discrepancyAlert.className = type === 'success'
            ? 'rounded-xl p-3 text-xs mb-4 bg-emerald-50 border border-emerald-200 text-emerald-800 flex items-center gap-2'
            : 'rounded-xl p-3 text-xs mb-4 bg-red-50 border border-red-200 text-red-800 flex items-center gap-2';
        discrepancyAlert.innerHTML = `<i class="fa-solid fa-circle-${type === 'success' ? 'check' : 'exclamation'} text-sm"></i> <span>${message}</span>`;
        discrepancyAlert.classList.remove('hidden');
        setTimeout(() => discrepancyAlert.classList.add('hidden'), 5000);
    }

    async function sendDiscrepancyReport(stationId) {
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        const headers = {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            ...(csrfToken ? { 'X-CSRF-TOKEN': csrfToken } : {}),
        };

        const [detailsRes, scansRes] = await Promise.all([
            fetch(`/api/admin/stations/${stationId}/details`, { headers }),
            fetch(`/api/scans?station_id=${encodeURIComponent(stationId)}`, { headers }),
        ]);

        if (!detailsRes.ok || !scansRes.ok) {
            throw new Error('Unable to load station master list or scans.');
        }

        const detailsData = await detailsRes.json();
        const scansData = await scansRes.json();

        const rawMaster = Array.isArray(detailsData.master_list) ? detailsData.master_list : [];
        const rawScans = Array.isArray(scansData) ? scansData : (scansData.data || []);

        const validScannedSet = new Set();
        const filteredInvalidScans = [];

        rawScans.forEach((scan) => {
            const code = String(scan.code || scan.tracking_number || '').trim().toUpperCase();
            if (!code) return;

            if (isValidOrderOrTn(code)) {
                validScannedSet.add(code);
            } else if (!filteredInvalidScans.includes(code)) {
                filteredInvalidScans.push(code);
            }
        });

        const validMasterCodes = new Set();
        rawMaster.forEach((item) => {
            const code = String(item.tracking_number || item || '').trim().toUpperCase();
            if (code && isValidOrderOrTn(code)) {
                validMasterCodes.add(code);
            }
        });

        const missingItems = Array.from(validMasterCodes).filter((code) => !validScannedSet.has(code));
        const unexpectedItems = Array.from(validScannedSet).filter((code) => !validMasterCodes.has(code));

        discMissingList.textContent = missingItems.length ? missingItems.join(', ') : 'None';
        discUnexpectedList.textContent = unexpectedItems.length ? unexpectedItems.join(', ') : 'None';
        discFilteredList.textContent = filteredInvalidScans.length ? filteredInvalidScans.join(', ') : 'None';
        discrepancySummaryBox.classList.remove('hidden');

        const res = await fetch(`/api/admin/stations/${stationId}/discrepancy-report/send`, {
            method: 'POST',
            headers,
            body: JSON.stringify({
                missing_items: missingItems,
                unexpected_items: unexpectedItems,
                filtered_invalid_scans: filteredInvalidScans,
            }),
        });

        const payload = await res.json().catch(() => ({}));
        if (!res.ok) {
            throw new Error(payload.message || 'Failed to send discrepancy report.');
        }

        return payload;
    }

    sendDiscrepancyBtn.addEventListener('click', async () => {
        const stationId = discrepancyStationSelect.value;
        if (!stationId) {
            showDiscrepancyAlert('Please select a station before sending a discrepancy report.', 'danger');
            return;
        }

        sendDiscrepancyBtn.disabled = true;
        sendDiscrepancyBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> <span>Sending Report...</span>';

        try {
            const result = await sendDiscrepancyReport(stationId);
            showDiscrepancyAlert(result.message || 'Discrepancy report sent successfully.', 'success');
        } catch (err) {
            showDiscrepancyAlert(err.message || 'Error sending discrepancy report.', 'danger');
        } finally {
            sendDiscrepancyBtn.disabled = false;
            sendDiscrepancyBtn.innerHTML = '<i class="fa-solid fa-paper-plane"></i> <span>Send Discrepancy Report</span>';
        }
    });

    // --- ADMIN MANIFEST NOTES HANDLER ---
    const adminNoteStation = document.getElementById('adminNoteStation');
    const adminNoteCode = document.getElementById('adminNoteCode');
    const adminNoteText = document.getElementById('adminNoteText');
    const saveAdminNoteBtn = document.getElementById('saveAdminNoteBtn');
    const adminNoteAlert = document.getElementById('adminNoteAlert');

    function showAdminNoteAlert(message, type = 'success') { 
        adminNoteAlert.className = type === 'success' 
            ? 'rounded-xl p-3 text-xs mb-4 bg-emerald-50 border border-emerald-200 text-emerald-800 flex items-center gap-2'
            : 'rounded-xl p-3 text-xs mb-4 bg-red-50 border border-red-200 text-red-800 flex items-center gap-2';
        adminNoteAlert.innerHTML = `<i class="fa-solid fa-circle-${type === 'success' ? 'check' : 'exclamation'} text-sm"></i> <span>${message}</span>`;
        adminNoteAlert.classList.remove('hidden'); 
        setTimeout(() => adminNoteAlert.classList.add('hidden'), 4000); 
    }

    saveAdminNoteBtn.addEventListener('click', async () => {
        const stationId = adminNoteStation.value;
        const trackingCode = adminNoteCode.value.trim().toUpperCase();
        const noteText = adminNoteText.value.trim();

        if (!stationId) {
            showAdminNoteAlert('Please select a station.', 'danger');
            return;
        }
        if (!trackingCode) {
            showAdminNoteAlert('Please enter a tracking code.', 'danger');
            return;
        }

        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        saveAdminNoteBtn.disabled = true;
        saveAdminNoteBtn.textContent = 'Saving Note...';

        try {
            // Updated route path to match your API prefix structure (/api/admin/...)
            const res = await fetch(`/api/admin/stations/${stationId}/notes`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                },
                body: JSON.stringify({ code: trackingCode, note: noteText })
            });

            if (res.ok) {
                showAdminNoteAlert(`Note successfully attached to ${trackingCode}!`, 'success');
                adminNoteCode.value = '';
                adminNoteText.value = '';
            } else {
                throw new Error('Failed to save note');
            }
        } catch (e) {
            showAdminNoteAlert('Network or server error while saving note.', 'danger');
        } finally {
            saveAdminNoteBtn.disabled = false;
            saveAdminNoteBtn.innerHTML = '<i class="fa-solid fa-floppy-disk"></i> <span>Save Note</span>';
        }
    });

    // --- MASTER LIST REAL-TIME MANAGEMENT ---
    const stationSelect = document.getElementById('masterStationSelect'); 
    const formStationId = document.getElementById('formStationId'); 
    const masterTableBody = document.getElementById('masterTableBody'); 
    const masterCount = document.getElementById('masterCount'); 
    const clearMasterBtn = document.getElementById('clearMasterBtn'); 
    const masterListAlert = document.getElementById('masterListAlert'); 

    function showMasterAlert(message, type = 'success') { 
        masterListAlert.className = type === 'success' 
            ? 'rounded-xl p-3 text-xs mb-4 bg-emerald-50 border border-emerald-200 text-emerald-800 flex items-center gap-2'
            : 'rounded-xl p-3 text-xs mb-4 bg-red-50 border border-red-200 text-red-800 flex items-center gap-2';
        masterListAlert.innerHTML = `<i class="fa-solid fa-circle-${type === 'success' ? 'check' : 'exclamation'} text-sm"></i> <span>${message}</span>`;
        masterListAlert.classList.remove('hidden'); 
        setTimeout(() => masterListAlert.classList.add('hidden'), 4000); 
    } 

    async function fetchMasterListDetails(stationId) { 
        formStationId.value = stationId; 
        clearMasterBtn.disabled = false; 
        try { 
            const res = await fetch(`/api/admin/stations/${stationId}/master-list/items`); 
            if (res.ok) { 
                const data = await res.json(); 
                const items = data.master_list || []; 
                masterCount.textContent = items.length; 
                if (items.length === 0) { 
                    masterTableBody.innerHTML = `<tr><td colspan="5" class="p-6 text-center text-slate-400">No master list items found. Station is currently blank.</td></tr>`; 
                    return; 
                } 
                masterTableBody.innerHTML = items.map((m, idx) => ` 
                    <tr class="hover:bg-slate-50 transition"> 
                        <td class="p-3 text-slate-500">${idx + 1}</td> 
                        <td class="p-3 font-mono font-bold text-slate-800">${m.tracking_number}</td> 
                        <td class="p-3 text-slate-600">${m.hub || 'KE-3PL-Flexcom'}</td> 
                        <td class="p-3 text-slate-600">${m.aging || 0} Days</td> 
                        <td class="p-3 text-slate-400">${m.arrival_date || '-'}</td> 
                    </tr> 
                `).join(''); 
            } 
        } catch (e) { 
            showMasterAlert('Failed to fetch real-time master list.', 'danger'); 
        } 
    } 

    stationSelect.addEventListener('change', (e) => { 
        fetchMasterListDetails(e.target.value); 
    }); 

    clearMasterBtn.addEventListener('click', async () => { 
        const stationId = stationSelect.value; 
        if (!stationId) return; 
        if (!confirm('Are you sure you want to clear and reset this station master list to a blank page? This cannot be undone.')) { 
            return; 
        } 
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''; 
        clearMasterBtn.disabled = true; 
        clearMasterBtn.textContent = 'Clearing & Resetting...'; 
        try { 
            const res = await fetch(`/api/admin/stations/${stationId}/master-list/clear`, { 
                method: 'DELETE', 
                headers: { 
                    'Content-Type': 'application/json', 
                    'Accept': 'application/json', 
                    'X-CSRF-TOKEN': csrfToken 
                } 
            }); 
            if (res.ok) { 
                showMasterAlert('Master list successfully cleared and reset to blank.', 'success'); 
                fetchMasterListDetails(stationId); 
            } else { 
                throw new Error('Failed to reset'); 
            } 
        } catch (e) { 
            showMasterAlert('Error clearing master list.', 'danger'); 
        } finally { 
            clearMasterBtn.disabled = false; 
            clearMasterBtn.innerHTML = '<i class="fa-solid fa-trash-can"></i> <span>Clear / Reset Master List (Blank)</span>'; 
        } 
    }); 

    // --- SECURITY ACCESS CONTROLS ---
    const securityStationSelect = document.getElementById('securityStationSelect'); 
    const selectAllCheckbox = document.getElementById('selectAllStations'); 
    const disableManualToggle = document.getElementById('disableManualToggle'); 
    const saveSecurityBtn = document.getElementById('saveSecurityBtn'); 
    const securityAlert = document.getElementById('securityAlert'); 

    function showSecurityAlert(message, type = 'success') { 
        securityAlert.className = type === 'success' 
            ? 'rounded-xl p-3 text-xs mb-4 bg-emerald-50 border border-emerald-200 text-emerald-800 flex items-center gap-2'
            : 'rounded-xl p-3 text-xs mb-4 bg-red-50 border border-red-200 text-red-800 flex items-center gap-2';
        securityAlert.innerHTML = `<i class="fa-solid fa-circle-${type === 'success' ? 'check' : 'exclamation'} text-sm"></i> <span>${message}</span>`;
        securityAlert.classList.remove('hidden'); 
        setTimeout(() => securityAlert.classList.add('hidden'), 4000); 
    } 

    selectAllCheckbox.addEventListener('change', (e) => { 
        const isChecked = e.target.checked; 
        Array.from(securityStationSelect.options).forEach(opt => { 
            opt.selected = isChecked; 
        }); 
    }); 

    saveSecurityBtn.addEventListener('click', async () => { 
        const selectedOptions = Array.from(securityStationSelect.selectedOptions); 
        if (selectedOptions.length === 0 && !selectAllCheckbox.checked) { 
            showSecurityAlert('Please select at least one station or check "Select All".', 'danger'); 
            return; 
        } 
        const stationIds = selectAllCheckbox.checked ? 'all' : selectedOptions.map(opt => opt.value); 
        const isChecked = disableManualToggle.checked; 
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''; 
        saveSecurityBtn.disabled = true; 
        saveSecurityBtn.textContent = 'Applying & Broadcasting...'; 
        try { 
            const res = await fetch(`/api/admin/stations/settings`, { 
                method: 'PUT', 
                headers: { 
                    'Content-Type': 'application/json', 
                    'Accept': 'application/json', 
                    'X-CSRF-TOKEN': csrfToken 
                }, 
                body: JSON.stringify({ station_ids: stationIds, disable_manual: isChecked }) 
            }); 
            if (res.ok) { 
                const data = await res.json(); 
                showSecurityAlert(data.message || 'Security settings successfully applied and broadcasted!', 'success'); 
            } else { 
                throw new Error('Server response error'); 
            } 
        } catch (e) { 
            showSecurityAlert('Failed to save security configuration to server.', 'danger'); 
        } finally { 
            saveSecurityBtn.disabled = false; 
            saveSecurityBtn.innerHTML = '<i class="fa-solid fa-floppy-disk"></i> <span>Save & Broadcast Security Changes</span>'; 
        } 
    }); 
}); 
</script> 
@endsection