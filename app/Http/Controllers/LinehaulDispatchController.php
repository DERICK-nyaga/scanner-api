<?php

namespace App\Http\Controllers;

use App\Mail\LinehaulDispatchSummaryMail;
use App\Models\LinehaulCompany;
use App\Models\LinehaulDispatch;
use App\Models\ReturnedPackage;
use App\Models\SmsNotification;
use App\Models\Station;
use App\Models\User;
use App\Support\NotificationSimulator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class LinehaulDispatchController extends Controller
{
    /**
     * Display a listing of registered linehaul companies.
     */
    public function indexLinehauls()
    {
        $companies = LinehaulCompany::latest()->get();

        return view('admin.linehauls.index', compact('companies'));
    }

    /**
     * Show form or view to register a new Linehaul company partner.
     */
    public function createLinehaulView()
    {
        return view('admin.linehauls.create');
    }

    /**
     * Store a newly created Linehaul company partner in database.
     */
    public function storeLinehaul(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|unique:linehaul_companies,name',
            'email' => 'required|email|max:255',
            'phone' => 'nullable|string|max:20',
        ]);

        LinehaulCompany::create($validated);

        return back()->with('success', 'Linehaul courier partner registered successfully.');
    }

    /**
     * Store batch dispatches via API/JSON request.
     */
    public function storeBatchDispatch(Request $request)
    {
        $validated = $request->validate([
            'scannedPackages' => 'required|array|min:1',
            'linehaulCompany' => 'required|string',
            'linehaulEmail' => 'required|email',
            'handoverName' => 'required|string|min:3',
            'handoverPhone' => 'required|string|min:10',
        ]);

        $otp = sprintf('%06d', mt_rand(100000, 999999));
        $refNo = 'LH-'.date('Ymd').'-'.rand(1000, 9999);

        // 1. Create Linehaul Dispatch Record
        $dispatch = LinehaulDispatch::create([
            'dispatch_reference' => $refNo,
            'linehaul_company' => $validated['linehaulCompany'],
            'linehaul_email' => $validated['linehaulEmail'],
            'handover_person_name' => $validated['handoverName'],
            'handover_person_phone' => $validated['handoverPhone'],
            'otp_code' => $otp,
            'status' => 'pending_otp',
            'created_by_user_id' => Auth::id() ?? 1,
        ]);

        // 2. Attach Scanned Packages to this Dispatch
        foreach ($validated['scannedPackages'] as $barcode) {
            ReturnedPackage::create([
                'linehaul_dispatch_id' => $dispatch->id,
                'package_code' => $barcode,
                'scanned_at' => now(),
            ]);
        }

        // 3. Dispatch SMS via Africa's Talking API
        $otpSimulated = $this->sendSmsNotification(
            $validated['handoverPhone'],
            $validated['handoverName'],
            $otp,
            count($validated['scannedPackages']),
            $refNo
        );

        // 4. Dispatch Background Summary Email to Linehaul Company
        if (NotificationSimulator::isEnabled()) {
            NotificationSimulator::logEmail(
                $validated['linehaulEmail'],
                "Linehaul dispatch summary {$refNo}",
                "Dispatch {$refNo} for {$validated['linehaulCompany']}\nPackages:\n- ".implode("\n- ", $validated['scannedPackages'])
            );
        } else {
            try {
                Mail::to($validated['linehaulEmail'])->queue(new LinehaulDispatchSummaryMail($dispatch, $validated['scannedPackages']));
            } catch (\Exception $e) {
                Log::error('Linehaul Summary Email Queue Failed: '.$e->getMessage());
            }
        }

        return response()->json([
            'status' => 'success',
            'message' => $otpSimulated
                ? 'Handover saved. OTP and email summary written to storage/logs/laravel.log.'
                : 'Handover saved successfully! OTP sent via SMS and summary emailed to '.$validated['linehaulCompany'],
        ]);
    }

    /**
     * Handle form-based batch return packages submission (Web POST).
     */
    public function storeBatchReturnPackages(Request $request)
    {
        $validated = $request->validate([
            'station' => 'required|string',
            'linehaul_id' => 'required|string',
            'courier_email' => 'required|email',
            'courier_phone' => 'required|string|max:20',
            'tracking_numbers' => 'required|array|min:1',
            'tracking_numbers.*' => 'required|string|max:255',
        ]);

        $authenticatedUser = Auth::user();
        $stationId = $authenticatedUser instanceof User
            ? (int) $authenticatedUser->current_station_id
            : (int) ($authenticatedUser?->id ?? 0);

        if (Auth::user()->role === 'superadmin' || Auth::user()->role === 'admin') {
            $matchedStation = Station::where('email', $validated['station'])->first();
            if ($matchedStation) {
                $stationId = $matchedStation->id;
            }
        }

        $savedCount = 0;
        $loggedPackagesList = [];

        foreach ($validated['tracking_numbers'] as $trackingNumber) {
            $existing = ReturnedPackage::where('package_code', $trackingNumber)
                ->where('status', '!=', 'Returned to Jumia Network')
                ->first();

            if (! $existing) {
                ReturnedPackage::create([
                    'station_id' => $stationId,
                    'package_code' => $trackingNumber,
                    'scanned_at' => now(),
                ]);

                $loggedPackagesList[] = $trackingNumber;
                $savedCount++;
            }
        }

        if ($savedCount > 0) {
            // 1. Create SMS Notification for Driver
            $packagesSummary = implode(', ', $loggedPackagesList);
            $smsMessage = "Jumia Handover Batch: {$savedCount} packages handed to {$validated['linehaul_id']}. Trackings: {$packagesSummary}";

            $smsSimulated = NotificationSimulator::logSms($validated['courier_phone'], $smsMessage);
            SmsNotification::create([
                'station_id' => $stationId,
                'recipient_phone' => $validated['courier_phone'],
                'message_content' => $smsMessage,
                'status' => $smsSimulated ? 'logged' : 'sent',
            ]);

            // 2. Email Linehaul Courier
            try {
                NotificationSimulator::email(
                    $validated['courier_email'],
                    "Jumia Return Packages Handover Batch - {$savedCount} Items",
                    "Hello {$validated['linehaul_id']} team,\n\nA new batch of {$savedCount} return packages has been dispatched from station: {$validated['station']}.\n\nPackages List:\n- ".implode("\n- ", $loggedPackagesList)."\n\nPlease confirm receipt.\n\nRegards,\nJumia Station Logistics"
                );
            } catch (\Exception $e) {
                Log::error('Failed to send linehaul batch email: '.$e->getMessage());
            }
        }

        $message = NotificationSimulator::isEnabled()
            ? "Saved {$savedCount} return package(s). SMS and email details were logged to storage/logs/laravel.log."
            : "Successfully saved {$savedCount} return package(s) in batch, dispatched SMS to driver, and emailed {$validated['courier_email']}.";

        return back()->with('success', $message);
    }

    private function sendSmsNotification($phone, $name, $otp, $count, $ref): bool
    {
        if (NotificationSimulator::logOtp('linehaul dispatch', (string) $phone, $otp)) {
            return true;
        }

        $formattedPhone = preg_replace('/^0/', '+254', $phone);
        $message = "Hello {$name}, {$count} return packages (Ref: {$ref}) handed over to you. Verification OTP: {$otp}. Please provide this code to complete dispatch.";

        try {
            Http::withHeaders([
                'apiKey' => config('services.africastalking.key'),
                'Accept' => 'application/json',
            ])->asForm()->post('https://api.africastalking.com/version1/messaging', [
                'username' => config('services.africastalking.username'),
                'to' => $formattedPhone,
                'message' => $message,
            ]);
        } catch (\Exception $e) {
            Log::error('SMS Handover Dispatch Failed: '.$e->getMessage());
        }

        return false;
    }

    public function verifyOtp(Request $request, $id)
    {
        $request->validate(['otp_code' => 'required|digits:6']);

        $dispatch = LinehaulDispatch::findOrFail($id);

        if ($dispatch->otp_code === $request->otp_code) {
            $dispatch->update(['status' => 'verified']);

            return response()->json([
                'status' => 'success',
                'message' => 'OTP verified successfully. Linehaul dispatch completed.',
            ]);
        }

        return response()->json([
            'status' => 'error',
            'message' => 'Invalid OTP code provided.',
        ], 400);
    }

    public function getLinehaulPartners()
    {
        return response()->json([
            ['name' => 'G4S', 'email' => 'dispatch.g4s@jumia.com'],
            ['name' => 'Lakeland', 'email' => 'dispatch.lakeland@jumia.com'],
            ['name' => 'Elegant', 'email' => 'dispatch.elegant@jumia.com'],
            ['name' => 'Kimcindy', 'email' => 'dispatch.kimcindy@jumia.com'],
            ['name' => 'BeeJohns', 'email' => 'dispatch.beejohns@jumia.com'],
            ['name' => 'Fargo Courier', 'email' => 'dispatch@fargocourier.co.ke'],
            ['name' => 'Wells Fargo Courier', 'email' => 'ops@wellsfargo.co.ke'],
            ['name' => 'Speedball Courier', 'email' => 'returns@speedballcourier.com'],
            ['name' => 'Custom / Other', 'email' => ''],
        ]);
    }
}
