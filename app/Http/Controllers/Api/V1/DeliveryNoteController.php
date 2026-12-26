<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\DeliveryNote;
use App\Models\Station;
use App\Models\User;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

class DeliveryNoteController extends Controller
{
    /**
     * Resolve the station ID scope for non-privileged accounts.
     */
    private function stationScopeId(Request $request): ?int
    {
        $account = $request->user();
        if (! $account || in_array($account->role, ['admin', 'superadmin'], true)) {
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

    /**
     * Ensure the current operator can access the target station.
     */
    private function authorizeStationAccess(Request $request, int $targetStationId): void
    {
        $scopedStationId = $this->stationScopeId($request);
        abort_if(
            $scopedStationId !== null && $targetStationId !== $scopedStationId,
            403,
            'You are not authorized to access delivery notes for this station.'
        );
    }

    /**
     * Scan a file on disk using ClamAV before storing it.
     *
     * @return array{clean: bool, message: string}
     */
    private function scanFileWithClamAv(string $filePath): array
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

    /**
     * Normalize the stored relative path on the public disk.
     */
    private function normalizeDiskPath(?string $rawPath): string
    {
        $cleanPath = ltrim((string) $rawPath, '/');
        if (Str::startsWith($cleanPath, 'public/')) {
            $cleanPath = Str::after($cleanPath, 'public/');
        }
        if (Str::startsWith($cleanPath, 'storage/')) {
            $cleanPath = Str::after($cleanPath, 'storage/');
        }

        return $cleanPath;
    }

    /**
     * Resolve the public filesystem adapter for static analyzers.
     */
    private function publicDisk(): FilesystemAdapter
    {
        /** @var FilesystemAdapter $disk */
        $disk = Storage::disk('public');

        return $disk;
    }

    /**
     * Web view for Delivery Notes & Waybills.
     */
    public function view(Request $request): View
    {
        $stationId = $this->stationScopeId($request);
        $stations = $stationId === null
            ? Station::query()->get()
            : Station::query()->whereKey($stationId)->get();

        $deliveryNotesQuery = DeliveryNote::with('station')->latest();
        if ($stationId !== null) {
            $deliveryNotesQuery->where('station_id', $stationId);
        }
        $deliveryNotes = $deliveryNotesQuery->get();

        return view('admin.delivery_notes', compact('deliveryNotes', 'stations') + [
            'assignedStationId' => $stationId,
        ]);
    }

    /**
     * API v1: List delivery notes.
     */
    public function index(Request $request): JsonResponse
    {
        $stationId = $this->stationScopeId($request);
        $disk = $this->publicDisk();

        $notes = DeliveryNote::with('station')
            ->when($stationId !== null, fn ($q) => $q->where('station_id', $stationId))
            ->when($request->filled('station_id') && $stationId === null, fn ($q) => $q->where('station_id', (int) $request->input('station_id')))
            ->when($request->filled('type') && in_array($request->input('type'), ['forward', 'reverse'], true), fn ($q) => $q->where('type', $request->input('type')))
            ->latest()
            ->get()
            ->map(function (DeliveryNote $note) use ($disk): array {
                $cleanPath = $this->normalizeDiskPath($note->file_path);
                $exists = $cleanPath !== '' && $disk->exists($cleanPath);

                return [
                    'id' => $note->hashed_id,
                    'hashed_id' => $note->hashed_id,
                    'station_id' => $note->station_id,
                    'station_identifier' => $note->station?->unique_identifier ?? 'N/A',
                    'type' => $note->type,
                    'original_filename' => $note->original_filename,
                    'file_path' => $cleanPath,
                    'file_url' => $exists ? $disk->url($cleanPath) : null,
                    'file_exists' => $exists,
                    'created_at' => $note->created_at?->toIso8601String(),
                ];
            });

        return response()->json([
            'success' => true,
            'data' => $notes,
            'total' => $notes->count(),
        ]);
    }

    /**
     * Store a new delivery note (supports both API v1 JSON and web form requests).
     */
    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $stationId = $this->stationScopeId($request);
        if ($stationId !== null) {
            $request->merge(['station_id' => $stationId]);
        }

        $validated = $request->validate([
            'station_id' => ['required', 'exists:stations,id'],
            'type' => ['required', 'in:forward,reverse'],
            'delivery_note' => ['required', 'file', 'mimes:pdf,png,jpg,jpeg', 'max:5120'],
        ]);

        $file = $request->file('delivery_note');
        $scanResult = $this->scanFileWithClamAv($file->getRealPath());
        if (! $scanResult['clean']) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'success' => false,
                    'message' => $scanResult['message'],
                    'errors' => ['delivery_note' => [$scanResult['message']]],
                ], 422);
            }

            return back()->withErrors(['delivery_note' => $scanResult['message']]);
        }

        $originalName = $file->getClientOriginalName();
        $ext = strtolower($file->getClientOriginalExtension() ?: 'bin');
        $safeBaseName = (string) Str::uuid();
        $storedPath = "delivery_notes/{$safeBaseName}.{$ext}";

        $disk = $this->publicDisk();
        $disk->put($storedPath, file_get_contents($file->getRealPath()));

        $deliveryNote = DeliveryNote::create([
            'station_id' => (int) $validated['station_id'],
            'type' => $validated['type'],
            'original_filename' => $originalName,
            'file_path' => $storedPath,
        ]);

        if ($request->expectsJson() || $request->is('api/*')) {
            $deliveryNote->load('station');

            return response()->json([
                'success' => true,
                'message' => 'Delivery note/waybill uploaded successfully.',
                'data' => [
                    'id' => $deliveryNote->hashed_id,
                    'hashed_id' => $deliveryNote->hashed_id,
                    'station_id' => $deliveryNote->station_id,
                    'station_identifier' => $deliveryNote->station?->unique_identifier ?? 'N/A',
                    'type' => $deliveryNote->type,
                    'original_filename' => $deliveryNote->original_filename,
                    'file_path' => $storedPath,
                    'file_url' => $disk->url($storedPath),
                    'created_at' => $deliveryNote->created_at?->toIso8601String(),
                ],
            ], 201);
        }

        return back()->with('success', 'Delivery note/waybill uploaded successfully.');
    }

    /**
     * Soft-delete a delivery note while keeping its file intact for restore.
     * RecordsDeletions logs the soft deletion; physical cleanup only happens on forceDelete().
     */
    public function destroy(Request $request, DeliveryNote $deliveryNote): JsonResponse|RedirectResponse
    {
        $this->authorizeStationAccess($request, (int) $deliveryNote->station_id);

        $deletedHashId = $deliveryNote->hashed_id;
        $filename = $deliveryNote->original_filename;

        $deliveryNote->delete();

        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json([
                'success' => true,
                'message' => "Delivery note \"{$filename}\" moved to deleted records.",
                'deleted_id' => $deletedHashId,
            ]);
        }

        return back()->with('success', "Delivery note \"{$filename}\" moved to deleted records.");
    }
}