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

    Route::put('/stations/{id}', [AdminController::class, 'updateStation']);
    Route::delete('/stations/{id}', [AdminController::class, 'destroyStation']);

    Route::post('/stations/{stationId}/master-list', [AdminController::class, 'uploadMasterList']);
    Route::post('/stations/{stationId}/publish-audit', [AdminController::class, 'publishAuditLog']);

    Route::post('/stations/{stationId}/sms-reminders', [AdminController::class, 'processCustomerSmsReminders']);
    Route::post('/returns/{returnedPackageId}/pickup', [AdminController::class, 'createReturnPickup']);
    Route::post('/returns/pickups/{pickupId}/verify-otp', [AdminController::class, 'verifyReturnOtp']);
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