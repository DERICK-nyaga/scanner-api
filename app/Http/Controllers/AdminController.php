<?php

namespace App\Http\Controllers;

use App\Models\DeliveryNote;
use App\Models\MasterList;
use App\Models\PublishedAuditLog;
use App\Models\ReturnedPackage;
use App\Models\ReturnPickup;
use App\Models\ScanLog;
use App\Models\SmsNotification;
use App\Models\Station;
use App\Models\User;
use App\Support\NotificationSimulator;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class AdminController extends Controller
{
    protected function eatNow(): Carbon
    {
        return Carbon::now('Africa/Nairobi');
    }

    protected function eatToday(): Carbon
    {
        return Carbon::today('Africa/Nairobi');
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

        // ClamAV exit code 0 = clean, 1 = virus/malware found, 2+ = scanner error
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

        // Also update MasterList if the item happens to exist there
        $masterItem = MasterList::where('station_id', $stationId)
            ->where('tracking_number', $trackingNumber)
            ->first();

        if ($masterItem) {
            $masterItem->update(['note' => $request->note]);
        }

        // Force-create or update in ScanLog so even unscanned / unmatched codes appear instantly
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

    public function createReturnPickup(Request $request, $returnedPackageId)
    {
        $stationId = $this->stationScopeId($request);
        $returnedPackage = ReturnedPackage::query()->findOrFail($returnedPackageId);
        abort_if($stationId !== null && (int) $returnedPackage->station_id !== $stationId, 403);

        $validated = $request->validate([
            'agent_name' => 'required|string',
            'agent_phone' => 'required|string',
            'agent_id_details' => 'required|string',
        ]);

        $otpCode = rand(100000, 999999);
        $otpSimulated = NotificationSimulator::logOtp('return pickup', $validated['agent_phone'], $otpCode);

        $pickup = ReturnPickup::create([
            'returned_package_id' => $returnedPackageId,
            'agent_name' => $validated['agent_name'],
            'agent_phone' => $validated['agent_phone'],
            'agent_id_details' => $validated['agent_id_details'],
            'otp_code' => $otpCode,
            'otp_verified' => false,
        ]);

        SmsNotification::create([
            'station_id' => $returnedPackage->station_id,
            'recipient_phone' => $validated['agent_phone'],
            'message_content' => "Your Jumia Return Pickup OTP code is: {$otpCode}. Provide this to station staff upon package handover.",
            'status' => $otpSimulated ? 'logged' : 'sent',
        ]);

        return response()->json([
            'message' => $otpSimulated ? 'OTP generated and logged to storage/logs/laravel.log.' : 'OTP generated and sent to pickup agent successfully.',
            'pickup_id' => $pickup->id,
            'pickup' => [
                'agent_name' => $pickup->agent_name,
                'agent_phone' => $pickup->agent_phone,
                'agent_id_details' => $pickup->agent_id_details,
            ],
        ]);
    }

    public function updateReturnPickup(Request $request, int $pickupId): JsonResponse
    {
        $validated = $request->validate([
            'agent_name' => ['required', 'string', 'max:255'],
            'agent_phone' => ['required', 'string', 'max:50'],
            'agent_id_details' => ['required', 'string', 'max:255'],
        ]);
        $stationId = $this->stationScopeId($request);

        return DB::transaction(function () use ($pickupId, $stationId, $validated): JsonResponse {
            $pickup = ReturnPickup::query()
                ->with('returnedPackage')
                ->lockForUpdate()
                ->findOrFail($pickupId);

            abort_if($stationId !== null && (int) $pickup->returnedPackage?->station_id !== $stationId, 403);

            if ($pickup->otp_verified) {
                return response()->json([
                    'message' => 'Pickup details are locked because the handover OTP has already been verified.',
                ], 409);
            }

            $phoneChanged = $pickup->agent_phone !== $validated['agent_phone'];
            $pickup->update([
                'agent_name' => $validated['agent_name'],
                'agent_phone' => $validated['agent_phone'],
                'agent_id_details' => $validated['agent_id_details'],
                ...($phoneChanged ? ['otp_code' => (string) random_int(100000, 999999)] : []),
            ]);

            if ($phoneChanged) {
                $otpSimulated = NotificationSimulator::logOtp('return pickup update', $validated['agent_phone'], $pickup->otp_code);
                $notificationStationId = $pickup->returnedPackage?->station_id;
                if ($notificationStationId !== null) {
                    SmsNotification::query()->create([
                        'station_id' => $notificationStationId,
                        'recipient_phone' => $validated['agent_phone'],
                        'message_content' => "Your updated Jumia Return Pickup OTP code is: {$pickup->otp_code}. Provide this to station staff upon package handover.",
                        'status' => $otpSimulated ? 'logged' : 'sent',
                    ]);
                }
            }

            return response()->json([
                'success' => true,
                'otp_resent' => $phoneChanged,
                'message' => $phoneChanged
                    ? 'Pickup details updated and a replacement OTP was issued to the new phone number.'
                    : 'Pickup details updated.',
                'pickup' => [
                    'agent_name' => $pickup->agent_name,
                    'agent_phone' => $pickup->agent_phone,
                    'agent_id_details' => $pickup->agent_id_details,
                ],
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

        return DB::transaction(function () use ($stationId, $uniqueRequestedIds, $email, $contact, $phone): JsonResponse {
            $packages = ReturnedPackage::query()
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

            $trackingNumbers = $packages->keyBy('id')->only($uniqueRequestedIds)->pluck('tracking_number')->values();
            $packageCount = $trackingNumbers->count();
            $messageBody = "Return package report\nTotal packages: {$packageCount}\nTracking numbers:\n- ".$trackingNumbers->implode("\n- ");
            $recipient = $email ? $contact : (string) $phone;

            if ($email) {
                try {
                    NotificationSimulator::email(
                        $recipient,
                        "Return package report ({$packageCount} packages)",
                        $messageBody,
                    );
                } catch (\Throwable $exception) {
                    Log::error('Return package report email delivery failed.', [
                        'exception' => $exception::class,
                        'package_count' => $packageCount,
                    ]);

                    return response()->json(['message' => 'The email could not be sent. Check the mail configuration and try again.'], 502);
                }

                $channel = 'email';
                $deliveryStatus = NotificationSimulator::isEnabled() ? 'logged to the local mail log' : 'emailed';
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

    public function verifyReturnOtp(Request $request, $pickupId)
    {
        $request->validate(['otp_code' => 'required|digits:6']);
        $stationId = $this->stationScopeId($request);

        return DB::transaction(function () use ($pickupId, $stationId, $request): JsonResponse {
            $pickup = ReturnPickup::query()
                ->with('returnedPackage')
                ->lockForUpdate()
                ->findOrFail($pickupId);
            abort_if($stationId !== null && (int) $pickup->returnedPackage?->station_id !== $stationId, 403);

            if ($pickup->otp_verified) {
                return response()->json(['message' => 'This pickup OTP has already been verified.'], 409);
            }

            if (hash_equals((string) $pickup->otp_code, (string) $request->input('otp_code'))) {
                $pickup->update(['otp_verified' => true]);
                $pickup->returnedPackage()->update(['status' => 'Returned to Jumia Network']);

                return response()->json([
                    'message' => 'OTP verified successfully. Package return acknowledged and locked.',
                ]);
            }

            return response()->json(['message' => 'Invalid OTP code provided.'], 400);
        });
    }

    private function stationScopeId(Request $request): ?int
    {
        $account = $request->user();
        if ($account && in_array($account->role, ['admin', 'superadmin'], true)) {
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
        if ($user instanceof User && ! in_array($user->role, ['admin', 'superadmin'], true)) {
            return response()->json(Station::withCount(['masterLists', 'scanLogs'])->whereKey($user->current_station_id)->get());
        }
        if ($user instanceof Station && ! in_array($user->role, ['admin', 'superadmin'], true)) {
            return response()->json(Station::withCount(['masterLists', 'scanLogs'])->whereKey($user->id)->get());
        }

        return response()->json(Station::withCount(['masterLists', 'scanLogs'])->get());
    }

    public function getStationDetails($stationId)
    {
        $user = request()->user();
        if ($user instanceof User && ! in_array($user->role, ['admin', 'superadmin'], true) && (int) $stationId !== (int) $user->current_station_id) {
            return response()->json(['message' => 'This account is assigned to one station only.'], 403);
        }
        if ($user instanceof Station && ! in_array($user->role, ['admin', 'superadmin'], true) && (int) $stationId !== (int) $user->id) {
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
#completed
