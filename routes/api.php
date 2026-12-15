<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\Api\AccessTelemetryController;
use App\Http\Controllers\Api\InvoiceController;
use App\Http\Controllers\Api\SmsCampaignApiController;
use App\Http\Controllers\Auth\PasswordlessAuthController;
use App\Http\Controllers\InviteAccessController;
use App\Http\Controllers\LinehaulDispatchController;
use App\Http\Controllers\ScanController;
use App\Http\Controllers\ScanLogController;
use App\Http\Controllers\StationPaymentBreakdownController;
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

// 2B. STATION INVOICES API (Text & Image/PDF Upload + OCR + Keyword Extraction + Payment Verification)
Route::prefix('invoices')->middleware(['web', 'workspace'])->group(function () {
    Route::get('/', [InvoiceController::class, 'index'])->name('api.invoices.index');
    Route::post('/', [InvoiceController::class, 'store'])->name('api.invoices.store');
    Route::get('/{invoice}/file', [InvoiceController::class, 'file'])->name('api.invoices.file');

    Route::post('/mark-paid', [InvoiceController::class, 'markAsPaid'])
        ->middleware('administrator')
        ->name('api.invoices.mark-paid');
});

// 2C. STATION PAYMENT BREAKDOWN IMPORT, MONTHLY LISTS, COLUMN EDITING, CONTACTS & PAYMENT STATUS API
Route::prefix('station-payments')->middleware(['web', 'workspace'])->group(function () {
    Route::get('/', [StationPaymentBreakdownController::class, 'index'])->name('api.station-payments.index');
    Route::post('/import', [StationPaymentBreakdownController::class, 'import'])->name('api.station-payments.import');
    Route::post('/mark-paid', [StationPaymentBreakdownController::class, 'markRowsPaid'])->name('api.station-payments.mark-paid');

    // Permanent Station Contact Directory & Create Station endpoints
    Route::get('/contacts', [StationPaymentBreakdownController::class, 'listContacts'])->name('api.station-payments.contacts.index');
    Route::post('/contacts', [StationPaymentBreakdownController::class, 'storeContact'])->name('api.station-payments.contacts.store');
    Route::post('/contacts/import', [StationPaymentBreakdownController::class, 'importContacts'])->name('api.station-payments.contacts.import');
    Route::delete('/contacts/{contact}', [StationPaymentBreakdownController::class, 'destroyContact'])->name('api.station-payments.contacts.destroy');

    Route::patch('/rows/{breakdown}', [StationPaymentBreakdownController::class, 'updateRow'])->name('api.station-payments.rows.update');
    Route::delete('/rows/{breakdown}', [StationPaymentBreakdownController::class, 'destroyRow'])->name('api.station-payments.rows.destroy');
    Route::patch('/lists/{list}/columns', [StationPaymentBreakdownController::class, 'updateListColumns'])->name('api.station-payments.lists.columns');
    Route::delete('/lists/{list}', [StationPaymentBreakdownController::class, 'destroyList'])->name('api.station-payments.lists.destroy');
});

// 3. STATION-SCOPED & ADMIN STATION READ / DISCREPANCY ENDPOINTS
Route::prefix('admin')->middleware(['web', 'workspace'])->group(function () {
    Route::get('/stations', [AdminController::class, 'indexStations']);
    Route::get('/stations/{stationId}/details', [AdminController::class, 'getStationDetails']);

    // Discrepancy report preview, dispatch, and CSV export endpoints
    Route::get('/stations/{stationId}/discrepancy-report/preview', [AdminController::class, 'previewDiscrepancyReport'])
        ->name('api.admin.stations.discrepancy-report.preview');
    Route::post('/stations/{stationId}/discrepancy-report/send', [AdminController::class, 'sendDiscrepancyReport'])
        ->name('api.admin.stations.discrepancy-report.send');
    Route::get('/stations/{stationId}/discrepancy-report/export.csv', [AdminController::class, 'exportDiscrepancyReportCsv'])
        ->name('api.admin.stations.discrepancy-report.export.csv');

    // Legacy discrepancy report email dispatch endpoint
    Route::post('/stations/{stationId}/discrepancy-report', function (Request $request, int $stationId) {
        $station = Station::findOrFail($stationId);
        $discrepancies = $request->input('discrepancies', []);

        Mail::send('emails.discrepancy-report', ['station' => $station, 'discrepancies' => $discrepancies], function ($message) use ($station): void {
            $message->to($station->manager_email ?? 'flexcoment@gmail.com')
                ->subject("Discrepancy Report: {$station->unique_identifier} - ".now()->format('Y-m-d'));
        });

        return response()->json(['success' => true, 'message' => 'Report sent successfully.']);
    });
});

// 4. ADMINISTRATOR-ONLY MANAGEMENT JSON API
Route::prefix('admin')->middleware(['web', 'workspace', 'administrator'])->group(function () {
    Route::get('/accounts', [AdminController::class, 'manageAccounts']);
    Route::post('/accounts', [AdminController::class, 'storeAccount']);
    Route::post('/stations', [AdminController::class, 'storeStation']);

    // Static/action paths BEFORE wildcard parameter routes
    Route::put('/stations/bulk-update', [AdminController::class, 'bulkUpdateStations']);
    Route::put('/stations/settings', [AdminController::class, 'updateStationSettings']);

    // Parameterized Station Routes
    Route::get('/stations/{stationId}/master-list/items', [AdminController::class, 'getMasterListItems']);
    Route::delete('/stations/{stationId}/master-list/clear', [AdminController::class, 'clearMasterList']);
    Route::post('/stations/{stationId}/save-batch', [AdminController::class, 'saveAndArchiveBatch']);
    Route::post('/stations/{stationId}/notes', [AdminController::class, 'saveManifestNote']);

    Route::put('/stations/{id}', [AdminController::class, 'updateStation']);
    Route::delete('/stations/{id}', [AdminController::class, 'destroyStation']);

    Route::post('/stations/{stationId}/master-list', [AdminController::class, 'uploadMasterList']);
    Route::post('/stations/{stationId}/publish-audit', [AdminController::class, 'publishAuditLog']);

    Route::post('/stations/{stationId}/sms-reminders', [AdminController::class, 'processCustomerSmsReminders']);
    Route::post('/returns/{returnedPackageId}/pickup', [AdminController::class, 'createReturnPickup']);
    Route::post('/returns/pickups/{pickupId}/verify-otp', [AdminController::class, 'verifyReturnOtp']);
    Route::post('/returns/pickups/{pickupId}/resend-otp', [AdminController::class, 'resendReturnOtp']);
});

// 5. UTILITY & USER CONTEXT API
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
    Route::get('/templates', [SmsCampaignApiController::class, 'templates']);
    Route::post('/templates', [SmsCampaignApiController::class, 'storeTemplate']);
    Route::match(['put', 'patch'], '/templates/{template}', [SmsCampaignApiController::class, 'updateTemplate']);
    Route::delete('/templates/{template}', [SmsCampaignApiController::class, 'destroyTemplate']);

    Route::post('/campaigns/{campaign}/masterlist', [SmsCampaignApiController::class, 'uploadMasterlist']);
    Route::post('/campaigns/{campaign}/send', [SmsCampaignApiController::class, 'sendBatches']);
    Route::post('/campaigns/{campaign}/retry-failed', [SmsCampaignApiController::class, 'retryFailed']);
    Route::get('/campaigns/{campaign}/audit', [SmsCampaignApiController::class, 'audit']);
    Route::get('/campaigns/{campaign}/contacts', [SmsCampaignApiController::class, 'contacts']);
    Route::delete('/campaigns/{campaign}/contacts/{contact}', [SmsCampaignApiController::class, 'destroyContact']);
    Route::post('/campaigns/{campaign}/reset', [SmsCampaignApiController::class, 'resetMasterlist']);
});

Route::post('/sms/webhooks/dlr', [SmsCampaignApiController::class, 'deliveryReportWebhook']);

// 6. TELEMETRY & RETURNS OPERATIONS API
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