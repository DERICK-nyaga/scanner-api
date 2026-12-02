<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Models\Station;
use App\Models\StationDiscrepancyReport;
use App\Models\StationDiscrepancyItem;
use App\Models\StationNotificationLog;
use AfricasTalking\SDK\AfricasTalking;

class DiscrepancyReportController extends Controller
{
    public function sendReport(Request $request, $stationId)
    {
        $station = Station::findOrFail($stationId);
        
        $missing = $request->input('missing_items', []);
        $unexpected = $request->input('unexpected_items', []);
        $totalScanned = $request->input('total_scanned', 0);
        
        if (empty($missing) && empty($unexpected)) {
            return response()->json([
                'status' => 'success',
                'message' => 'Manifest reconciliation complete. No discrepancies found.'
            ], 200);
        }

        // Use a database transaction to ensure structural consistency
        $report = DB::transaction(function () use ($station, $missing, $unexpected, $totalScanned) {
            
            // 1. Create the Discrepancy Report Summary
            $report = StationDiscrepancyReport::create([
                'station_id'       => $station->id,
                'total_scanned'    => $totalScanned,
                'total_expected'   => $totalScanned + count($missing) - count($unexpected),
                'missing_count'    => count($missing),
                'unexpected_count' => count($unexpected),
                'status'           => 'dispatched',
                'reported_at'      => now(),
            ]);

            // 2. Insert item-level discrepancy logs
            $itemsData = [];
            foreach ($missing as $code) {
                $itemsData[] = [
                    'report_id'        => $report->id,
                    'tracking_number'  => strtoupper(trim($code)),
                    'discrepancy_type' => 'missing',
                    'created_at'       => now(),
                    'updated_at'       => now(),
                ];
            }
            foreach ($unexpected as $code) {
                $itemsData[] = [
                    'report_id'        => $report->id,
                    'tracking_number'  => strtoupper(trim($code)),
                    'discrepancy_type' => 'unexpected',
                    'created_at'       => now(),
                    'updated_at'       => now(),
                ];
            }

            if (!empty($itemsData)) {
                StationDiscrepancyItem::insert($itemsData);
            }

            return $report;
        });

        // 3. Format the SMS Notification Message
        $messageBody = sprintf(
            "DISCREPANCY ALERT: Station %s\n" .
            "Scanned: %d | Missing: %d | Unexpected: %d\n" .
            "Missing Sample: %s",
            $station->unique_identifier,
            $totalScanned,
            count($missing),
            count($unexpected),
            implode(', ', array_slice($missing, 0, 3)) . (count($missing) > 3 ? '...' : 'None')
        );

        $recipient = $station->manager_phone ?? env('DEFAULT_ADMIN_PHONE');
        $channel = 'sms';
        $smsStatus = 'queued';
        $providerRef = null;
        $providerResp = null;

        // 4. Dispatch SMS via Africa's Talking SDK
        if ($recipient) {
            try {
                $username = env('AT_USERNAME', 'sandbox');
                $apiKey   = env('AT_API_KEY');

                if ($apiKey) {
                    $AT = new AfricasTalking($username, $apiKey);
                    $smsService = $AT->sms();

                    $result = $smsService->send([
                        'to'      => $recipient,
                        'message' => $messageBody,
                        'from'    => env('AT_SENDER_ID', null)
                    ]);

                    $smsStatus = 'sent';
                    $providerRef = json_encode($result['data'] ?? $result);
                    $providerResp = 'Success';
                } else {
                    $smsStatus = 'failed';
                    $providerResp = 'API Key missing in environment variables.';
                }
            } catch (\Exception $e) {
                $smsStatus = 'failed';
                $providerResp = $e->getMessage();
                Log::error('SMS Dispatch Exception: ' . $e->getMessage());
            }
        } else {
            $smsStatus = 'failed';
            $providerResp = 'No recipient phone number configured for station.';
        }

        // 5. Save Notification Log Attempt
        StationNotificationLog::create([
            'station_id'            => $station->id,
            'report_id'             => $report->id,
            'channel'               => $channel,
            'recipient'             => $recipient ?? 'UNASSIGNED',
            'message_body'          => $messageBody,
            'status'                => $smsStatus,
            'provider_reference_id' => $providerRef,
            'provider_response'     => $providerResp,
        ]);

        return response()->json([
            'status'    => 'success',
            'report_id' => $report->id,
            'sms_status' => $smsStatus,
            'message'   => 'Discrepancy report successfully saved and notification dispatched.'
        ], 201);
    }
}