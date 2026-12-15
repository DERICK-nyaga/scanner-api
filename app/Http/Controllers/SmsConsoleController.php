<?php

namespace App\Http\Controllers;

use App\Models\SmsCampaign;
use App\Models\SmsMessageTemplate;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SmsConsoleController extends Controller
{
    public function index(Request $request): View
    {
        $campaign = SmsCampaign::query()->latest('id')->first();

        if (! $campaign) {
            $defaultTemplate = SmsMessageTemplate::query()
                ->orderByDesc('is_default')
                ->orderBy('id')
                ->first();

            $campaign = SmsCampaign::create([
                'title' => 'Pickup SMS Campaign',
                'sms_message_template_id' => $defaultTemplate?->id,
                'default_message' => $defaultTemplate?->body ?? '',
                'batch_size' => 25,
                'status' => 'draft',
                'total_extracted' => 0,
                'total_eligible' => 0,
                'total_excluded' => 0,
                'total_sent' => 0,
                'total_failed' => 0,
            ]);
        }

        $contacts = $campaign->contacts()
            ->where('is_archived', false)
            ->latest('id')
            ->limit(50)
            ->get();

        $templates = SmsMessageTemplate::query()
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get();

        return view('sms.console', compact('campaign', 'contacts', 'templates'));
    }
}