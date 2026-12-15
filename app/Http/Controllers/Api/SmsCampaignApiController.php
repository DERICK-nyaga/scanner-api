<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\SendSmsBatchJob;
use App\Models\MasterlistContact;
use App\Models\SmsCampaign;
use App\Models\SmsMessageTemplate;
use App\Services\MasterlistProcessorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class SmsCampaignApiController extends Controller
{
    public function __construct(
        private MasterlistProcessorService $processor
    ) {}

    public function index(): JsonResponse
    {
        $campaigns = SmsCampaign::with('template')->latest()->paginate(15);

        return response()->json($campaigns);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['nullable', 'string', 'max:255'],
            'sms_message_template_id' => ['nullable', 'integer', 'exists:sms_message_templates,id'],
            'default_message' => ['nullable', 'string', 'max:1000'],
            'batch_size' => ['nullable', 'integer', 'min:1', 'max:500'],
        ]);

        $template = !empty($validated['sms_message_template_id'])
            ? SmsMessageTemplate::find($validated['sms_message_template_id'])
            : SmsMessageTemplate::where('is_default', true)->first();

        $message = $validated['default_message'] ?? ($template?->body ?? '');

        if (blank($message)) {
            Log::warning('SMS campaign creation blocked: missing message and template.');

            return response()->json([
                'message' => 'A default message or message template is required.',
            ], 422);
        }

        try {
            $campaign = SmsCampaign::create([
                'title' => $validated['title'] ?? 'Pickup SMS Campaign',
                'sms_message_template_id' => $template?->id,
                'default_message' => $message,
                'batch_size' => $validated['batch_size'] ?? 25,
                'status' => 'draft',
            ]);

            return response()->json([
                'message' => 'Campaign created successfully.',
                'data' => $campaign->load('template'),
            ], 201);
        } catch (\Throwable $e) {
            Log::error('Failed to create SMS campaign', [
                'error' => $e->getMessage(),
                'exception' => get_class($e),
            ]);

            return response()->json([
                'message' => 'Unable to create SMS campaign.',
            ], 500);
        }
    }

    public function show(SmsCampaign $campaign): JsonResponse
    {
        $this->processor->expireIfOlderThanThirtyMinutes($campaign);

        $campaign->load('template')->loadCount([
            'contacts as eligible_count' => fn ($q) => $q->where('is_archived', false)->where('eligibility_status', 'eligible'),
            'contacts as excluded_count' => fn ($q) => $q->where('is_archived', false)->where('eligibility_status', '!=', 'eligible'),
            'contacts as sent_count' => fn ($q) => $q->where('is_archived', false)->where('sms_status', 'sent'),
            'contacts as pending_count' => fn ($q) => $q->where('is_archived', false)->where('eligibility_status', 'eligible')->where('sms_status', 'pending'),
            'contacts as failed_count' => fn ($q) => $q->where('is_archived', false)->where('sms_status', 'failed'),
        ]);

        return response()->json([
            'data' => $campaign,
            'audit' => $this->buildAuditReport($campaign),
        ]);
    }

    public function update(Request $request, SmsCampaign $campaign): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['sometimes', 'string', 'max:255'],
            'sms_message_template_id' => ['nullable', 'integer', 'exists:sms_message_templates,id'],
            'default_message' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'batch_size' => ['sometimes', 'integer', 'min:1', 'max:500'],
        ]);

        if (array_key_exists('sms_message_template_id', $validated)) {
            $template = $validated['sms_message_template_id']
                ? SmsMessageTemplate::find($validated['sms_message_template_id'])
                : null;

            if ($template && !array_key_exists('default_message', $validated)) {
                $validated['default_message'] = $template->body;
            }
        }

        $campaign->update($validated);

        return response()->json([
            'message' => 'Campaign updated.',
            'data' => $campaign->fresh('template'),
        ]);
    }

    public function destroy(SmsCampaign $campaign): JsonResponse
    {
        try {
            $campaign->delete();

            return response()->json([
                'message' => 'Campaign deleted.',
            ]);
        } catch (\Throwable $e) {
            Log::error('Failed to delete SMS campaign', [
                'campaign_id' => $campaign->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'message' => 'Unable to delete campaign.',
            ], 500);
        }
    }

    public function templates(): JsonResponse
    {
        $templates = SmsMessageTemplate::orderByDesc('is_default')->orderBy('name')->get();

        return response()->json([
            'data' => $templates,
        ]);
    }

    public function storeTemplate(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'body' => ['required', 'string', 'max:1000'],
            'is_default' => ['nullable', 'boolean'],
        ]);

        try {
            $template = DB::transaction(function () use ($validated) {
                $makeDefault = (bool) ($validated['is_default'] ?? false);

                if ($makeDefault || !SmsMessageTemplate::exists()) {
                    SmsMessageTemplate::query()->update(['is_default' => false]);
                    $makeDefault = true;
                }

                return SmsMessageTemplate::create([
                    'name' => $validated['name'],
                    'body' => $validated['body'],
                    'is_default' => $makeDefault,
                ]);
            });

            return response()->json([
                'message' => 'Message template saved.',
                'data' => $template,
            ], 201);
        } catch (\Throwable $e) {
            Log::error('Failed to save SMS template', [
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'message' => 'Unable to save message template.',
            ], 500);
        }
    }

    public function updateTemplate(Request $request, SmsMessageTemplate $template): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'body' => ['sometimes', 'required', 'string', 'max:1000'],
            'is_default' => ['nullable', 'boolean'],
        ]);

        try {
            DB::transaction(function () use ($validated, $template) {
                if (!empty($validated['is_default'])) {
                    SmsMessageTemplate::query()->where('id', '!=', $template->id)->update(['is_default' => false]);
                }

                $template->update($validated);
            });

            return response()->json([
                'message' => 'Message template updated.',
                'data' => $template->fresh(),
            ]);
        } catch (\Throwable $e) {
            Log::error('Failed to update SMS template', [
                'template_id' => $template->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'message' => 'Unable to update message template.',
            ], 500);
        }
    }

    public function destroyTemplate(SmsMessageTemplate $template): JsonResponse
    {
        try {
            DB::transaction(function () use ($template) {
                $wasDefault = $template->is_default;
                $template->delete();

                if ($wasDefault) {
                    $replacement = SmsMessageTemplate::orderBy('id')->first();
                    if ($replacement) {
                        $replacement->update(['is_default' => true]);
                    }
                }
            });

            return response()->json([
                'message' => 'Message template deleted.',
            ]);
        } catch (\Throwable $e) {
            Log::error('Failed to delete SMS template', [
                'template_id' => $template->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'message' => 'Unable to delete message template.',
            ], 500);
        }
    }

    public function resetMasterlist(SmsCampaign $campaign): JsonResponse
    {
        try {
            $summary = $this->processor->resetMasterlist($campaign);

            return response()->json([
                'message' => 'Masterlist cleared and reset successfully.',
                'summary' => $summary,
                'campaign' => $campaign->fresh('template'),
            ]);
        } catch (\Throwable $e) {
            Log::error('Failed to reset/archive campaign masterlist', [
                'campaign_id' => $campaign->id,
                'error' => $e->getMessage(),
                'exception' => get_class($e),
            ]);

            return response()->json([
                'message' => 'Failed to reset masterlist: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function uploadMasterlist(Request $request, SmsCampaign $campaign): JsonResponse
    {
        $request->validate([
            'masterlist_file' => ['required', 'file', 'mimes:csv,txt,pdf', 'max:10240'],
            'template_id' => ['nullable', 'integer', 'exists:sms_message_templates,id'],
            'default_message' => ['nullable', 'string', 'max:1000'],
            'batch_size' => ['nullable', 'integer', 'min:1', 'max:500'],
        ]);

        try {
            $template = $request->filled('template_id')
                ? SmsMessageTemplate::find($request->integer('template_id'))
                : null;

            $messageBody = $request->filled('default_message')
                ? $request->string('default_message')->toString()
                : ($template?->body ?? $campaign->default_message);

            $campaign->update([
                'sms_message_template_id' => $template?->id ?? $campaign->sms_message_template_id,
                'default_message' => $messageBody,
                'batch_size' => $request->filled('batch_size') ? $request->integer('batch_size') : $campaign->batch_size,
            ]);

            $summary = $this->processor->importContacts($campaign, $request->file('masterlist_file'));

            return response()->json([
                'message' => 'Contacts extracted and saved to masterlist.',
                'summary' => $summary,
                'campaign' => $campaign->fresh('template'),
            ]);
        } catch (\InvalidArgumentException $e) {
            Log::warning('Invalid masterlist upload input', [
                'campaign_id' => $campaign->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'message' => $e->getMessage(),
            ], 422);
        } catch (\Throwable $e) {
            report($e);
            Log::error('Failed to process masterlist upload', [
                'campaign_id' => $campaign->id,
                'file_name' => $request->file('masterlist_file')?->getClientOriginalName(),
                'error' => $e->getMessage(),
                'exception' => get_class($e),
            ]);

            return response()->json([
                'message' => 'Failed to process masterlist: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function sendBatches(Request $request, SmsCampaign $campaign): JsonResponse
    {
        return $this->dispatchForStatuses($request, $campaign, ['pending', 'failed'], 'send');
    }

    public function retryFailed(Request $request, SmsCampaign $campaign): JsonResponse
    {
        return $this->dispatchForStatuses($request, $campaign, ['failed'], 'retry');
    }

    private function dispatchForStatuses(
        Request $request,
        SmsCampaign $campaign,
        array $allowedStatuses,
        string $mode
    ): JsonResponse {
        $request->validate([
            'message' => ['nullable', 'string', 'max:1000'],
            'batch_size' => ['nullable', 'integer', 'min:1', 'max:500'],
        ]);

        $messageBody = $request->input('message') ?: $campaign->default_message;
        $batchSize = (int) ($request->input('batch_size') ?: $campaign->batch_size ?: 25);

        if (blank($messageBody)) {
            Log::warning('Batch dispatch blocked: missing message body', [
                'campaign_id' => $campaign->id,
                'mode' => $mode,
            ]);

            return response()->json([
                'message' => 'A message body or default message is required before sending.',
            ], 422);
        }

        $lock = Cache::lock("sms-dispatch:{$campaign->id}", 10);

        if (!$lock->get()) {
            return response()->json([
                'message' => 'A batch dispatch is already starting for this campaign. Please wait a moment.',
            ], 429);
        }

        try {
            $this->processor->expireIfOlderThanThirtyMinutes($campaign);

            if ($request->filled('message')) {
                $campaign->update(['default_message' => $messageBody]);
            }

            if ($request->filled('batch_size')) {
                $campaign->update(['batch_size' => $batchSize]);
            }

            $eligibleContacts = $campaign->contacts()
                ->where('is_archived', false)
                ->where('eligibility_status', 'eligible')
                ->whereIn('sms_status', $allowedStatuses)
                ->whereNotNull('phone')
                ->orderBy('id')
                ->get(['id', 'phone']);

            $uniqueByPhone = [];
            $duplicateContactIds = [];

            foreach ($eligibleContacts as $contact) {
                if (!isset($uniqueByPhone[$contact->phone])) {
                    $uniqueByPhone[$contact->phone] = $contact->id;
                } else {
                    $duplicateContactIds[] = $contact->id;
                }
            }

            if (!empty($duplicateContactIds)) {
                MasterlistContact::whereIn('id', $duplicateContactIds)->update([
                    'eligibility_status' => 'duplicate',
                    'exclusion_reason' => 'Duplicate contact number',
                    'sms_status' => 'skipped',
                ]);
            }

            $eligibleContactIds = array_values($uniqueByPhone);

            if (empty($eligibleContactIds)) {
                Log::warning('Batch dispatch conflict: no matching eligible contacts', [
                    'campaign_id' => $campaign->id,
                    'campaign_status' => $campaign->status,
                    'mode' => $mode,
                ]);

                return response()->json([
                    'message' => $mode === 'retry'
                        ? 'No failed eligible contacts found to retry.'
                        : 'No pending eligible contacts found to send.',
                    'audit' => $this->buildAuditReport($campaign),
                ], 409);
            }

            $chunks = array_chunk($eligibleContactIds, $batchSize);
            $jobs = [];

            foreach ($chunks as $chunk) {
                MasterlistContact::whereIn('id', $chunk)->update([
                    'sms_status' => 'queued',
                    'error_message' => null,
                ]);
                $jobs[] = new SendSmsBatchJob($campaign->id, $chunk, $messageBody);
            }

            $campaignId = $campaign->id;

            $batch = Bus::batch($jobs)
                ->name("SMS Campaign #{$campaignId} ({$mode})")
                ->finally(function () use ($campaignId) {
                    $camp = SmsCampaign::find($campaignId);
                    if (!$camp) {
                        return;
                    }

                    // Archive only contacts that were actually sent
                    $camp->contacts()
                        ->where('is_archived', false)
                        ->where('sms_status', 'sent')
                        ->update([
                            'is_archived' => true,
                            'archived_at' => now(),
                        ]);

                    $activeContacts = $camp->contacts()->where('is_archived', false);
                    $remainingFailed = (clone $activeContacts)
                        ->where('eligibility_status', 'eligible')
                        ->where('sms_status', 'failed')
                        ->count();

                    $camp->update([
                        'status' => $remainingFailed > 0 ? 'completed_with_errors' : 'completed',
                        'total_extracted' => (clone $activeContacts)->count(),
                        'total_eligible' => (clone $activeContacts)->where('eligibility_status', 'eligible')->count(),
                        'total_excluded' => (clone $activeContacts)->where('eligibility_status', '!=', 'eligible')->count(),
                    ]);
                })
                ->dispatch();

            $campaign->update([
                'status' => 'processing',
                'laravel_batch_id' => $batch->id,
            ]);

            return response()->json([
                'message' => $mode === 'retry'
                    ? 'Failed eligible contacts re-queued in batches.'
                    : 'Batch SMS jobs queued for eligible contacts.',
                'batch_id' => $batch->id,
                'total_batches' => count($chunks),
                'batch_size' => $batchSize,
                'total_queued' => count($eligibleContactIds),
                'campaign' => $campaign->fresh('template'),
            ]);
        } catch (\Throwable $e) {
            Log::error('Failed to dispatch SMS batch jobs', [
                'campaign_id' => $campaign->id,
                'mode' => $mode,
                'batch_size' => $batchSize,
                'error' => $e->getMessage(),
                'exception' => get_class($e),
            ]);

            return response()->json([
                'message' => 'Failed to dispatch SMS batches: ' . $e->getMessage(),
            ], 500);
        } finally {
            optional($lock)->release();
        }
    }

    /**
     * Delivery report (DLR) webhook endpoint for SMS gateway callbacks.
     */
    public function deliveryReportWebhook(Request $request): JsonResponse
    {
        $secret = config('services.sms_gateway.webhook_secret');
        if (!blank($secret) && $request->header('X-SMS-Webhook-Secret') !== $secret) {
            return response()->json(['message' => 'Unauthorized webhook request.'], 401);
        }

        $messageId = (string) ($request->input('id') ?? $request->input('messageId') ?? '');
        $statusRaw = strtoupper((string) ($request->input('status') ?? ''));
        $failureReason = (string) ($request->input('failureReason') ?? $request->input('error') ?? '');

        if (blank($messageId)) {
            return response()->json(['message' => 'Missing message identifier.'], 422);
        }

        $contact = MasterlistContact::where('provider_message_id', $messageId)->first();
        if (!$contact) {
            return response()->json(['message' => 'Contact not found for message ID.'], 404);
        }

        if (in_array($statusRaw, ['FAILED', 'REJECTED', 'UNDELIVERED', 'EXPIRED'], true)) {
            $contact->update([
                'sms_status' => 'failed',
                'error_message' => $failureReason !== '' ? $failureReason : "Gateway DLR: {$statusRaw}",
            ]);
        } elseif (in_array($statusRaw, ['DELIVERED', 'SENT', 'SUCCESS'], true)) {
            $contact->update([
                'sms_status' => 'sent',
                'error_message' => null,
            ]);
        }

        return response()->json(['message' => 'DLR processed.']);
    }

    public function audit(SmsCampaign $campaign): JsonResponse
    {
        return response()->json($this->buildAuditReport($campaign));
    }

    public function contacts(Request $request, SmsCampaign $campaign): JsonResponse
    {
        $this->processor->expireIfOlderThanThirtyMinutes($campaign);

        $query = $campaign->contacts()
            ->where('is_archived', false)
            ->latest('id');

        if ($request->filled('upload_batch_id')) {
            $query->where('upload_batch_id', $request->string('upload_batch_id'));
        }

        if ($request->filled('eligibility_status')) {
            $query->where('eligibility_status', $request->string('eligibility_status'));
        }

        if ($request->filled('sms_status')) {
            $query->where('sms_status', $request->string('sms_status'));
        }

        if ($request->filled('search')) {
            $search = trim((string) $request->string('search'));
            $query->where(function ($sub) use ($search) {
                $sub->where('phone', 'like', "%{$search}%")
                    ->orWhere('raw_phone', 'like', "%{$search}%")
                    ->orWhere('customer_name', 'like', "%{$search}%");
            });
        }

        return response()->json($query->paginate(50));
    }

    public function destroyContact(SmsCampaign $campaign, MasterlistContact $contact): JsonResponse
    {
        abort_unless($contact->sms_campaign_id === $campaign->id, 404);
        $contact->delete();

        return response()->json(['message' => 'Contact removed from masterlist.']);
    }

    private function buildAuditReport(SmsCampaign $campaign): array
    {
        $eligibleTotal = $campaign->contacts()->where('is_archived', false)->where('eligibility_status', 'eligible')->count();
        $sentCount = $campaign->contacts()->where('is_archived', false)->where('eligibility_status', 'eligible')->where('sms_status', 'sent')->count();
        $failedCount = $campaign->contacts()->where('is_archived', false)->where('eligibility_status', 'eligible')->where('sms_status', 'failed')->count();
        $unprocessed = $campaign->contacts()
            ->where('is_archived', false)
            ->where('eligibility_status', 'eligible')
            ->whereNotIn('sms_status', ['sent', 'failed'])
            ->pluck('phone')
            ->all();

        return [
            'all_eligible_processed' => $eligibleTotal > 0 && count($unprocessed) === 0,
            'all_eligible_sent' => $eligibleTotal > 0 && $sentCount === $eligibleTotal,
            'eligible_total' => $eligibleTotal,
            'sent_count' => $sentCount,
            'failed_count' => $failedCount,
            'unprocessed_count' => count($unprocessed),
            'unprocessed_phones' => $unprocessed,
        ];
    }
}