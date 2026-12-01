<?php

namespace App\Http\Controllers;

use App\Models\SmsCampaign;
use App\Models\SmsMessageTemplate;
use Illuminate\View\View;

class SmsConsoleController extends Controller
{
    public function index(): View
    {
        $templates = SmsMessageTemplate::orderByDesc('is_default')->orderBy('name')->get();
        $defaultTemplate = $templates->firstWhere('is_default', true) ?? $templates->first();

        $campaign = SmsCampaign::latest()->first();

        if (!$campaign) {
            $campaign = SmsCampaign::create([
                'title' => 'Customer Pickup Notification',
                'sms_message_template_id' => $defaultTemplate?->id,
                'default_message' => $defaultTemplate?->body ?? '',
                'batch_size' => 25,
                'status' => 'draft',
            ]);
        } elseif (blank($campaign->default_message) && $defaultTemplate) {
            $campaign->update([
                'sms_message_template_id' => $defaultTemplate->id,
                'default_message' => $defaultTemplate->body,
            ]);
        }

        $contacts = $campaign->contacts()->latest('id')->take(100)->get();

        return view('sms.console', compact('campaign', 'contacts', 'templates'));
    }
}