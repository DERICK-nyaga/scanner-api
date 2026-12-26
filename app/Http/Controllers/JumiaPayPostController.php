<?php

namespace App\Http\Controllers;

use App\Models\JumiaPayPostPackage;
use App\Models\Station;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

class JumiaPayPostController extends Controller
{
    /**
     * Fetch official station names from the stations table.
     */
    private function getStationNames(): array
    {
        if (!Schema::hasTable('stations')) {
            return [];
        }

        if (!Schema::hasColumn('stations', 'name')) {
            return [];
        }

        return Station::query()
            ->whereNotNull('name')
            ->where('name', '!=', '')
            ->orderBy('name')
            ->pluck('name')
            ->map(fn ($name) => trim((string) $name))
            ->unique()
            ->values()
            ->all();
    }

    private function normalizeStationText(string $text): string
    {
        $lower = mb_strtolower(trim($text));
        $lower = preg_replace('/\s*[•|]\s*/u', ' ', $lower) ?? $lower;
        $lower = preg_replace('/[^a-z0-9]+/u', ' ', $lower) ?? $lower;
        return trim(preg_replace('/\s+/u', ' ', $lower) ?? $lower);
    }

    /**
     * Match a Hub/Status string against official stations from the stations table.
     */
    private function matchStationFromCatalog(string $text, array $catalog): string
    {
        $hay = $this->normalizeStationText($text);
        if ($hay === '' || empty($catalog)) {
            return '';
        }

        $sorted = $catalog;
        usort($sorted, fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a));

        foreach ($sorted as $stationName) {
            $needle = $this->normalizeStationText((string) $stationName);
            if ($needle !== '' && mb_strpos($hay, $needle) !== false) {
                return (string) $stationName;
            }
        }

        return '';
    }

    /**
     * Determine whether a package's Hub / Status matches the selected station filter.
     */
    private function stationMatchesHub(string $hubStatus, string $stationFilter, array $catalog): bool
    {
        $filterNorm = $this->normalizeStationText($stationFilter);
        if ($filterNorm === '') {
            return true;
        }

        $hubNorm = $this->normalizeStationText($hubStatus);
        if ($hubNorm === '') {
            return false;
        }

        if (mb_strpos($hubNorm, $filterNorm) !== false || mb_strpos($filterNorm, $hubNorm) !== false) {
            return true;
        }

        $matchedCatalog = $this->matchStationFromCatalog($hubStatus, $catalog);
        if ($matchedCatalog !== '' && $this->normalizeStationText($matchedCatalog) === $filterNorm) {
            return true;
        }

        // Handle optional "station " prefix differences
        $filterWithoutPrefix = preg_replace('/^station\s+/u', '', $filterNorm) ?? $filterNorm;
        $hubWithoutPrefix    = preg_replace('/^station\s+/u', '', $hubNorm) ?? $hubNorm;

        return $filterWithoutPrefix !== '' && (
            mb_strpos($hubWithoutPrefix, $filterWithoutPrefix) !== false ||
            mb_strpos($filterWithoutPrefix, $hubWithoutPrefix) !== false
        );
    }

    private function resolveStation(string $hubStatus, ?string $fallbackStation, array $catalog): array
    {
        $trimmed = trim($hubStatus);
        $matched = $this->matchStationFromCatalog($trimmed, $catalog);

        if ($matched !== '') {
            return [
                'station'    => $matched,
                'hub_status' => $trimmed !== '' ? $trimmed : $matched,
            ];
        }

        $fallback = trim((string) $fallbackStation);
        if ($fallback !== '') {
            $parts = preg_split('/\s*[•|]\s*/u', $trimmed, 2);
            $statusPart = trim($parts[1] ?? ($trimmed !== '' ? $trimmed : ''));
            return [
                'station'    => $fallback,
                'hub_status' => $statusPart !== '' ? "{$fallback} • {$statusPart}" : $fallback,
            ];
        }

        $parts = preg_split('/\s*[•|]\s*/u', $trimmed);
        return [
            'station'    => trim($parts[0] ?? ''),
            'hub_status' => $trimmed,
        ];
    }

    public function index()
    {
        $stations = $this->getStationNames();

        return view('jumiapaypost.index', compact('stations'));
    }

    /**
     * Detect actual columns on jumiapay_post_packages so queries never throw 1054 Unknown Column.
     */
    private function resolveTableColumns(): array
    {
        $table = (new JumiaPayPostPackage())->getTable();
        $cols = Schema::hasTable($table) ? Schema::getColumnListing($table) : [];

        $pick = function (array $candidates) use ($cols): ?string {
            foreach ($candidates as $c) {
                if (in_array($c, $cols, true)) {
                    return $c;
                }
            }
            return null;
        };

        return [
            'exists'      => !empty($cols),
            'cols'        => $cols,
            'tracking'    => $pick(['tracking_number', 'tracking', 'airway_bill_number', 'order_number']),
            'customer'    => $pick(['customer_name', 'client_name', 'customer']),
            'payment'     => $pick(['payment_method', 'service_code_description', 'payment']),
            'hub'         => $pick(['hub_status', 'hub', 'status']),
            'date'        => $pick(['received_date', 'receive_date', 'package_date', 'created_at']),
            'aging'       => $pick(['explicit_aging', 'aging']),
            'notes'       => $pick(['notes', 'remark', 'comment']),
            'jpp'         => $pick(['is_jumiapaypost']),
            'matched'     => $pick(['is_matched']),
            'keyword'     => $pick(['detected_keyword']),
            'id_num'      => $pick(['detected_id_number']),
            'sent'        => $pick(['report_sent']),
            'sent_at'     => $pick(['last_reported_at']),
            'archived_at' => $pick(['archived_at']),
            'batch'       => $pick(['archive_batch']),
        ];
    }

    private function extractStation(string $hubStatus): string
    {
        $trimmed = trim($hubStatus);
        if ($trimmed === '') {
            return '';
        }
        $parts = preg_split('/\s*[•|]\s*/u', $trimmed);
        return trim($parts[0] ?? $trimmed);
    }

    private function serializePackage(JumiaPayPostPackage $pkg, array $map, array $catalog = []): array
    {
        $tracking = $map['tracking'] ? (string) ($pkg->{$map['tracking']} ?? 'N/A') : 'N/A';
        $customer = $map['customer'] ? (string) ($pkg->{$map['customer']} ?? 'N/A') : 'N/A';
        $payment  = $map['payment'] ? (string) ($pkg->{$map['payment']} ?? '') : '';
        $hub      = $map['hub'] ? (string) ($pkg->{$map['hub']} ?? '') : '';
        $notes    = $map['notes'] ? (string) ($pkg->{$map['notes']} ?? '') : '';
        $station  = $this->matchStationFromCatalog($hub, $catalog) ?: $this->extractStation($hub);

        $rawDate = $map['date'] ? ($pkg->{$map['date']} ?? null) : null;
        if ($rawDate instanceof Carbon) {
            $receivedDate = $rawDate->toDateString();
        } elseif (!empty($rawDate)) {
            $receivedDate = substr((string) $rawDate, 0, 10);
        } else {
            $receivedDate = null;
        }

        $explicitAging = ($map['aging'] && $pkg->{$map['aging']} !== null && $pkg->{$map['aging']} !== '')
            ? max(0, (int) $pkg->{$map['aging']})
            : null;

        $ageDays = $explicitAging !== null
            ? $explicitAging
            : ($receivedDate ? max(0, (int) Carbon::parse($receivedDate)->diffInDays(now(), false)) : 0);

        $isAging = $ageDays >= 7;

        preg_match('/(?:^|[^a-z])(pkd|picked|paid|pd)(?:[^a-z]|$)/i', $notes, $kwMatch);
        preg_match('/\b([A-Z]{1,2}\d{6,9}|\d{7,9})\b/i', $notes, $idMatch);

        $keyword = $map['keyword'] && !empty($pkg->{$map['keyword']})
            ? strtoupper((string) $pkg->{$map['keyword']})
            : (isset($kwMatch[1]) ? strtoupper($kwMatch[1]) : null);

        $idNumber = $map['id_num'] && !empty($pkg->{$map['id_num']})
            ? strtoupper((string) $pkg->{$map['id_num']})
            : (isset($idMatch[0]) ? strtoupper($idMatch[0]) : null);

        $isMatched = $map['matched'] && $pkg->{$map['matched']} !== null
            ? (bool) $pkg->{$map['matched']}
            : (bool) ($keyword || $idNumber);

        $haystack = trim("{$payment} {$hub} {$notes}");
        $isJpp = $map['jpp'] && $pkg->{$map['jpp']} !== null
            ? (bool) $pkg->{$map['jpp']}
            : (bool) preg_match('/jumia\s*pay\s*post|jumiapay/i', $haystack);

        $reportSent = $map['sent'] ? (bool) ($pkg->{$map['sent']} ?? false) : false;

        return [
            'id'                 => $pkg->id,
            'tracking_number'    => $tracking,
            'customer_name'      => $customer !== '' ? $customer : 'N/A',
            'payment_method'     => $payment,
            'hub_status'         => $hub,
            'station'            => $station,
            'received_date'      => $receivedDate,
            'explicit_aging'     => $explicitAging,
            'age_days'           => $ageDays,
            'notes'              => $notes,
            'detected_keyword'   => $keyword,
            'detected_id_number' => $idNumber,
            'is_jumiapaypost'    => $isJpp,
            'is_matched'         => $isMatched,
            'is_aging'           => $isAging,
            'report_sent'        => $reportSent,
            'last_reported_at'   => $map['sent_at'] ? ($pkg->{$map['sent_at']} ?? null) : null,
            'archived_at'        => $map['archived_at'] && !empty($pkg->{$map['archived_at']})
                ? (string) $pkg->{$map['archived_at']}
                : null,
            'archive_batch'      => $map['batch'] ? (string) ($pkg->{$map['batch']} ?? '') : '',
        ];
    }

    public function list(Request $request): JsonResponse
    {
        $map = $this->resolveTableColumns();
        $stations = $this->getStationNames();

        if (!$map['exists'] || !$map['tracking']) {
            return response()->json([
                'status'   => 'ok',
                'packages' => [],
                'stations' => $stations,
                'batches'  => [],
                'stats'    => ['total' => 0, 'matched' => 0, 'aging' => 0, 'jumiapay' => 0],
            ]);
        }

        $showArchived  = $request->boolean('archived', false);
        $batchFilter   = trim((string) $request->query('batch', ''));
        $stationFilter = trim((string) $request->query('station', ''));
        $tabFilter     = trim((string) $request->query('filter', ''));
        $jppOnly       = $request->boolean('jpp_only', false);
        $searchFilter  = mb_strtolower(trim((string) $request->query('search', '')));

        $query = JumiaPayPostPackage::query();

        if ($map['archived_at']) {
            if ($showArchived) {
                $query->whereNotNull($map['archived_at']);
                if ($batchFilter !== '' && $map['batch']) {
                    $query->where($map['batch'], $batchFilter);
                }
            } else {
                $query->whereNull($map['archived_at']);
            }
        }

        // Pre-filter in SQL on Hub / Status when a station is selected
        if ($stationFilter !== '' && $map['hub']) {
            $tokens = array_values(array_filter(
                explode(' ', $this->normalizeStationText($stationFilter)),
                fn ($t) => $t !== '' && $t !== 'station'
            ));
            if (!empty($tokens)) {
                $query->where(function ($q) use ($map, $tokens) {
                    foreach ($tokens as $token) {
                        $q->where($map['hub'], 'LIKE', '%' . $token . '%');
                    }
                });
            }
        }

        if ($map['date']) {
            $query->orderByDesc($map['date']);
        }

        $stationRows = $query->get()
            ->map(fn ($pkg) => $this->serializePackage($pkg, $map, $stations))
            ->filter(fn (array $item) => $stationFilter === '' || $this->stationMatchesHub($item['hub_status'], $stationFilter, $stations))
            ->values();

        $scopedForStats = $jppOnly
            ? $stationRows->filter(fn (array $item) => $item['is_jumiapaypost'])->values()
            : $stationRows;

        $stats = [
            'total'    => $scopedForStats->count(),
            'matched'  => $scopedForStats->filter(fn (array $item) => $item['is_matched'])->count(),
            'aging'    => $scopedForStats->filter(fn (array $item) => $item['is_aging'])->count(),
            'jumiapay' => $stationRows->filter(fn (array $item) => $item['is_jumiapaypost'])->count(),
        ];

        $packages = $scopedForStats->filter(function (array $item) use ($tabFilter, $searchFilter) {
            if ($tabFilter === 'matched' && !$item['is_matched']) return false;
            if ($tabFilter === 'aging' && !$item['is_aging']) return false;
            if ($tabFilter === 'jumiapay' && !$item['is_jumiapaypost']) return false;

            if ($searchFilter === '') return true;

            return mb_strpos(mb_strtolower($item['tracking_number']), $searchFilter) !== false
                || mb_strpos(mb_strtolower($item['customer_name']), $searchFilter) !== false
                || mb_strpos(mb_strtolower($item['payment_method']), $searchFilter) !== false
                || mb_strpos(mb_strtolower($item['hub_status']), $searchFilter) !== false
                || mb_strpos(mb_strtolower($item['station']), $searchFilter) !== false
                || mb_strpos(mb_strtolower($item['notes']), $searchFilter) !== false;
        })->values();

        $batches = [];
        if ($map['archived_at'] && $map['batch']) {
            $batches = JumiaPayPostPackage::query()
                ->whereNotNull($map['archived_at'])
                ->whereNotNull($map['batch'])
                ->select($map['batch'])
                ->distinct()
                ->orderByDesc($map['batch'])
                ->pluck($map['batch'])
                ->values()
                ->all();
        }

        return response()->json([
            'status'   => 'ok',
            'packages' => $packages,
            'stations' => $stations,
            'batches'  => $batches,
            'stats'    => $stats,
        ]);
    }

    public function archive(Request $request): JsonResponse
    {
        $map = $this->resolveTableColumns();
        if (!$map['exists'] || !$map['archived_at']) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Archive columns are missing. Run php artisan migrate --force first.',
            ], 422);
        }

        $stationFilter = trim((string) $request->input('station', ''));
        $batchName     = trim((string) $request->input('batch_name', ''));

        if ($batchName === '') {
            $slug = $stationFilter !== ''
                ? preg_replace('/[^A-Za-z0-9_-]+/', '_', $stationFilter) . '_'
                : '';
            $batchName = 'Archive_' . $slug . now()->format('Y-m-d_H-i-s');
        }

        $update = [$map['archived_at'] => now()];
        if ($map['batch']) {
            $update[$map['batch']] = $batchName;
        }

        $query = JumiaPayPostPackage::query()->whereNull($map['archived_at']);

        if ($stationFilter !== '') {
            $stations = $this->getStationNames();
            $matchingIds = $query->get()
                ->filter(function ($pkg) use ($map, $stationFilter, $stations) {
                    $hubStatus = $map['hub'] ? (string) ($pkg->{$map['hub']} ?? '') : '';
                    return $this->stationMatchesHub($hubStatus, $stationFilter, $stations);
                })
                ->pluck('id')
                ->all();

            if (empty($matchingIds)) {
                return response()->json([
                    'status'  => 'error',
                    'message' => "No active packages found for station \"{$stationFilter}\" to archive.",
                ], 422);
            }

            $affected = JumiaPayPostPackage::query()
                ->whereIn('id', $matchingIds)
                ->update($update);

            return response()->json([
                'status'   => 'ok',
                'archived' => $affected,
                'station'  => $stationFilter,
                'batch'    => $batchName,
                'message'  => "Archived {$affected} packages for station \"{$stationFilter}\" into batch \"{$batchName}\".",
            ]);
        }

        $affected = $query->update($update);

        return response()->json([
            'status'   => 'ok',
            'archived' => $affected,
            'station'  => null,
            'batch'    => $batchName,
            'message'  => "Archived {$affected} packages (all stations) into batch \"{$batchName}\". Active view is now clean.",
        ]);
    }

    public function restore(Request $request): JsonResponse
    {
        $map = $this->resolveTableColumns();
        if (!$map['exists'] || !$map['archived_at']) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Archive columns are missing.',
            ], 422);
        }

        $batch = trim((string) $request->input('batch', ''));

        $query = JumiaPayPostPackage::query()->whereNotNull($map['archived_at']);
        if ($batch !== '' && $map['batch']) {
            $query->where($map['batch'], $batch);
        }

        $update = [$map['archived_at'] => null];
        if ($map['batch']) {
            $update[$map['batch']] = null;
        }

        $restored = $query->update($update);

        return response()->json([
            'status'   => 'ok',
            'restored' => $restored,
            'message'  => "Restored {$restored} packages back to active workspace.",
        ]);
    }

    public function reportData(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'type'       => ['required', 'in:matched,aging,jumiapay'],
            'jpp_only'   => ['nullable', 'boolean'],
            'notes_only' => ['nullable', 'boolean'],
            'station'    => ['nullable', 'string', 'max:150'],
            'archived'   => ['nullable', 'boolean'],
            'batch'      => ['nullable', 'string', 'max:100'],
        ]);

        $map = $this->resolveTableColumns();
        $stations = $this->getStationNames();

        if (!$map['exists'] || !$map['tracking']) {
            return response()->json(['status' => 'ok', 'count' => 0, 'packages' => []]);
        }

        $stationFilter = trim((string) ($validated['station'] ?? ''));
        $showArchived  = !empty($validated['archived']);
        $batchFilter   = trim((string) ($validated['batch'] ?? ''));

        $query = JumiaPayPostPackage::query();

        if ($map['archived_at']) {
            if ($showArchived) {
                $query->whereNotNull($map['archived_at']);
                if ($batchFilter !== '' && $map['batch']) {
                    $query->where($map['batch'], $batchFilter);
                }
            } else {
                $query->whereNull($map['archived_at']);
            }
        }

        if ($map['date']) {
            $query->orderByDesc($map['date']);
        }

        $packages = $query->get()
            ->map(fn ($pkg) => $this->serializePackage($pkg, $map, $stations))
            ->filter(function (array $item) use ($validated, $stationFilter, $stations) {
                if ($stationFilter !== '' && !$this->stationMatchesHub($item['hub_status'], $stationFilter, $stations)) {
                    return false;
                }
                if (!empty($validated['jpp_only']) && !$item['is_jumiapaypost']) {
                    return false;
                }
                if ($validated['type'] === 'jumiapay') {
                    return $item['is_jumiapaypost'];
                }
                if ($validated['type'] === 'aging') {
                    return $item['is_aging'];
                }
                if (!empty($validated['jpp_only']) && empty($validated['notes_only'])) {
                    return true;
                }
                return $item['is_matched'];
            })
            ->values();

        return response()->json([
            'status'   => 'ok',
            'count'    => $packages->count(),
            'packages' => $packages,
        ]);
    }

    public function uploadMasterlist(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'upload_station'             => ['nullable', 'string', 'max:150'],
            'packages'                   => ['required', 'array', 'min:1'],
            'packages.*.tracking_number' => ['required', 'string', 'max:255'],
            'packages.*.customer_name'   => ['nullable', 'string', 'max:255'],
            'packages.*.payment_method'  => ['nullable', 'string', 'max:255'],
            'packages.*.hub_status'      => ['nullable', 'string', 'max:255'],
            'packages.*.station'         => ['nullable', 'string', 'max:255'],
            'packages.*.received_date'   => ['nullable', 'string'],
            'packages.*.explicit_aging'  => ['nullable', 'integer'],
            'packages.*.notes'           => ['nullable', 'string'],
            'packages.*.is_jumiapaypost' => ['nullable', 'boolean'],
        ]);

        $map = $this->resolveTableColumns();
        $stations = $this->getStationNames();
        $uploadStation = trim((string) ($validated['upload_station'] ?? ''));

        if (!$map['exists'] || !$map['tracking']) {
            return response()->json([
                'status'   => 'skipped',
                'message'  => 'Database table columns differ; kept in active session.',
                'packages' => [],
                'stations' => $stations,
            ]);
        }

        $allowedCols = array_flip($map['cols']);
        $count = 0;

        try {
            DB::transaction(function () use ($validated, $map, $allowedCols, $stations, $uploadStation, &$count) {
                foreach ($validated['packages'] as $row) {
                    $parsedDate = null;
                    if (!empty($row['received_date'])) {
                        try {
                            $parsedDate = Carbon::parse((string) $row['received_date'])->toDateString();
                        } catch (\Throwable $e) {
                            $parsedDate = null;
                        }
                    }

                    $notes = (string) ($row['notes'] ?? '');
                    $payment = (string) ($row['payment_method'] ?? '');
                    $rawHub = (string) ($row['hub_status'] ?? '');
                    $rowFallbackStation = trim((string) ($row['station'] ?? '')) ?: $uploadStation;
                    $resolved = $this->resolveStation($rawHub, $rowFallbackStation, $stations);
                    $hub = mb_substr((string) ($resolved['hub_status'] ?? ''), 0, 255);

                    $isJpp = array_key_exists('is_jumiapaypost', $row)
                        ? (bool) $row['is_jumiapaypost']
                        : (bool) preg_match('/jumia\s*pay\s*post|jumiapay/i', "{$payment} {$hub} {$notes}");

                    $attributes = [];
                    if ($map['customer']) $attributes[$map['customer']] = mb_substr((string) ($row['customer_name'] ?? 'N/A'), 0, 255);
                    if ($map['payment'])  $attributes[$map['payment']]  = mb_substr($payment, 0, 255);
                    if ($map['hub'])      $attributes[$map['hub']]      = $hub;
                    if ($map['date'] && $map['date'] !== 'created_at') {
                        $attributes[$map['date']] = $parsedDate;
                    }
                    if ($map['aging']) {
                        $attributes[$map['aging']] = $row['explicit_aging'] ?? null;
                    }
                    if ($map['notes'])       $attributes[$map['notes']]       = $notes;
                    if ($map['jpp'])         $attributes[$map['jpp']]         = $isJpp;
                    if ($map['archived_at']) $attributes[$map['archived_at']] = null;
                    if ($map['batch'])       $attributes[$map['batch']]       = null;

                    // Strictly drop any key not present in jumiapay_post_packages
                    $attributes = array_intersect_key($attributes, $allowedCols);

                    JumiaPayPostPackage::query()->updateOrCreate(
                        [$map['tracking'] => mb_substr(trim((string) $row['tracking_number']), 0, 255)],
                        $attributes
                    );

                    $count++;
                }
            });
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'status'  => 'error',
                'message' => 'Upload sync failed: ' . $e->getMessage(),
            ], 500);
        }

        $query = JumiaPayPostPackage::query();
        if ($map['archived_at']) {
            $query->whereNull($map['archived_at']);
        }
        if ($map['date']) {
            $query->orderByDesc($map['date']);
        }

        $packages = $query->get()->map(fn ($pkg) => $this->serializePackage($pkg, $map, $stations))->values();

        return response()->json([
            'status'   => 'ok',
            'message'  => "{$count} packages synced to database.",
            'packages' => $packages,
            'stations' => $stations,
        ]);
    }

    public function sendReport(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'recipient_email' => ['required', 'email'],
            'cc_emails'       => ['nullable', 'string'],
            'type'            => ['required', 'in:matched,aging,jumiapay'],
            'jpp_only'        => ['nullable', 'boolean'],
            'notes_only'      => ['nullable', 'boolean'],
            'station'         => ['nullable', 'string', 'max:150'],
            'report_body'     => ['nullable', 'string'],
            'tracking_ids'    => ['nullable', 'array'],
            'packages'        => ['nullable', 'array'],
        ]);

        $map = $this->resolveTableColumns();
        $stations = $this->getStationNames();
        $stationFilter = trim((string) ($validated['station'] ?? ''));
        $packages = collect();

        if (!empty($validated['packages'])) {
            $packages = collect($validated['packages'])->map(function ($item) use ($stations) {
                $hubStatus = $item['hubStatus'] ?? $item['hub_status'] ?? '';
                return (object) [
                    'tracking_number'    => $item['tracking'] ?? $item['tracking_number'] ?? 'N/A',
                    'customer_name'      => $item['customer'] ?? $item['customer_name'] ?? 'N/A',
                    'payment_method'     => $item['paymentMethod'] ?? $item['payment_method'] ?? '',
                    'hub_status'         => $hubStatus,
                    'station'            => $item['station'] ?? ($this->matchStationFromCatalog($hubStatus, $stations) ?: $this->extractStation($hubStatus)),
                    'received_date_text' => $item['date'] ?? $item['received_date'] ?? 'Unknown',
                    'age_days'           => (int) ($item['ageDays'] ?? $item['age_days'] ?? 0),
                    'notes'              => $item['notes'] ?? '',
                    'is_jumiapaypost'    => (bool) ($item['isJumiaPayPost'] ?? $item['is_jumiapaypost'] ?? false),
                    'is_aging'           => (bool) ($item['isAging'] ?? $item['is_aging'] ?? false),
                    'flags'              => $item['flags'] ?? [],
                ];
            });

            if ($stationFilter !== '') {
                $packages = $packages->filter(fn ($p) => $this->stationMatchesHub($p->hub_status, $stationFilter, $stations))->values();
            }
        } elseif ($map['exists'] && $map['tracking'] && !empty($validated['tracking_ids'])) {
            $query = JumiaPayPostPackage::whereIn($map['tracking'], $validated['tracking_ids']);
            if ($map['date']) {
                $query->orderByDesc($map['date']);
            }
            $packages = $query->get()
                ->map(fn ($pkg) => (object) $this->serializePackage($pkg, $map, $stations))
                ->when($stationFilter !== '', fn ($col) => $col->filter(fn ($p) => $this->stationMatchesHub($p->hub_status, $stationFilter, $stations))->values());
        }

        if ($packages->isEmpty()) {
            return response()->json([
                'status'  => 'error',
                'message' => 'No package rows matched the selected station and filter.',
            ], 422);
        }

        $stationLabel = $stationFilter !== '' ? " [{$stationFilter}]" : '';
        $scopeText = ($validated['type'] === 'jumiapay' || !empty($validated['jpp_only'])) ? ' [JumiaPay Only]' : '';

        if ($validated['type'] === 'jumiapay') {
            $subject = "JumiaPay Packages Report{$stationLabel} (" . $packages->count() . " Packages) - " . now()->format('Y-m-d');
        } elseif ($validated['type'] === 'matched') {
            $subject = "JumiaPayPost Packages Report{$stationLabel}{$scopeText} (" . $packages->count() . " Packages) - " . now()->format('Y-m-d');
        } else {
            $subject = "JumiaPayPost 7+ Days Aging Report{$stationLabel}{$scopeText} (" . $packages->count() . " Packages) - " . now()->format('Y-m-d');
        }

        $scopeParts = [];
        if ($stationFilter !== '') $scopeParts[] = "Station: {$stationFilter}";
        $scopeParts[] = ($validated['type'] === 'jumiapay' || !empty($validated['jpp_only'])) ? 'JumiaPay / JumiaPayPost Only' : 'All Packages';

        $htmlBody = view('jumiapaypost.emails.report', [
            'subject'   => $subject,
            'scopeText' => implode(' • ', $scopeParts),
            'packages'  => $packages,
        ])->render();

        $ccList = collect(explode(',', (string) ($validated['cc_emails'] ?? '')))
            ->map(fn ($e) => trim($e))
            ->filter(fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL))
            ->values()
            ->all();

        Mail::html($htmlBody, function ($message) use ($validated, $subject, $ccList) {
            $message->to($validated['recipient_email'])
                    ->subject($subject);
            if (!empty($ccList)) {
                $message->cc($ccList);
            }
        });

        if ($map['exists'] && $map['tracking'] && $map['sent'] && !empty($validated['tracking_ids'])) {
            $update = [$map['sent'] => true];
            if ($map['sent_at']) {
                $update[$map['sent_at']] = now();
            }
            JumiaPayPostPackage::whereIn($map['tracking'], $validated['tracking_ids'])->update($update);
        }

        return response()->json([
            'status'  => 'ok',
            'message' => 'Report (' . $packages->count() . ' packages) sent to ' . $validated['recipient_email'],
        ]);
    }
}