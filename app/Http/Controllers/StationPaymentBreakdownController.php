<?php
// processes station invoice payment breakdowns

namespace App\Http\Controllers;

use App\Models\Station;
use App\Models\StationPaymentBreakdown;
use App\Models\StationPaymentContact;
use App\Models\StationPaymentList;
use App\Models\User;
use App\Services\StationPaymentParserService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

class StationPaymentBreakdownController extends Controller
{
    public function page(): View
    {
        return view('stations.payment-breakdowns');
    }

    public function index(Request $request): JsonResponse
    {
        $listsQuery = StationPaymentList::query()
            ->withCount([
                'breakdowns',
                'breakdowns as paid_count' => fn ($q) => $q->where('payment_status', 'paid'),
            ])
            ->withSum('breakdowns as total_grand_sum', 'grand_total')
            ->withSum([
                'breakdowns as paid_grand_sum' => fn ($q) => $q->where('payment_status', 'paid'),
            ], 'grand_total')
            ->orderByDesc('list_month')
            ->orderByDesc('uploaded_at')
            ->orderByDesc('id');

        if ($request->filled('month')) {
            $monthPrefix = trim((string) $request->month);
            if (preg_match('/^\d{4}-\d{2}$/', $monthPrefix)) {
                $listsQuery->where('list_month', 'like', $monthPrefix . '%');
            }
        }

        $lists = $listsQuery->get();

        $activeListId = $request->filled('list_id')
            ? (int) $request->list_id
            : ($lists->first()?->id);

        $activeList = $activeListId ? $lists->firstWhere('id', $activeListId) : null;

        $rows = [];
        $pendingTotal = 0.0;
        $paidTotal = 0.0;

        if ($activeList) {
            $rowsQuery = StationPaymentBreakdown::query()
                ->where('payment_list_id', $activeList->id)
                ->orderBy('node_name')
                ->orderBy('id');

            if ($request->filled('search')) {
                $term = '%' . trim((string) $request->search) . '%';
                $rowsQuery->where(function ($q) use ($term): void {
                    $q->where('node_name', 'like', $term)
                        ->orWhere('phone_number', 'like', $term);
                });
            }

            if ($request->filled('status') && in_array($request->status, ['pending', 'paid'], true)) {
                $rowsQuery->where('payment_status', $request->status);
            }

            $rows = $rowsQuery->get();
            $pendingTotal = (float) StationPaymentBreakdown::query()
                ->where('payment_list_id', $activeList->id)
                ->where('payment_status', 'pending')
                ->sum('grand_total');
            $paidTotal = (float) StationPaymentBreakdown::query()
                ->where('payment_list_id', $activeList->id)
                ->where('payment_status', 'paid')
                ->sum('grand_total');
        }

        return response()->json([
            'lists'          => $lists,
            'active_list'    => $activeList,
            'rows'           => $rows,
            'pending_total'  => round($pendingTotal, 2),
            'paid_total'     => round($paidTotal, 2),
            'contacts_count' => StationPaymentContact::query()->where('is_active', true)->count(),
        ]);
    }

    public function import(Request $request, StationPaymentParserService $parser): JsonResponse
    {
        $validated = $request->validate([
            'file' => [
                'required',
                'file',
                'mimes:csv,txt,xlsx,xls,pdf,jpg,jpeg,png,webp',
                'max:15360',
            ],
        ]);

        $file = $validated['file'];
        $ext = strtolower($file->getClientOriginalExtension() ?: $file->guessExtension() ?: '');

        $sourceType = match ($ext) {
            'csv', 'txt'  => 'csv',
            'xlsx', 'xls' => 'xlsx',
            'pdf'         => 'pdf',
            default       => 'image',
        };

        try {
            $parsedRows = $parser->parseUploadedFile($file, $sourceType);
        } catch (Throwable $e) {
            return response()->json([
                'message' => $e->getMessage() ?: 'Could not parse uploaded file.',
            ], 422);
        }

        if (empty($parsedRows)) {
            return response()->json([
                'message' => 'No station payment rows could be extracted from the file.',
            ], 422);
        }

        $now = now();
        $title = $parser->deriveTitleFromFilename($file->getClientOriginalName());
        $listMonth = $parser->resolveListMonth($title, $now);
        $stationId = $this->resolveStationId($request);

        // Preload permanent contacts keyed by normalized_node_name for instant O(1) matching
        $contactMap = StationPaymentContact::query()
            ->where('is_active', true)
            ->when($stationId !== null, fn ($q) => $q->where(fn ($sub) => $sub->where('station_id', $stationId)->orWhereNull('station_id')))
            ->get()
            ->keyBy('normalized_node_name');

        $matchedCount = 0;

        $list = DB::transaction(function () use ($parsedRows, $sourceType, $stationId, $title, $listMonth, $now, $contactMap, &$matchedCount) {
            $paymentList = StationPaymentList::create([
                'station_id'     => $stationId,
                'title'          => $title,
                'list_month'     => $listMonth,
                'upload_date'    => $now->format('d/m/Y'),
                'uploaded_at'    => $now,
                'source_type'    => $sourceType,
                'status'         => 'pending',
                'hidden_columns' => [],
            ]);

            foreach ($parsedRows as $row) {
                $normName = StationPaymentContact::normalizeNodeName($row['node_name']);
                $matchedContact = $contactMap->get($normName);
                $phone = $row['phone_number'] ?? $matchedContact?->phone_number;

                if ($phone !== null && $phone !== '') {
                    $matchedCount++;
                }

                StationPaymentBreakdown::create([
                    'payment_list_id' => $paymentList->id,
                    'station_id'      => $stationId,
                    'source_type'     => $sourceType,
                    'payment_status'  => 'pending',
                    'phone_number'    => $phone,
                    ...$row,
                ]);
            }

            return $paymentList;
        });

        return response()->json([
            'message' => "Saved \"{$list->title}\" ({$list->upload_date}) with " . count($parsedRows) . " rows ({$matchedCount} matched contacts automatically).",
            'list_id' => $list->id,
            'count'   => count($parsedRows),
        ], 201);
    }

    public function listContacts(Request $request): JsonResponse
    {
        $query = StationPaymentContact::query()
            ->where('is_active', true)
            ->orderBy('node_name');

        if ($request->filled('search')) {
            $term = '%' . trim((string) $request->search) . '%';
            $query->where(function ($q) use ($term): void {
                $q->where('node_name', 'like', $term)
                    ->orWhere('phone_number', 'like', $term)
                    ->orWhere('contact_person', 'like', $term)
                    ->orWhere('region', 'like', $term);
            });
        }

        return response()->json([
            'contacts' => $query->get(),
        ]);
    }

    /**
     * Creates or updates a Station + Contact with all required fields,
     * backfills matching rows, and optionally adds a row to the active payment list.
     */
    public function storeContact(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'node_name'                  => ['required', 'string', 'max:255'],
            'phone_number'               => ['required', 'string', 'max:40'],
            'contact_person'             => ['required', 'string', 'max:120'],
            'payment_method'             => ['required', 'string', 'max:60'],
            'account_reference'          => ['nullable', 'string', 'max:120'],
            'region'                     => ['required', 'string', 'max:100'],
            'notes'                      => ['nullable', 'string', 'max:1000'],
            'add_to_active_list'         => ['sometimes', 'boolean'],
            'list_id'                    => ['nullable', 'integer', 'exists:station_payment_lists,id'],
            'reverse_large'              => ['sometimes', 'numeric'],
            'reverse_medium'             => ['sometimes', 'numeric'],
            'reverse_small'              => ['sometimes', 'numeric'],
            'postpayment_forward_large'  => ['sometimes', 'numeric'],
            'postpayment_forward_medium' => ['sometimes', 'numeric'],
            'postpayment_forward_small'  => ['sometimes', 'numeric'],
            'prepayment_forward_large'   => ['sometimes', 'numeric'],
            'prepayment_forward_medium'  => ['sometimes', 'numeric'],
            'prepayment_forward_small'   => ['sometimes', 'numeric'],
            'grand_total'                => ['sometimes', 'numeric'],
        ]);

        $stationId = $this->resolveStationId($request);
        $nodeName = trim($validated['node_name']);
        $normName = StationPaymentContact::normalizeNodeName($nodeName);
        $phone = trim($validated['phone_number']);

        $contact = DB::transaction(function () use ($validated, $stationId, $nodeName, $normName, $phone) {
            $saved = StationPaymentContact::updateOrCreate(
                [
                    'station_id'           => $stationId,
                    'normalized_node_name' => $normName,
                ],
                [
                    'node_name'         => $nodeName,
                    'phone_number'      => $phone,
                    'contact_person'    => trim($validated['contact_person']),
                    'payment_method'    => trim($validated['payment_method']),
                    'account_reference' => trim((string) ($validated['account_reference'] ?? '')) ?: null,
                    'region'            => trim($validated['region']),
                    'notes'             => trim((string) ($validated['notes'] ?? '')) ?: null,
                    'is_active'         => true,
                ]
            );

            // Instantly backfill any existing breakdown rows matching this station
            $this->backfillBreakdownPhone($normName, $phone);

            // Optionally insert into the currently selected monthly payment list as well
            if (! empty($validated['add_to_active_list']) && ! empty($validated['list_id'])) {
                $revL = (float) ($validated['reverse_large'] ?? 0);
                $revM = (float) ($validated['reverse_medium'] ?? 0);
                $revS = (float) ($validated['reverse_small'] ?? 0);
                $postL = (float) ($validated['postpayment_forward_large'] ?? 0);
                $postM = (float) ($validated['postpayment_forward_medium'] ?? 0);
                $postS = (float) ($validated['postpayment_forward_small'] ?? 0);
                $preL = (float) ($validated['prepayment_forward_large'] ?? 0);
                $preM = (float) ($validated['prepayment_forward_medium'] ?? 0);
                $preS = (float) ($validated['prepayment_forward_small'] ?? 0);
                $sum = round($revL + $revM + $revS + $postL + $postM + $postS + $preL + $preM + $preS, 2);
                $grandTotal = isset($validated['grand_total']) && $validated['grand_total'] !== ''
                    ? (float) $validated['grand_total']
                    : $sum;

                StationPaymentBreakdown::create([
                    'payment_list_id'            => (int) $validated['list_id'],
                    'station_id'                 => $stationId,
                    'node_name'                  => $nodeName,
                    'phone_number'               => $phone,
                    'source_type'                => 'manual',
                    'reverse_large'              => $revL,
                    'reverse_medium'             => $revM,
                    'reverse_small'              => $revS,
                    'postpayment_forward_large'  => $postL,
                    'postpayment_forward_medium' => $postM,
                    'postpayment_forward_small'  => $postS,
                    'prepayment_forward_large'   => $preL,
                    'prepayment_forward_medium'  => $preM,
                    'prepayment_forward_small'   => $preS,
                    'grand_total'                => $grandTotal,
                    'payment_status'             => 'pending',
                ]);

                StationPaymentList::find((int) $validated['list_id'])?->refreshStatus();
            }

            return $saved;
        });

        return response()->json([
            'message' => "Saved station \"{$contact->node_name}\" ({$contact->phone_number}) permanently.",
            'contact' => $contact,
        ], 201);
    }

    /**
     * Permanently imports contacts from a separate .XLSX or .CSV file
     * and immediately backfills matching rows in existing breakdown lists.
     */
    public function importContacts(Request $request, StationPaymentParserService $parser): JsonResponse
    {
        $validated = $request->validate([
            'file' => [
                'required',
                'file',
                'mimes:csv,txt,xlsx,xls',
                'max:15360',
            ],
        ]);

        try {
            $parsedContacts = $parser->parseContactsFile($validated['file']);
        } catch (Throwable $e) {
            return response()->json([
                'message' => $e->getMessage() ?: 'Could not parse uploaded contacts file.',
            ], 422);
        }

        if (empty($parsedContacts)) {
            return response()->json([
                'message' => 'No valid station contacts (Node_Name + Phone Number) found in the file.',
            ], 422);
        }

        $stationId = $this->resolveStationId($request);

        DB::transaction(function () use ($parsedContacts, $stationId): void {
            foreach ($parsedContacts as $item) {
                $normName = StationPaymentContact::normalizeNodeName($item['node_name']);

                StationPaymentContact::updateOrCreate(
                    [
                        'station_id'           => $stationId,
                        'normalized_node_name' => $normName,
                    ],
                    [
                        'node_name'         => $item['node_name'],
                        'phone_number'      => $item['phone_number'],
                        'contact_person'    => $item['contact_person'],
                        'payment_method'    => $item['payment_method'],
                        'account_reference' => $item['account_reference'],
                        'region'            => $item['region'],
                        'notes'             => $item['notes'],
                        'is_active'         => true,
                    ]
                );

                $this->backfillBreakdownPhone($normName, $item['phone_number']);
            }
        });

        return response()->json([
            'message' => 'Saved ' . count($parsedContacts) . ' station contact(s) permanently and synced matching payment rows.',
            'count'   => count($parsedContacts),
        ], 201);
    }

    public function destroyContact(StationPaymentContact $contact): JsonResponse
    {
        $contact->delete();

        return response()->json(['message' => 'Contact removed from directory.']);
    }

    public function updateRow(Request $request, StationPaymentBreakdown $breakdown): JsonResponse
    {
        $validated = $request->validate([
            'node_name'                  => ['sometimes', 'required', 'string', 'max:255'],
            'phone_number'               => ['nullable', 'string', 'max:40'],
            'reverse_large'              => ['sometimes', 'numeric'],
            'reverse_medium'             => ['sometimes', 'numeric'],
            'reverse_small'              => ['sometimes', 'numeric'],
            'postpayment_forward_large'  => ['sometimes', 'numeric'],
            'postpayment_forward_medium' => ['sometimes', 'numeric'],
            'postpayment_forward_small'  => ['sometimes', 'numeric'],
            'prepayment_forward_large'   => ['sometimes', 'numeric'],
            'prepayment_forward_medium'  => ['sometimes', 'numeric'],
            'prepayment_forward_small'   => ['sometimes', 'numeric'],
            'grand_total'                => ['sometimes', 'numeric'],
            'recompute_total'            => ['sometimes', 'boolean'],
        ]);

        if (array_key_exists('phone_number', $validated)) {
            $trimmedPhone = trim((string) ($validated['phone_number'] ?? ''));
            $validated['phone_number'] = $trimmedPhone !== '' ? $trimmedPhone : null;
        }

        $recompute = (bool) ($validated['recompute_total'] ?? false);
        unset($validated['recompute_total']);

        $breakdown->fill($validated);

        if ($recompute && ! array_key_exists('grand_total', $validated)) {
            $breakdown->grand_total = round(
                (float) $breakdown->reverse_large
                + (float) $breakdown->reverse_medium
                + (float) $breakdown->reverse_small
                + (float) $breakdown->postpayment_forward_large
                + (float) $breakdown->postpayment_forward_medium
                + (float) $breakdown->postpayment_forward_small
                + (float) $breakdown->prepayment_forward_large
                + (float) $breakdown->prepayment_forward_medium
                + (float) $breakdown->prepayment_forward_small,
                2
            );
        }

        $breakdown->save();
        $breakdown->paymentList?->refreshStatus();

        // Automatically remember edited phone number in permanent contact directory
        if (! empty($breakdown->phone_number)) {
            $normName = StationPaymentContact::normalizeNodeName($breakdown->node_name);
            StationPaymentContact::updateOrCreate(
                [
                    'station_id'           => $breakdown->station_id,
                    'normalized_node_name' => $normName,
                ],
                [
                    'node_name'    => $breakdown->node_name,
                    'phone_number' => $breakdown->phone_number,
                    'is_active'    => true,
                ]
            );
        }

        return response()->json([
            'message' => 'Row updated.',
            'row'     => $breakdown->fresh(),
        ]);
    }

    public function markRowsPaid(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'ids'          => ['required', 'array', 'min:1'],
            'ids.*'        => ['integer', 'exists:station_payment_breakdowns,id'],
            'status'       => ['sometimes', Rule::in(['paid', 'pending'])],
            'paid_by_name' => ['nullable', 'string', 'max:120'],
        ]);

        $targetStatus = $validated['status'] ?? 'paid';
        $actor = $request->user();
        $paidBy = trim((string) ($validated['paid_by_name'] ?? ''))
            ?: ($actor?->name ?? $actor?->email ?? 'Station Operator');

        $rows = StationPaymentBreakdown::query()->whereIn('id', $validated['ids'])->get();
        $affectedListIds = $rows->pluck('payment_list_id')->filter()->unique();

        DB::transaction(function () use ($rows, $targetStatus, $paidBy): void {
            foreach ($rows as $row) {
                $row->update([
                    'payment_status' => $targetStatus,
                    'paid_at'        => $targetStatus === 'paid' ? now() : null,
                    'paid_by'        => $targetStatus === 'paid' ? $paidBy : null,
                ]);
            }
        });

        foreach ($affectedListIds as $listId) {
            StationPaymentList::find($listId)?->refreshStatus();
        }

        return response()->json([
            'message' => count($rows) . " row(s) marked as {$targetStatus}.",
            'count'   => count($rows),
        ]);
    }

    public function updateListColumns(Request $request, StationPaymentList $list): JsonResponse
    {
        $validated = $request->validate([
            'hidden_columns'   => ['required', 'array'],
            'hidden_columns.*' => ['string', Rule::in(StationPaymentBreakdown::NUMERIC_COLUMNS)],
            'zero_out_hidden'  => ['sometimes', 'boolean'],
        ]);

        $hidden = array_values(array_unique($validated['hidden_columns']));
        $list->update(['hidden_columns' => $hidden]);

        if (! empty($validated['zero_out_hidden']) && ! empty($hidden)) {
            $updates = [];
            foreach ($hidden as $col) {
                $updates[$col] = 0;
            }
            $list->breakdowns()->update($updates);
        }

        return response()->json([
            'message'        => 'Column settings saved.',
            'hidden_columns' => $list->hidden_columns,
        ]);
    }

    public function destroyRow(StationPaymentBreakdown $breakdown): JsonResponse
    {
        $list = $breakdown->paymentList;
        $breakdown->delete();
        $list?->refreshStatus();

        return response()->json(['message' => 'Row deleted.']);
    }

    public function destroyList(StationPaymentList $list): JsonResponse
    {
        $list->delete();

        return response()->json(['message' => 'List deleted.']);
    }

    private function backfillBreakdownPhone(string $normalizedNodeName, string $phone): void
    {
        StationPaymentBreakdown::query()
            ->where(function ($q): void {
                $q->whereNull('phone_number')->orWhere('phone_number', '');
            })
            ->get(['id', 'node_name'])
            ->each(function (StationPaymentBreakdown $row) use ($normalizedNodeName, $phone): void {
                if (StationPaymentContact::normalizeNodeName($row->node_name) === $normalizedNodeName) {
                    $row->update(['phone_number' => $phone]);
                }
            });
    }

    private function resolveStationId(Request $request): ?int
    {
        $user = $request->user();
        if ($user instanceof User) {
            return $user->current_station_id ? (int) $user->current_station_id : null;
        }
        if ($user instanceof Station) {
            return (int) $user->id;
        }
        return null;
    }
}