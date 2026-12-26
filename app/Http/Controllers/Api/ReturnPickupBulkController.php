<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\AdminController;
use App\Models\ReturnedPackage;
use App\Models\ReturnPickup;
use App\Models\SmsNotification;
use App\Models\Station;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class ReturnPickupBulkController extends Controller
{
    private const OTP_TTL_MINUTES = 15;

    /**
     * Station-scoped mass pickup assignment for normal (non-admin) workspace users.
     * Enforces single-station ownership and forbids cross-station assignment.
     */
    public function storeForStation(Request $request): JsonResponse
    {
        $account = $request->user();
        $stationId = $this->resolveStationId($request, $account);

        if ($stationId === null) {
            Log::warning('Station bulk return pickup rejected: missing station scope.', [
                'actor_type' => $account ? $account::class : 'guest',
                'actor_id' => $account?->id,
                'actor_role' => $account?->role ?? null,
            ]);

            abort(403, 'Your account is not assigned to a station. Contact an administrator.');
        }

        $validated = $request->validate([
            'package_ids' => ['required', 'array', 'min:1', 'max:500'],
            'package_ids.*' => ['required', 'integer', 'distinct'],
            'agent_name' => ['required', 'string', 'max:255'],
            'agent_phone' => ['required', 'string', 'max:255'],
            'agent_id_details' => ['required', 'string', 'max:255'],
        ]);

        $packageIds = array_values(array_unique(array_map('intval', $validated['package_ids'])));
        $contact = $this->normalizeContact($validated['agent_phone']);

        $outcome = DB::transaction(function () use ($account, $packageIds, $stationId, $validated, $contact): array {
            $packages = ReturnedPackage::query()
                ->with('station')
                ->whereIn('id', $packageIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($packages->count() !== count($packageIds)) {
                abort(404, 'One or more selected return packages could not be found.');
            }

            $foreignPackages = $packages->filter(
                fn (ReturnedPackage $pkg): bool => (int) $pkg->station_id !== $stationId
            );

            if ($foreignPackages->isNotEmpty()) {
                Log::warning('Station bulk return pickup rejected: cross-station package in selection.', [
                    'actor_id' => $account?->id,
                    'station_id' => $stationId,
                    'foreign_package_ids' => $foreignPackages->pluck('id')->all(),
                ]);

                abort(403, 'You can only mass-assign pickup details to packages belonging to your own station.');
            }

            $existingPickups = ReturnPickup::query()
                ->whereIn('returned_package_id', $packageIds)
                ->lockForUpdate()
                ->get()
                ->keyBy('returned_package_id');

            if ($existingPickups->contains(fn (ReturnPickup $p): bool => (bool) $p->otp_verified)) {
                abort(409, 'One or more selected packages already have a verified handover OTP.');
            }

            $pendingPickup = $existingPickups->first(
                fn (ReturnPickup $p): bool => ! $p->otp_verified
                    && ($p->otp_sent_at !== null || ! empty($p->otp_hash) || ! empty($p->otp_code))
            );

            if ($pendingPickup) {
                $anchorPkg = $packages->firstWhere('id', $pendingPickup->returned_package_id) ?? $packages->first();

                return [
                    'already_sent' => true,
                    'pickup' => $pendingPickup,
                    'package' => $anchorPkg,
                    'station_name' => $anchorPkg?->station?->name ?? "Station #{$stationId}",
                ];
            }

            $now = Carbon::now('Africa/Nairobi');
            $otpCode = (string) random_int(100000, 999999);
            $otpHash = Hash::make($otpCode);
            $expiresAt = $now->copy()->addMinutes(self::OTP_TTL_MINUTES);

            [$actorUserId, $actorStationId] = $this->resolveActorIds($account, $stationId);

            $savedPickups = [];
            foreach ($packages as $package) {
                $pickup = $existingPickups->get($package->id) ?? new ReturnPickup([
                    'returned_package_id' => $package->id,
                    'assigned_by' => $actorUserId,
                    'assigned_by_station_id' => $actorStationId,
                ]);

                $pickup->forceFill([
                    'agent_name' => trim($validated['agent_name']),
                    'agent_phone' => $contact['recipient'],
                    'agent_id_details' => trim($validated['agent_id_details']),
                    'otp_code' => $otpCode,
                    'otp_hash' => $otpHash,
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

            $stationName = $packages->first()?->station?->name ?? "Station #{$stationId}";
            $simulated = $this->deliverOtp($contact['channel'], $contact['recipient'], $otpCode, $validated['agent_name'], $stationName, count($savedPickups));

            $channelLabel = $contact['channel'] === 'email' ? 'Email' : 'SMS';
            SmsNotification::query()->create([
                'station_id' => $stationId,
                'recipient_phone' => $contact['recipient'],
                'message_content' => "[{$channelLabel} OTP] Your Jumia Return Pickup OTP code for ".count($savedPickups)." package(s) is: {$otpCode}. Valid for ".self::OTP_TTL_MINUTES.' minutes.',
                'status' => $simulated ? 'logged' : 'sent',
            ]);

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
                && Carbon::now('Africa/Nairobi')->greaterThan($existingPickup->otp_expires_at);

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
        $primaryPickup = $pickups[0];
        $count = count($pickups);
        $destinationLabel = $contact['channel'] === 'email'
            ? "email ({$contact['recipient']})"
            : "phone ({$contact['recipient']})";

        return response()->json([
            'message' => $outcome['simulated']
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

    private function resolveStationId(Request $request, mixed $account): ?int
    {
        $sessionStationId = $request->session()->get('active_station_id')
            ?? $request->session()->get('station_id');

        if (is_numeric($sessionStationId) && (int) $sessionStationId > 0) {
            return (int) $sessionStationId;
        }

        if ($account instanceof Station) {
            return (int) $account->id;
        }

        if ($account instanceof User && is_numeric($account->current_station_id)) {
            return (int) $account->current_station_id;
        }

        return null;
    }

    /**
     * @return array{0: ?int, 1: ?int}
     */
    private function resolveActorIds(mixed $account, int $stationId): array
    {
        if ($account instanceof User) {
            return [(int) $account->id, $stationId];
        }

        if ($account instanceof Station) {
            return [null, (int) $account->id];
        }

        return [null, $stationId];
    }

    /**
     * @return array{channel: string, recipient: string}
     */
    private function normalizeContact(string $raw): array
    {
        $trimmed = trim($raw);
        if (filter_var($trimmed, FILTER_VALIDATE_EMAIL)) {
            return ['channel' => 'email', 'recipient' => strtolower($trimmed)];
        }

        $digits = preg_replace('/[^\d+]/', '', $trimmed) ?? $trimmed;
        if (str_starts_with($digits, '07') || str_starts_with($digits, '01')) {
            $digits = '+254'.substr($digits, 1);
        } elseif (str_starts_with($digits, '254')) {
            $digits = '+'.$digits;
        }

        return ['channel' => 'sms', 'recipient' => $digits];
    }

    private function deliverOtp(string $channel, string $recipient, string $otpCode, string $agentName, string $stationName, int $count): bool
    {
        if ($channel === 'email') {
            try {
                Mail::raw(
                    "Hello {$agentName},\n\nYour handover OTP for {$count} return package(s) at {$stationName} is: {$otpCode}\nValid for ".self::OTP_TTL_MINUTES.' minutes.',
                    fn ($message) => $message->to($recipient)->subject("Return Pickup OTP ({$stationName})")
                );

                return false;
            } catch (\Throwable $e) {
                Log::warning('Return pickup bulk OTP email fell back to log.', ['error' => $e->getMessage()]);
            }
        }

        Log::info('Simulated return pickup bulk OTP delivery.', [
            'channel' => $channel,
            'recipient' => $recipient,
            'station' => $stationName,
            'count' => $count,
            'otp' => $otpCode,
        ]);

        return true;
    }
}