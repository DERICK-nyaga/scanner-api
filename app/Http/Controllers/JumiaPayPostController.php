<?php

namespace App\Http\Controllers;

use App\Models\JumiaPayPostPackage;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

class JumiaPayPostController extends Controller
{
    public function index()
    {
        return view('jumiapaypost.index');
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
            'exists'   => !empty($cols),
            'cols'     => $cols,
            'tracking' => $pick(['tracking_number', 'tracking', 'airway_bill_number', 'order_number']),
            'customer' => $pick(['customer_name', 'client_name', 'customer']),
            'payment'  => $pick(['payment_method', 'service_code_description', 'payment']),
            'hub'      => $pick(['hub_status', 'hub', 'status']),
            'date'     => $pick(['received_date', 'receive_date', 'package_date', 'created_at']),
            'aging'    => $pick(['explicit_aging', 'aging']),
            'notes'    => $pick(['notes', 'remark', 'comment']),
            'jpp'      => $pick(['is_jumiapaypost']),
            'matched'  => $pick(['is_matched']),
            'keyword'  => $pick(['detected_keyword']),
            'id_num'   => $pick(['detected_id_number']),
            'sent'     => $pick(['report_sent']),
            'sent_at'  => $pick(['last_reported_at']),
        ];
    }

    private function serializePackage(JumiaPayPostPackage $pkg, array $map): array
    {
        $tracking = $map['tracking'] ? (string) ($pkg->{$map['tracking']} ?? 'N/A') : 'N/A';
        $customer = $map['customer'] ? (string) ($pkg->{$map['customer']} ?? 'N/A') : 'N/A';
        $payment  = $map['payment'] ? (string) ($pkg->{$map['payment']} ?? '') : '';
        $hub      = $map['hub'] ? (string) ($pkg->{$map['hub']} ?? '') : '';
        $notes    = $map['notes'] ? (string) ($pkg->{$map['notes']} ?? '') : '';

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
        ];
    }

    public function list(): JsonResponse
    {
        $map = $this->resolveTableColumns();
        if (!$map['exists'] || !$map['tracking']) {
            return response()->json(['status' => 'ok', 'packages' => []]);
        }

        $query = JumiaPayPostPackage::query();
        if ($map['date']) {
            $query->orderByDesc($map['date']);
        }

        $packages = $query->get()->map(fn ($pkg) => $this->serializePackage($pkg, $map))->values();

        return response()->json([
            'status'   => 'ok',
            'packages' => $packages,
        ]);
    }

    public function reportData(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'type'       => ['required', 'in:matched,aging'],
            'jpp_only'   => ['nullable', 'boolean'],
            'notes_only' => ['nullable', 'boolean'],
        ]);

        $map = $this->resolveTableColumns();
        if (!$map['exists'] || !$map['tracking']) {
            return response()->json(['status' => 'ok', 'count' => 0, 'packages' => []]);
        }

        $query = JumiaPayPostPackage::query();
        if ($map['date']) {
            $query->orderByDesc($map['date']);
        }

        $packages = $query->get()
            ->map(fn ($pkg) => $this->serializePackage($pkg, $map))
            ->filter(function (array $item) use ($validated) {
                if (!empty($validated['jpp_only']) && !$item['is_jumiapaypost']) {
                    return false;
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
            'packages'                   => ['required', 'array', 'min:1'],
            'packages.*.tracking_number' => ['required', 'string', 'max:100'],
            'packages.*.customer_name'   => ['nullable', 'string', 'max:150'],
            'packages.*.payment_method'  => ['nullable', 'string', 'max:100'],
            'packages.*.hub_status'      => ['nullable', 'string', 'max:150'],
            'packages.*.received_date'   => ['nullable', 'string'],
            'packages.*.explicit_aging'  => ['nullable', 'integer'],
            'packages.*.notes'           => ['nullable', 'string'],
            'packages.*.is_jumiapaypost' => ['nullable', 'boolean'],
        ]);

        $map = $this->resolveTableColumns();
        if (!$map['exists'] || !$map['tracking']) {
            return response()->json([
                'status'   => 'skipped',
                'message'  => 'Database table columns differ; kept in active session.',
                'packages' => [],
            ]);
        }

        $count = 0;

        DB::transaction(function () use ($validated, $map, &$count) {
            foreach ($validated['packages'] as $row) {
                $parsedDate = null;
                if (!empty($row['received_date'])) {
                    try {
                        $parsedDate = Carbon::parse($row['received_date'])->toDateString();
                    } catch (\Throwable $e) {
                        $parsedDate = null;
                    }
                }

                $notes = (string) ($row['notes'] ?? '');
                $payment = (string) ($row['payment_method'] ?? '');
                $hub = (string) ($row['hub_status'] ?? '');
                $isJpp = array_key_exists('is_jumiapaypost', $row)
                    ? (bool) $row['is_jumiapaypost']
                    : (bool) preg_match('/jumia\s*pay\s*post|jumiapay/i', "{$payment} {$hub} {$notes}");

                $attributes = [];
                if ($map['customer']) $attributes[$map['customer']] = $row['customer_name'] ?? 'N/A';
                if ($map['payment'])  $attributes[$map['payment']]  = $payment;
                if ($map['hub'])      $attributes[$map['hub']]      = $hub;
                if ($map['date'] && $map['date'] !== 'created_at') {
                    $attributes[$map['date']] = $parsedDate;
                }
                if ($map['aging']) {
                    $attributes[$map['aging']] = $row['explicit_aging'] ?? null;
                }
                if ($map['notes']) $attributes[$map['notes']] = $notes;
                if ($map['jpp'])   $attributes[$map['jpp']]   = $isJpp;

                JumiaPayPostPackage::updateOrCreate(
                    [$map['tracking'] => trim($row['tracking_number'])],
                    $attributes
                );

                $count++;
            }
        });

        $query = JumiaPayPostPackage::query();
        if ($map['date']) {
            $query->orderByDesc($map['date']);
        }

        $packages = $query->get()->map(fn ($pkg) => $this->serializePackage($pkg, $map))->values();

        return response()->json([
            'status'   => 'ok',
            'message'  => "{$count} packages synced to database.",
            'packages' => $packages,
        ]);
    }

    public function sendReport(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'recipient_email' => ['required', 'email'],
            'cc_emails'       => ['nullable', 'string'],
            'type'            => ['required', 'in:matched,aging'],
            'jpp_only'        => ['nullable', 'boolean'],
            'notes_only'      => ['nullable', 'boolean'],
            'report_body'     => ['nullable', 'string'],
            'tracking_ids'    => ['nullable', 'array'],
            'packages'        => ['nullable', 'array'],
        ]);

        $map = $this->resolveTableColumns();
        $packages = collect();

        if (!empty($validated['packages'])) {
            $packages = collect($validated['packages'])->map(function ($item) {
                return (object) [
                    'tracking_number'    => $item['tracking'] ?? $item['tracking_number'] ?? 'N/A',
                    'customer_name'      => $item['customer'] ?? $item['customer_name'] ?? 'N/A',
                    'payment_method'     => $item['paymentMethod'] ?? $item['payment_method'] ?? '',
                    'hub_status'         => $item['hubStatus'] ?? $item['hub_status'] ?? '',
                    'received_date_text' => $item['date'] ?? $item['received_date'] ?? 'Unknown',
                    'age_days'           => (int) ($item['ageDays'] ?? $item['age_days'] ?? 0),
                    'notes'              => $item['notes'] ?? '',
                    'is_jumiapaypost'    => (bool) ($item['isJumiaPayPost'] ?? $item['is_jumiapaypost'] ?? false),
                    'is_aging'           => (bool) ($item['isAging'] ?? $item['is_aging'] ?? false),
                    'flags'              => $item['flags'] ?? [],
                ];
            });
        } elseif ($map['exists'] && $map['tracking'] && !empty($validated['tracking_ids'])) {
            $query = JumiaPayPostPackage::whereIn($map['tracking'], $validated['tracking_ids']);
            if ($map['date']) {
                $query->orderByDesc($map['date']);
            }
            $packages = $query->get()->map(fn ($pkg) => (object) $this->serializePackage($pkg, $map));
        }

        if ($packages->isEmpty()) {
            return response()->json([
                'status'  => 'error',
                'message' => 'No package rows were received for this report.',
            ], 422);
        }

        $scopeText = !empty($validated['jpp_only']) ? ' [JumiaPayPost Only]' : '';
        $subject = $validated['type'] === 'matched'
            ? "JumiaPayPost Packages Report{$scopeText} (" . $packages->count() . " Packages) - " . now()->format('Y-m-d')
            : "JumiaPayPost 7+ Days Aging Report{$scopeText} (" . $packages->count() . " Packages) - " . now()->format('Y-m-d');

        $htmlBody = view('jumiapaypost.emails.report', [
            'subject'   => $subject,
            'scopeText' => !empty($validated['jpp_only']) ? 'JumiaPayPost Only' : 'All Packages',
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