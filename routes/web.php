<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\Api\SmsCampaignApiController;
use App\Http\Controllers\Auth\PasswordlessAuthController;
use App\Http\Controllers\IncomingPackageController;
use App\Http\Controllers\InviteAccessController;
use App\Http\Controllers\JumiaPayPostController;
use App\Http\Controllers\LinehaulDispatchController;
use App\Http\Controllers\SmsConsoleController;
use App\Http\Controllers\StationPaymentBreakdownController;
use App\Models\IncomingPackage;
use App\Models\LinehaulDispatch;
use App\Models\PublishedAuditLog;
use App\Models\ReturnedPackage;
use App\Models\ReturnPickup;
use App\Models\ScanLog;
use App\Models\SmsNotification;
use App\Models\Station;
use App\Models\User;
use App\Support\UnauthenticatedAccessLimiter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

// 0. AUTHENTICATION & ROOT REDIRECTION
Route::get('/login', [PasswordlessAuthController::class, 'showLoginForm'])->name('login');
Route::post('/login/request-access', [PasswordlessAuthController::class, 'authenticateByEmail'])->middleware('throttle:8,1')->name('login.submit');
Route::get('/login/verify-code', [PasswordlessAuthController::class, 'showOtpForm'])->middleware('throttle:20,1')->name('login.verify.form');
Route::post('/login/verify-code', [PasswordlessAuthController::class, 'verifyOtp'])->middleware('throttle:8,1')->name('login.verify.submit');
Route::post('/logout', [PasswordlessAuthController::class, 'logout'])->middleware('workspace')->name('logout');

Route::get('/', function () {
    return redirect()->route('dashboard.index');
});

// 1. DASHBOARD & SPA SCANNER BLADE VIEWS
Route::get('/dashboard', function (Request $request) {
    $operator = $request->user();
    $isPrivileged = $operator && in_array($operator->role, ['admin', 'superadmin'], true);
    $assignedStationId = $isPrivileged
        ? null
        : ($operator instanceof User ? $operator->current_station_id : ($operator instanceof Station ? $operator->id : null));
    $assignedStationName = $assignedStationId
        ? (Station::query()->whereKey($assignedStationId)->value('name') ?? '')
        : null;
    $masterlistQuery = ScanLog::where('is_archived', false);
    $incomingQuery = IncomingPackage::whereDate('created_at', today());
    $returnsQuery = ReturnedPackage::where('status', '!=', 'Returned to Jumia Network');
    $otpQuery = ReturnPickup::where('otp_verified', true);
    if ($assignedStationId) {
        $masterlistQuery->where('station_id', $assignedStationId);
        $incomingQuery->where('station', $assignedStationName);
        $returnsQuery->where('station_id', $assignedStationId);
        $otpQuery->whereHas('returnedPackage', fn ($query) => $query->where('station_id', $assignedStationId));
    }
    $masterlistCount = $masterlistQuery->count();
    $incomingCount = $incomingQuery->count();
    $returnsCount = $returnsQuery->count();
    $otpCount = $otpQuery->count();

    return view('dashboard.index', compact('masterlistCount', 'incomingCount', 'returnsCount', 'otpCount', 'assignedStationId'));
})->middleware('workspace')->name('dashboard.index');

Route::middleware('workspace')->group(function () {
    Route::get('/incoming', [IncomingPackageController::class, 'index'])->name('operations.incoming.index');
    Route::get('/incoming/create', [IncomingPackageController::class, 'create'])->name('operations.incoming.create');
    Route::post('/incoming', [IncomingPackageController::class, 'store'])->name('operations.incoming.store');

    Route::get('/returns', function (Request $request) {
        $operator = $request->user();
        $isPrivileged = $operator && in_array($operator->role, ['admin', 'superadmin'], true);
        $returns = ReturnedPackage::with(['pickup', 'station'])->when(! $isPrivileged, function ($query) use ($operator): void {
            $stationId = $operator instanceof Station ? $operator->id : ($operator instanceof User ? $operator->current_station_id : null);
            abort_if(! $stationId, 403);
            $query->where('station_id', $stationId);
        })->latest()->get();

        return view('admin.returns', compact('returns'));
    })->name('operations.returns.index');

    Route::get('/returns/create', function (Request $request) {
        $operator = $request->user();
        $isPrivileged = $operator && in_array($operator->role, ['admin', 'superadmin'], true);
        $stationId = $operator instanceof Station ? $operator->id : ($operator instanceof User ? $operator->current_station_id : null);
        abort_if(! $isPrivileged && ! $stationId, 403);
        $stations = $isPrivileged ? Station::query()->get() : Station::query()->whereKey($stationId)->get();
        $returns = ReturnedPackage::with(['pickup', 'station'])->when(! $isPrivileged, fn ($query) => $query->where('station_id', $stationId))->latest()->get();

        return view('admin.returns.create', compact('returns', 'stations'));
    })->name('operations.returns.create');

    Route::post('/returns', [AdminController::class, 'storeReturnPackage'])->name('operations.returns.store');
    Route::get('/returns/poll', [AdminController::class, 'pollReturnPackages'])->name('admin.returns.poll');
    Route::get('/delivery-notes', [AdminController::class, 'indexDeliveryNotes'])->name('operations.delivery-notes.index');
    Route::post('/delivery-notes', [AdminController::class, 'storeDeliveryNote'])->name('operations.delivery-notes.store');

    // Station Invoices (Upload & History)
    Route::view('/invoices', 'invoices.upload')->name('invoice.upload');

    // Station Payment Breakdowns (CSV / PDF / Image Upload & Column Mapping)
    Route::get('/station-payments', [StationPaymentBreakdownController::class, 'page'])->name('station.payments.index');
});

// 2. CONSOLIDATED ADMIN WEB INTERFACE ROUTES (/admin)
Route::prefix('admin')->middleware(['workspace', 'administrator'])->group(function () {
    Route::get('/dashboard', [AdminController::class, 'dashboard'])->name('admin.dashboard');

    // Web-prefixed JSON & CSV aliases for Discrepancy Report
    Route::get('/stations/{stationId}/discrepancy-report/preview', [AdminController::class, 'previewDiscrepancyReport'])
        ->name('admin.stations.discrepancy-report.preview');
    Route::post('/stations/{stationId}/discrepancy-report/send', [AdminController::class, 'sendDiscrepancyReport'])
        ->name('admin.stations.discrepancy-report.send');
    Route::get('/stations/{stationId}/discrepancy-report/export.csv', [AdminController::class, 'exportDiscrepancyReportCsv'])
        ->name('admin.stations.discrepancy-report.export.csv');

    Route::get('/station-emails', [AdminController::class, 'indexStationEmails'])->name('admin.station-emails.index');
    Route::post('/station-emails', [AdminController::class, 'storeStationEmail'])->name('admin.station-emails.store');
    Route::delete('/station-emails/{id}', [AdminController::class, 'destroyStationEmail'])->name('admin.station-emails.destroy');

    Route::get('/returns/scanner', function () {
        return view('admin.returns.scanner');
    })->name('admin.returns.scanner');

    Route::post('/returns/batch-store', [LinehaulDispatchController::class, 'storeBatchReturnPackages'])->name('admin.returns.batch-store');
    Route::post('/returns/pickup/bulk', [AdminController::class, 'bulkCreateReturnPickup'])->name('admin.returns.pickup.bulk');
    Route::post('/returns/{id}/pickup', [AdminController::class, 'createReturnPickup'])->name('admin.returns.pickup');
    Route::post('/returns/otp/{pickupId}', [AdminController::class, 'verifyReturnOtp'])->name('admin.returns.verifyOtp');

    Route::get('/linehaul-dispatches', function () {
        $dispatches = LinehaulDispatch::with('packages')->latest()->get();

        return view('admin.linehaul.index', compact('dispatches'));
    })->name('admin.linehaul.index');

    Route::get('/linehauls', [LinehaulDispatchController::class, 'indexLinehauls'])->name('admin.linehauls.index');
    Route::get('/linehauls/create', [LinehaulDispatchController::class, 'createLinehaulView'])->name('admin.linehauls.create');
    Route::post('/linehauls', [LinehaulDispatchController::class, 'storeLinehaul'])->name('admin.linehauls.store');

    Route::get('/audit-logs', function () {
        $publishedLogs = PublishedAuditLog::latest()->get();

        return view('admin.audit_logs', compact('publishedLogs'));
    })->name('admin.audit.logs');

    Route::get('/sms-logs', function () {
        $smsLogs = SmsNotification::with('station')->latest()->get();

        return view('admin.sms_logs', compact('smsLogs'));
    })->name('admin.sms.logs');

    Route::get('/stations', [AdminController::class, 'indexStationsView'])->name('admin.stations.index');
    Route::post('/stations', [AdminController::class, 'storeStationForm'])->name('admin.stations.store');
    Route::put('/stations/{id}', [AdminController::class, 'updateStationForm'])->name('admin.stations.update');
    Route::delete('/stations/{id}', [AdminController::class, 'destroyStationForm'])->name('admin.stations.destroy');

    Route::post('/master-upload', [AdminController::class, 'uploadMasterListForm'])->name('admin.master.upload');
    Route::post('/publish-audit', [AdminController::class, 'publishAuditLogForm'])->name('admin.audit.publish');

    Route::get('/historical-master-lists', [AdminController::class, 'indexHistoricalMasterLists'])->name('admin.historical.master');
    Route::get('/scan-logs', [AdminController::class, 'indexScanLogs'])->name('admin.scan.logs');
    Route::post('/save-batch', [AdminController::class, 'saveAndArchiveBatchForm'])->name('admin.batch.save');
});

Route::get('/sms-console', [SmsConsoleController::class, 'index'])->middleware(['workspace', 'administrator'])->name('sms.console');

Route::prefix('sms-console/api')->middleware(['workspace', 'administrator'])->name('sms.console.api.')->group(function () {
    Route::get('/templates', [SmsCampaignApiController::class, 'templates'])->name('templates.index');
    Route::post('/templates', [SmsCampaignApiController::class, 'storeTemplate'])->name('templates.store');
    Route::match(['put', 'patch'], '/templates/{template}', [SmsCampaignApiController::class, 'updateTemplate'])->name('templates.update');
    Route::delete('/templates/{template}', [SmsCampaignApiController::class, 'destroyTemplate'])->name('templates.destroy');

    Route::get('/campaigns', [SmsCampaignApiController::class, 'index'])->name('campaigns.index');
    Route::post('/campaigns', [SmsCampaignApiController::class, 'store'])->name('campaigns.store');
    Route::get('/campaigns/{campaign}', [SmsCampaignApiController::class, 'show'])->name('campaigns.show');
    Route::match(['put', 'patch'], '/campaigns/{campaign}', [SmsCampaignApiController::class, 'update'])->name('campaigns.update');
    Route::delete('/campaigns/{campaign}', [SmsCampaignApiController::class, 'destroy'])->name('campaigns.destroy');

    Route::post('/campaigns/{campaign}/masterlist', [SmsCampaignApiController::class, 'uploadMasterlist'])->name('campaigns.masterlist');
    Route::post('/campaigns/{campaign}/send', [SmsCampaignApiController::class, 'sendBatches'])->name('campaigns.send');
    Route::post('/campaigns/{campaign}/retry-failed', [SmsCampaignApiController::class, 'retryFailed'])->name('campaigns.retry-failed');
    Route::get('/campaigns/{campaign}/audit', [SmsCampaignApiController::class, 'audit'])->name('campaigns.audit');
    Route::get('/campaigns/{campaign}/contacts', [SmsCampaignApiController::class, 'contacts'])->name('campaigns.contacts');
    Route::delete('/campaigns/{campaign}/contacts/{contact}', [SmsCampaignApiController::class, 'destroyContact'])->name('campaigns.contacts.destroy');
    Route::post('/campaigns/{campaign}/reset', [SmsCampaignApiController::class, 'resetMasterlist'])->name('campaigns.reset');
});

Route::get('/invite/{code}', [InviteAccessController::class, 'redeem'])
    ->name('invite.redeem')
    ->middleware('throttle:30,1');

Route::get('/access-revoked', function (Request $request, UnauthenticatedAccessLimiter $guestAccessLimiter) {
    $response = response()->view('auth.access-revoked', [
        'reason' => session('status') ?? 'An active internal referral link or account authorization is required.',
        'cooldownRemainingSeconds' => config('app.temporary_login_cooldowns_enabled', false)
            ? $guestAccessLimiter->remainingSeconds($request)
            : 0,
        'deviceBlocked' => config('app.temporary_device_blocking_enabled', false)
            && $guestAccessLimiter->isDeviceBlacklisted($request),
        'emailBlocked' => config('app.temporary_device_blocking_enabled', false)
            && $guestAccessLimiter->currentEmailIsBlacklisted($request),
    ], 403);

    return $guestAccessLimiter->withDeviceCookie($response, $request);
})->name('invite.required');

Route::view('/admin/security-blacklist', 'admin.security-blacklist')
    ->name('admin.security-blacklist');

Route::middleware(['workspace', 'administrator'])->group(function () {
    Route::view('/admin/access-dashboard', 'admin.access-dashboard')
        ->name('admin.access.dashboard');

    Route::view('/admin/activity-logs', 'admin.activity-logs')
        ->name('admin.activity-logs');

    Route::view('/admin/access-telemetry', 'admin.access-dashboard')
        ->name('admin.access.telemetry');
});

// 3. SPA PWA CATCH-ALL ROUTE (Must be at the very bottom)
Route::get('/app/{any?}', function () {
    return view('dashboard.index');
})->where('any', '.*')->middleware('workspace')->name('app.main');

Route::prefix('jumiapaypost')->name('jumiapaypost.')->group(function () {
    Route::get('/', [JumiaPayPostController::class, 'index'])->name('index');
    Route::get('/packages', [JumiaPayPostController::class, 'list'])->name('list');
    Route::get('/report-data', [JumiaPayPostController::class, 'reportData'])->name('report-data');
    Route::post('/upload', [JumiaPayPostController::class, 'uploadMasterlist'])->name('upload');
    Route::post('/send-report', [JumiaPayPostController::class, 'sendReport'])->name('send-report');
});

Route::fallback(function (Request $request, UnauthenticatedAccessLimiter $guestAccessLimiter) {
    if ($request->expectsJson() || $request->is('api/*')) {
        return response()->json([
            'message' => 'Endpoint not found.',
            'path' => '/'.$request->path(),
        ], 404);
    }

    if (Auth::guard('station')->check() || Auth::guard('web')->check()) {
        return redirect()->route('dashboard.index');
    }

    if ($guestAccessLimiter->isDeviceBlacklisted($request)) {
        $guestAccessLimiter->logBlacklistedDeviceRequest($request);
        $message = 'This device has been permanently blocked after repeated unauthorized access attempts. Contact an administrator to request review.';
    } else {
        $attempt = $guestAccessLimiter->recordDeniedRequest($request);
        $message = $guestAccessLimiter->isDeviceBlacklisted($request)
            ? 'This device has been permanently blocked after repeated unauthorized access attempts. Contact an administrator to request review.'
            : ($attempt['cooling_down']
                ? 'Too many protected page requests. Login is paused for five minutes on this device.'
                : 'This URL is not available. Sign in with an authorized station account.');
    }

    $response = redirect()->route('invite.required')->with('status', $message);

    return $guestAccessLimiter->withDeviceCookie($response, $request);
});