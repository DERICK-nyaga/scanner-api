@extends('layouts.app')

@section('title', 'SMS Masterlist & Batch Dispatch')

@pushOnce('styles')
    @if (!app()->bound('vite') && !file_exists(public_path('build/manifest.json')))
        <script src="https://cdn.tailwindcss.com"></script>
    @endif
    <style>
        /* Guard against unlayered resets blowing up inline SVGs */
        [data-campaign-id] svg:not([class*="w-"]) { width: 1rem; height: 1rem; }
    </style>
@endPushOnce

@section('content')
@php
    $defaultTpl = ($templates ?? collect())->firstWhere('is_default', true) ?? ($templates ?? collect())->first();
    $selectedTplId = old('template_id', $campaign->sms_message_template_id ?? $defaultTpl?->id);
    $initialMessage = old('default_message', filled($campaign->default_message) ? $campaign->default_message : ($defaultTpl?->body ?? ''));
    $initialFailedCount = (int) ($campaign->total_failed ?? 0);
    $campaignPublicKey = $campaign->public_id ?? (string) $campaign->id;
@endphp

<div class="min-h-screen bg-[radial-gradient(ellipse_at_top,_var(--tw-gradient-stops))] from-indigo-50/70 via-slate-50 to-slate-100/80 py-6 px-4 sm:px-6 lg:px-8 antialiased selection:bg-indigo-600 selection:text-white"
     data-campaign-id="{{ $campaignPublicKey }}"
     data-api-base="{{ url('/sms-console/api') }}">
    <div class="max-w-7xl mx-auto space-y-6">

        {{-- Top Command Header --}}
        <header class="relative overflow-hidden bg-white/90 backdrop-blur-xl border border-slate-200/80 rounded-3xl shadow-sm p-5 sm:p-7">
            <div class="pointer-events-none absolute -top-24 -right-24 h-64 w-64 rounded-full bg-indigo-500/5 blur-3xl"></div>

            <div class="relative flex flex-col lg:flex-row lg:items-center lg:justify-between gap-5">
                <div class="space-y-2">
                    <div class="flex items-center gap-2.5 flex-wrap">
                        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-indigo-50 text-indigo-700 ring-1 ring-inset ring-indigo-600/20">
                            <span class="relative flex h-2 w-2">
                                <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-indigo-400 opacity-75"></span>
                                <span class="relative inline-flex rounded-full h-2 w-2 bg-indigo-600"></span>
                            </span>
                            SMS Dispatch Engine
                        </span>
                        <span class="inline-flex items-center px-2.5 py-1 rounded-lg text-xs font-mono font-medium bg-slate-100 text-slate-600 border border-slate-200/70">
                            Campaign {{ $campaignPublicKey }}
                        </span>
                    </div>

                    <h1 class="text-2xl sm:text-3xl font-bold tracking-tight text-slate-900">
                        SMS Masterlist &amp; Batch Dispatch
                    </h1>

                    <p class="text-xs sm:text-sm text-slate-500 max-w-3xl leading-relaxed">
                        Import PDF or CSV sheets, strip <code class="px-1.5 py-0.5 rounded-md bg-slate-100 text-slate-800 font-mono text-xs border border-slate-200/60">=</code> &amp; spaces, normalize <code class="px-1.5 py-0.5 rounded-md bg-slate-100 text-slate-800 font-mono text-xs border border-slate-200/60">+254 / 254</code> to <code class="px-1.5 py-0.5 rounded-md bg-slate-100 text-slate-800 font-mono text-xs border border-slate-200/60">07... / 01...</code>, skip <span class="font-semibold text-slate-700">JumiaPayPost</span> &amp; Kenyan IDs in notes, deduplicate within the current masterlist, and dispatch in controlled batches.
                    </p>
                </div>

                <div class="flex items-center gap-3 self-start lg:self-center shrink-0">
                    <span id="campaign-status-badge"
                          class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl text-xs font-semibold uppercase tracking-wider bg-amber-50 text-amber-800 ring-1 ring-inset ring-amber-600/20 shadow-2xs">
                        <span class="h-2 w-2 rounded-full bg-amber-500"></span>
                        {{ $campaign->status }}
                    </span>

                    <button type="button" id="run-audit-btn"
                            class="group inline-flex items-center gap-2 px-4 py-2 text-xs sm:text-sm font-semibold rounded-xl border border-slate-200/90 bg-white hover:bg-slate-50 hover:border-slate-300 active:scale-[0.98] text-slate-700 shadow-2xs transition-all cursor-pointer disabled:opacity-60 disabled:cursor-not-allowed">
                        <svg class="w-4 h-4 shrink-0 text-slate-500 group-hover:text-indigo-600 transition-colors" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                        </svg>
                        <span>Verify All Sent</span>
                    </button>
                </div>
            </div>
        </header>

        {{-- Dynamic Alert Banner --}}
        <div id="alert-box" role="status" aria-live="polite"
             class="hidden items-center justify-between gap-3 px-4 py-3.5 rounded-2xl text-sm font-medium shadow-2xs transition-all">
        </div>

        {{-- KPI Summary Strip --}}
        <section aria-label="Campaign Metrics" class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-4">
            <div class="group bg-white rounded-2xl border border-slate-200/80 p-4 sm:p-5 shadow-2xs hover:shadow-md hover:-translate-y-0.5 hover:border-slate-300 transition-all">
                <div class="flex items-center justify-between">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Extracted</span>
                    <span class="inline-flex h-7 w-7 items-center justify-center rounded-lg bg-slate-100 text-slate-600">
                        <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25H12" />
                        </svg>
                    </span>
                </div>
                <div id="stat-extracted" class="text-2xl sm:text-3xl font-bold text-slate-900 mt-2.5 tabular-nums tracking-tight">
                    {{ $campaign->total_extracted }}
                </div>
                <div class="text-xs text-slate-400 mt-1">Total rows parsed</div>
            </div>

            <div class="group bg-white rounded-2xl border border-slate-200/80 p-4 sm:p-5 shadow-2xs hover:shadow-md hover:-translate-y-0.5 hover:border-emerald-200 transition-all">
                <div class="flex items-center justify-between">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-emerald-600">Eligible</span>
                    <span class="inline-flex h-7 w-7 items-center justify-center rounded-lg bg-emerald-50 text-emerald-600">
                        <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" />
                        </svg>
                    </span>
                </div>
                <div id="stat-eligible" class="text-2xl sm:text-3xl font-bold text-emerald-700 mt-2.5 tabular-nums tracking-tight">
                    {{ $campaign->total_eligible }}
                </div>
                <div class="text-xs text-slate-400 mt-1">Unique valid numbers</div>
            </div>

            <div class="group bg-white rounded-2xl border border-slate-200/80 p-4 sm:p-5 shadow-2xs hover:shadow-md hover:-translate-y-0.5 hover:border-rose-200 transition-all">
                <div class="flex items-center justify-between">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-rose-600">Excluded / Dupes</span>
                    <span class="inline-flex h-7 w-7 items-center justify-center rounded-lg bg-rose-50 text-rose-600">
                        <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M18.364 18.364A9 9 0 0 0 5.636 5.636m12.728 12.728A9 9 0 0 1 5.636 5.636m12.728 12.728L5.636 5.636" />
                        </svg>
                    </span>
                </div>
                <div id="stat-excluded" class="text-2xl sm:text-3xl font-bold text-rose-700 mt-2.5 tabular-nums tracking-tight">
                    {{ $campaign->total_excluded }}
                </div>
                <div class="text-xs text-slate-400 mt-1">IDs, PayPost, dupes &amp; invalid</div>
            </div>

            <div class="group bg-white rounded-2xl border border-slate-200/80 p-4 sm:p-5 shadow-2xs hover:shadow-md hover:-translate-y-0.5 hover:border-indigo-200 transition-all">
                <div class="flex items-center justify-between">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-indigo-600">Sent</span>
                    <span class="inline-flex h-7 w-7 items-center justify-center rounded-lg bg-indigo-50 text-indigo-600">
                        <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 12 3.269 3.125A59.769 59.769 0 0 1 21.485 12 59.768 59.768 0 0 1 3.27 20.875L5.999 12Zm0 0h7.5" />
                        </svg>
                    </span>
                </div>
                <div id="stat-sent" class="text-2xl sm:text-3xl font-bold text-indigo-700 mt-2.5 tabular-nums tracking-tight">
                    {{ $campaign->total_sent }}
                </div>
                <div class="text-xs text-slate-400 mt-1">Delivered to gateway</div>
            </div>

            <div class="col-span-2 sm:col-span-1 group bg-white rounded-2xl border border-slate-200/80 p-4 sm:p-5 shadow-2xs hover:shadow-md hover:-translate-y-0.5 hover:border-amber-200 transition-all">
                <div class="flex items-center justify-between">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-amber-600">Failed</span>
                    <span class="inline-flex h-7 w-7 items-center justify-center rounded-lg bg-amber-50 text-amber-600">
                        <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 3.75h.008v.008H12v-.008Z" />
                        </svg>
                    </span>
                </div>
                <div id="stat-failed" class="text-2xl sm:text-3xl font-bold text-amber-700 mt-2.5 tabular-nums tracking-tight">
                    {{ $campaign->total_failed }}
                </div>
                <div class="text-xs text-slate-400 mt-1">Needs retry</div>
            </div>
        </section>

        {{-- Two-Column Workflow: Upload & Reset + Batch Dispatch --}}
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">

            {{-- Step 1: Default Message & Masterlist Upload --}}
            <form id="masterlist-form" enctype="multipart/form-data"
                  class="lg:col-span-7 bg-white rounded-3xl border border-slate-200/80 shadow-sm p-6 sm:p-7 flex flex-col justify-between space-y-6">
                @csrf
                <div class="space-y-5">
                    <div class="flex items-start justify-between gap-3 pb-4 border-b border-slate-100">
                        <div class="flex items-center gap-3.5">
                            <span class="flex h-9 w-9 items-center justify-center rounded-2xl bg-slate-900 text-white text-xs font-bold tracking-wider shadow-xs shrink-0">
                                01
                            </span>
                            <div>
                                <h2 class="text-base sm:text-lg font-semibold text-slate-900">Default Message &amp; Masterlist</h2>
                                <p class="text-xs text-slate-500 mt-0.5">Select or customize a saved message template and import a fresh masterlist.</p>
                            </div>
                        </div>
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-semibold bg-indigo-50 text-indigo-700 ring-1 ring-inset ring-indigo-600/15 shrink-0">
                            <span class="h-1.5 w-1.5 rounded-full bg-indigo-500"></span>
                            Filters on extract
                        </span>
                    </div>

                    {{-- Saved Default Message Template Selector & Quick-Save Bar --}}
                    <div class="rounded-2xl bg-slate-50/80 border border-slate-200/80 p-3.5 space-y-3">
                        <div class="grid grid-cols-1 sm:grid-cols-12 gap-3 items-end">
                            <div class="sm:col-span-7">
                                <label for="message_template_select" class="block text-xs font-semibold text-slate-700 mb-1">
                                    Default Message Template
                                </label>
                                <select id="message_template_select" name="template_id"
                                        class="w-full rounded-xl border border-slate-200/90 bg-white px-3 py-2 text-xs sm:text-sm text-slate-800 focus:outline-none focus:ring-2 focus:ring-indigo-500/25 focus:border-indigo-500 transition">
                                    <option value="">-- Custom / Unsaved Message --</option>
                                    @foreach($templates ?? [] as $tpl)
                                        <option value="{{ $tpl->id }}"
                                                data-name="{{ e($tpl->name) }}"
                                                data-body="{{ e($tpl->body) }}"
                                                data-default="{{ $tpl->is_default ? '1' : '0' }}"
                                                @selected((string) $selectedTplId === (string) $tpl->id)>
                                            {{ $tpl->name }}{{ $tpl->is_default ? ' (Default)' : '' }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="sm:col-span-5">
                                <label for="new_template_name" class="block text-xs font-semibold text-slate-700 mb-1">
                                    Template Label
                                </label>
                                <input type="text" id="new_template_name" placeholder="e.g. Pickup Reminder"
                                       class="w-full rounded-xl border border-slate-200/90 bg-white px-3 py-2 text-xs sm:text-sm text-slate-800 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500/25 focus:border-indigo-500 transition">
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
                            <label class="inline-flex items-center gap-2 text-xs text-slate-600 cursor-pointer select-none">
                                <input type="checkbox" id="set_template_default" class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500/30">
                                <span>Set as primary default template</span>
                            </label>

                            <div class="flex flex-wrap items-center gap-2">
                                <button type="button" id="update-template-btn"
                                        class="hidden px-3 py-1.5 rounded-xl bg-white hover:bg-slate-100 text-slate-700 border border-slate-200/90 text-xs font-semibold transition cursor-pointer">
                                    Update Selected
                                </button>
                                <button type="button" id="delete-template-btn"
                                        class="hidden px-2.5 py-1.5 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-700 text-xs font-semibold transition cursor-pointer">
                                    Delete
                                </button>
                                <button type="button" id="save-template-btn"
                                        class="px-3 py-1.5 rounded-xl bg-indigo-50 hover:bg-indigo-100 text-indigo-700 text-xs font-semibold whitespace-nowrap transition cursor-pointer">
                                    Save as New Template
                                </button>
                            </div>
                        </div>
                    </div>

                    <div>
                        <div class="flex items-center justify-between mb-1.5">
                            <label for="default_message" class="block text-xs sm:text-sm font-semibold text-slate-700">
                                Active SMS Message (Sent to Eligible Contacts)
                            </label>
                            <span id="msg-char-count" class="px-2 py-0.5 rounded-md bg-slate-100 text-[11px] font-mono font-medium text-slate-600">
                                0 chars · 1 SMS
                            </span>
                        </div>
                        <textarea id="default_message" name="default_message" rows="3"
                                  placeholder="Enter or customize the SMS message to send to all eligible customers (e.g., Dear customer, your parcel is ready for pickup at our station)..."
                                  class="w-full rounded-2xl border border-slate-200/90 bg-slate-50/60 hover:bg-slate-50 focus:bg-white px-4 py-3 text-sm text-slate-800 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500/25 focus:border-indigo-500 transition-all">{{ $initialMessage }}</textarea>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div class="sm:col-span-2">
                            <label for="masterlist_file" class="block text-xs sm:text-sm font-semibold text-slate-700 mb-1.5">
                                Masterlist File (CSV or PDF)
                            </label>
                            <input type="file" id="masterlist_file" name="masterlist_file" accept=".csv,.txt,.pdf" required
                                   class="block w-full text-xs sm:text-sm text-slate-600 file:mr-3.5 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-indigo-50 file:text-indigo-700 hover:file:bg-indigo-100 file:transition file:cursor-pointer border border-slate-200/90 bg-slate-50/60 hover:bg-slate-50 focus:bg-white rounded-2xl p-1.5 cursor-pointer transition-all">
                        </div>

                        <div>
                            <label for="batch_size" class="block text-xs sm:text-sm font-semibold text-slate-700 mb-1.5">
                                Batch Size
                            </label>
                            <input type="number" id="batch_size" name="batch_size" min="1" max="500"
                                   value="{{ old('batch_size', $campaign->batch_size) }}"
                                   class="w-full rounded-2xl border border-slate-200/90 bg-slate-50/60 hover:bg-slate-50 focus:bg-white px-4 py-2.5 text-sm font-mono font-semibold text-slate-800 focus:outline-none focus:ring-2 focus:ring-indigo-500/25 focus:border-indigo-500 transition-all">
                        </div>
                    </div>
                </div>

                <div class="pt-4 border-t border-slate-100 flex flex-wrap items-center justify-between gap-3">
                    <div class="flex items-center gap-2 text-xs text-slate-400">
                        <svg class="w-4 h-4 text-slate-400 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m2.25 0H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z" />
                        </svg>
                        <span>Max 10MB &bull; CSV, TXT, PDF</span>
                    </div>

                    <div class="flex flex-wrap items-center gap-2.5">
                        <button type="button" id="reset-masterlist-btn"
                            class="inline-flex items-center justify-center gap-2 px-4 py-2.5 bg-white hover:bg-rose-50 text-rose-700 border border-rose-200 active:scale-[0.98] text-sm font-semibold rounded-xl shadow-2xs transition-all cursor-pointer disabled:opacity-60 disabled:cursor-not-allowed">
                            <span>Reset Masterlist</span>
                        </button>

                        <button type="submit" id="upload-btn"
                            class="inline-flex items-center justify-center gap-2 px-5 py-2.5 bg-slate-900 hover:bg-slate-800 active:scale-[0.98] text-white text-sm font-semibold rounded-xl shadow-sm transition-all cursor-pointer disabled:opacity-60 disabled:cursor-not-allowed">
                            <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5m-13.5-9L12 3m0 0 4.5 4.5M12 3v13.5" />
                            </svg>
                            <span>Extract Contacts</span>
                        </button>
                    </div>
                </div>
            </form>

            {{-- Step 2: Batch Dispatch & Delivery Audit --}}
            <div class="lg:col-span-5 bg-white rounded-3xl border border-slate-200/80 shadow-sm p-6 sm:p-7 flex flex-col justify-between space-y-6">
                <div class="space-y-4">
                    <div class="flex items-center gap-3.5 pb-4 border-b border-slate-100">
                        <span class="flex h-9 w-9 items-center justify-center rounded-2xl bg-indigo-600 text-white text-xs font-bold tracking-wider shadow-sm shadow-indigo-600/25 shrink-0">
                            02
                        </span>
                        <div>
                            <h2 class="text-base sm:text-lg font-semibold text-slate-900">Batch Dispatch &amp; Audit</h2>
                            <p class="text-xs text-slate-500 mt-0.5">Queue eligible contacts in chunks and verify gateway completion.</p>
                        </div>
                    </div>

                    <div class="rounded-2xl bg-slate-50/90 border border-slate-200/75 p-4 space-y-2.5 text-xs text-slate-600 leading-relaxed">
                        <div class="flex items-center gap-1.5 font-semibold text-slate-800">
                            <svg class="w-4 h-4 text-indigo-600 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9.813 15.904 9 18.75l-.813-2.846a4.5 4.5 0 0 0-3.09-3.09L2.25 12l2.846-.813a4.5 4.5 0 0 0 3.09-3.09L9 5.25l.813 2.846a4.5 4.5 0 0 0 3.09 3.09L15.75 12l-2.846.813a4.5 4.5 0 0 0-3.09 3.09Z" />
                            </svg>
                            <span>Active Cleaning &amp; Skip Rules</span>
                        </div>
                        <ul class="space-y-2 text-slate-600">
                            <li class="flex items-start gap-2">
                                <span class="mt-1.5 h-1.5 w-1.5 rounded-full bg-indigo-500 shrink-0"></span>
                                <span>Strips <code class="px-1.5 py-0.5 rounded bg-white border border-slate-200 font-mono text-[11px] text-slate-800">=</code> and spaces; normalizes <code class="px-1.5 py-0.5 rounded bg-white border border-slate-200 font-mono text-[11px] text-slate-800">+254 / 254</code> to <code class="px-1.5 py-0.5 rounded bg-white border border-slate-200 font-mono text-[11px] text-slate-800">07... / 01...</code></span>
                            </li>
                            <li class="flex items-start gap-2">
                                <span class="mt-1.5 h-1.5 w-1.5 rounded-full bg-indigo-500 shrink-0"></span>
                                <span>Skips <span class="font-semibold text-slate-800">JumiaPayPost</span> &amp; notes containing Kenyan ID or passport numbers</span>
                            </li>
                            <li class="flex items-start gap-2">
                                <span class="mt-1.5 h-1.5 w-1.5 rounded-full bg-indigo-500 shrink-0"></span>
                                <span>Only dispatches to <span class="font-semibold text-emerald-700">eligible</span> unique contacts</span>
                            </li>
                        </ul>
                    </div>

                    {{-- Realtime Sent Tally --}}
                    <div class="flex items-center justify-between gap-3 rounded-2xl bg-slate-50 border border-slate-200/80 px-4 py-2.5 text-xs">
                        <div class="flex items-center gap-2">
                            <span id="live-tally-dot" class="h-2 w-2 rounded-full bg-slate-400"></span>
                            <span class="font-semibold text-slate-700">Realtime Sent Tally</span>
                        </div>
                        <div class="flex items-center gap-2 font-mono">
                            <span id="realtime-sent-counter" class="text-sm font-bold text-indigo-700 tabular-nums">{{ $campaign->total_sent }}</span>
                            <span class="text-slate-400">/</span>
                            <span id="realtime-eligible-total" class="text-slate-600 tabular-nums">{{ $campaign->total_eligible }}</span>
                        </div>
                    </div>

                    <div id="audit-result"
                         class="p-4 rounded-2xl bg-indigo-50/60 border border-indigo-200/60 text-xs text-slate-700 leading-relaxed transition-colors">
                        Click <strong class="font-semibold text-slate-900">Verify All Sent</strong> to confirm every eligible contact in the masterlist has been dispatched.
                    </div>
                </div>

                <div class="pt-4 border-t border-slate-100 flex flex-wrap items-center justify-between gap-3">
                    <span class="text-xs text-slate-500">
                        Eligible Queue: <strong id="eligible-queue-pill" class="font-mono font-semibold text-emerald-700">{{ $campaign->total_eligible }}</strong>
                    </span>

                    <div class="flex flex-wrap items-center gap-2.5">
                        <button type="button" id="retry-failed-btn"
                                class="{{ ($initialFailedCount > 0 || $campaign->status === 'completed_with_errors') ? 'inline-flex' : 'hidden' }} items-center justify-center gap-2 px-4 py-2.5 bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-200/90 active:scale-[0.98] text-sm font-semibold rounded-xl shadow-2xs transition-all cursor-pointer disabled:opacity-60 disabled:cursor-not-allowed">
                            <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0 3.181 3.183a8.25 8.25 0 0 0 13.803-3.7M4.031 9.865a8.25 8.25 0 0 1 13.803-3.7l3.181 3.182m0-4.991v4.99" />
                            </svg>
                            <span>Retry Failed (<span id="retry-failed-count" class="font-mono tabular-nums">{{ $initialFailedCount }}</span>)</span>
                        </button>

                        <button type="button" id="send-batches-btn"
                                class="inline-flex items-center justify-center gap-2 px-5 py-2.5 bg-indigo-600 hover:bg-indigo-700 active:scale-[0.98] text-white text-sm font-semibold rounded-xl shadow-sm shadow-indigo-600/25 transition-all cursor-pointer disabled:opacity-60 disabled:cursor-not-allowed">
                            <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 12 3.269 3.125A59.769 59.769 0 0 1 21.485 12 59.768 59.768 0 0 1 3.27 20.875L5.999 12Zm0 0h7.5" />
                            </svg>
                            <span>Send Messages in Batches</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>

        {{-- Masterlist Preview Table --}}
        <section class="bg-white rounded-3xl border border-slate-200/80 shadow-sm overflow-hidden">
            <div class="px-6 py-5 border-b border-slate-100 flex flex-col md:flex-row md:items-center md:justify-between gap-4">
                <div>
                    <h3 class="text-base sm:text-lg font-semibold text-slate-900">Masterlist Contacts &amp; Filter Audit</h3>
                    <p class="text-xs text-slate-500 mt-0.5">Inspect raw inputs, normalized phone numbers, exclusion reasons, and delivery states.</p>
                </div>

                <div class="flex flex-wrap items-center gap-2.5">
                    <div class="relative flex-1 sm:flex-initial">
                        <svg class="w-4 h-4 text-slate-400 left-3 top-1/2 -translate-y-1/2 pointer-events-none" style="position:absolute" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" />
                        </svg>
                        <input type="search" id="contact-search-input" placeholder="Filter phone or notes..."
                               class="w-full sm:w-56 pl-9 pr-3 py-1.5 text-xs rounded-xl border border-slate-200 bg-slate-50/70 focus:bg-white text-slate-800 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500/25 focus:border-indigo-500 transition">
                    </div>

                    <button type="button" id="refresh-table-btn"
                            class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-xl text-xs font-semibold text-indigo-700 bg-indigo-50/80 hover:bg-indigo-100 active:scale-[0.98] border border-indigo-200/60 transition cursor-pointer">
                        <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0 3.181 3.183a8.25 8.25 0 0 0 13.803-3.7M4.031 9.865a8.25 8.25 0 0 1 13.803-3.7l3.181 3.182m0-4.991v4.99" />
                        </svg>
                        <span>Refresh List</span>
                    </button>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200/80 text-sm">
                    <thead class="bg-slate-50/95 text-slate-500 text-[11px] font-bold uppercase tracking-wider">
                        <tr>
                            <th class="px-5 py-3.5 text-left whitespace-nowrap">Raw Input</th>
                            <th class="px-5 py-3.5 text-left whitespace-nowrap">Normalized</th>
                            <th class="px-5 py-3.5 text-left">Notes / Context</th>
                            <th class="px-5 py-3.5 text-left whitespace-nowrap">Eligibility</th>
                            <th class="px-5 py-3.5 text-left">Reason / Audit</th>
                            <th class="px-5 py-3.5 text-left whitespace-nowrap">SMS Status</th>
                        </tr>
                    </thead>
                    <tbody id="contacts-tbody" class="divide-y divide-slate-100 bg-white">
                        @forelse($contacts as $contact)
                            @php
                                $smsStatus = $contact->sms_status ?? 'pending';
                                $smsBadgeClass = match($smsStatus) {
                                    'sent' => 'bg-emerald-50 text-emerald-700 ring-1 ring-inset ring-emerald-600/20',
                                    'failed' => 'bg-rose-50 text-rose-700 ring-1 ring-inset ring-rose-600/25',
                                    'queued' => 'bg-indigo-50 text-indigo-700 ring-1 ring-inset ring-indigo-600/20',
                                    default => 'bg-slate-100 text-slate-700 ring-1 ring-inset ring-slate-200/80',
                                };
                                $reasonText = filled($contact->error_message)
                                    ? $contact->error_message
                                    : ($contact->exclusion_reason ?? 'Ready for SMS');
                            @endphp
                            <tr class="contact-row hover:bg-slate-50/80 transition-colors">
                                <td class="px-5 py-3.5 font-mono text-xs text-slate-500 whitespace-nowrap">{{ $contact->raw_phone }}</td>
                                <td class="px-5 py-3.5 font-mono text-xs font-semibold text-slate-900 whitespace-nowrap">{{ $contact->phone ?? '—' }}</td>
                                <td class="px-5 py-3.5 text-xs text-slate-700 max-w-xs truncate" title="{{ $contact->notes }}">{{ $contact->notes ?? '—' }}</td>
                                <td class="px-5 py-3.5 whitespace-nowrap">
                                    @if($contact->eligibility_status === 'eligible')
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 text-xs font-semibold rounded-full bg-emerald-50 text-emerald-700 ring-1 ring-inset ring-emerald-600/20">
                                            <span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span>
                                            eligible
                                        </span>
                                    @else
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 text-xs font-semibold rounded-full bg-rose-50 text-rose-700 ring-1 ring-inset ring-rose-600/20">
                                            <span class="h-1.5 w-1.5 rounded-full bg-rose-500"></span>
                                            {{ $contact->eligibility_status }}
                                        </span>
                                    @endif
                                </td>
                                <td class="px-5 py-3.5 text-xs {{ filled($contact->error_message) ? 'text-rose-700 font-medium' : 'text-slate-500' }}" title="{{ $reasonText }}">
                                    {{ $reasonText }}
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap">
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 text-xs font-medium rounded-full {{ $smsBadgeClass }}">
                                        @if($smsStatus === 'failed')
                                            <span class="h-1.5 w-1.5 rounded-full bg-rose-500"></span>
                                        @elseif($smsStatus === 'sent')
                                            <span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span>
                                        @elseif($smsStatus === 'queued')
                                            <span class="h-1.5 w-1.5 rounded-full bg-indigo-500"></span>
                                        @endif
                                        {{ $smsStatus }}
                                    </span>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-6 py-14 text-center">
                                    <div class="mx-auto mb-3 flex h-11 w-11 items-center justify-center rounded-2xl bg-slate-100 text-slate-400">
                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 13.5h3.86a2.25 2.25 0 0 1 2.012 1.244l.256.512a2.25 2.25 0 0 0 2.013 1.244h3.218a2.25 2.25 0 0 0 2.013-1.244l.256-.512a2.25 2.25 0 0 1 2.013-1.244h3.859m-19.5.338V18a2.25 2.25 0 0 0 2.25 2.25h15A2.25 2.25 0 0 0 21.75 18v-4.162c0-.224-.034-.447-.1-.661L19.24 5.338a2.25 2.25 0 0 0-2.15-1.588H6.911a2.25 2.25 0 0 0-2.15 1.588L2.35 13.177a2.25 2.25 0 0 0-.1.661Z" />
                                        </svg>
                                    </div>
                                    <div class="text-sm font-semibold text-slate-700">No masterlist loaded yet</div>
                                    <div class="text-xs text-slate-400 mt-1">Attach a CSV, TXT, or PDF file above and click <span class="font-semibold text-slate-600">Extract Contacts</span> to begin.</div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

    </div>
</div>
@endsection

@pushOnce('scripts')
<script>
    (() => {
        const root = document.querySelector('[data-campaign-id]');
        const initialCampaignKey = root?.dataset.campaignId || @json($campaignPublicKey);
        const apiBase = root?.dataset.apiBase || '/sms-console/api';
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content
            || document.querySelector('#masterlist-form input[name="_token"]')?.value
            || '';

        const msgInput = document.getElementById('default_message');
        const msgCount = document.getElementById('msg-char-count');
        const searchInput = document.getElementById('contact-search-input');
        const templateSelect = document.getElementById('message_template_select');
        const templateNameInput = document.getElementById('new_template_name');
        const setDefaultCheckbox = document.getElementById('set_template_default');
        const saveTemplateBtn = document.getElementById('save-template-btn');
        const updateTemplateBtn = document.getElementById('update-template-btn');
        const deleteTemplateBtn = document.getElementById('delete-template-btn');
        const resetMasterlistBtn = document.getElementById('reset-masterlist-btn');
        const retryFailedBtn = document.getElementById('retry-failed-btn');
        const retryFailedCountEl = document.getElementById('retry-failed-count');
        const fileInput = document.getElementById('masterlist_file');
        const auditBox = document.getElementById('audit-result');
        const realtimeSentEl = document.getElementById('realtime-sent-counter');
        const realtimeEligibleEl = document.getElementById('realtime-eligible-total');
        const liveTallyDot = document.getElementById('live-tally-dot');

        let pollTimer = null;
        let tallyHeartbeatTimer = null;
        let receivedLivePush = false;
        let isRetryingFailed = false;
        let currentCampaignState = {
            public_id: initialCampaignKey,
            status: @json($campaign->status),
            total_failed: {{ (int) ($campaign->total_failed ?? 0) }},
        };
        let currentAuditState = null;

        function escapeHtml(value) {
            return String(value ?? '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');
        }

        function getCampaignKey() {
            return currentCampaignState?.public_id || initialCampaignKey;
        }

        function stopTallyHeartbeat() {
            if (tallyHeartbeatTimer) {
                clearInterval(tallyHeartbeatTimer);
                tallyHeartbeatTimer = null;
            }
        }

        function stopPolling() {
            if (pollTimer) {
                clearInterval(pollTimer);
                pollTimer = null;
            }
            stopTallyHeartbeat();
        }

        function syncRealtimeSentCounter(sentVal, eligibleVal, isProcessing = false) {
            if (realtimeSentEl && sentVal !== undefined) {
                realtimeSentEl.textContent = String(sentVal);
            }
            if (realtimeEligibleEl && eligibleVal !== undefined) {
                realtimeEligibleEl.textContent = String(eligibleVal);
            }
            if (liveTallyDot) {
                liveTallyDot.className = isProcessing
                    ? 'h-2 w-2 rounded-full bg-emerald-500 animate-ping'
                    : 'h-2 w-2 rounded-full bg-indigo-500';
            }
        }

        function startTallyHeartbeat() {
            stopTallyHeartbeat();
            tallyHeartbeatTimer = setInterval(() => {
                const maxEligible = Number(document.getElementById('stat-eligible')?.textContent || 0);
                const currentDisplay = Number(realtimeSentEl?.textContent || 0);
                if (currentDisplay < maxEligible) {
                    syncRealtimeSentCounter(currentDisplay + 1, maxEligible, true);
                }
            }, 900);
        }

        function resetAuditBox() {
            if (!auditBox) return;
            auditBox.className = 'p-4 rounded-2xl bg-indigo-50/60 border border-indigo-200/60 text-xs text-slate-700 leading-relaxed transition-colors';
            auditBox.innerHTML = 'Click <strong class="font-semibold text-slate-900">Verify All Sent</strong> to confirm every eligible contact in the masterlist has been dispatched.';
        }

        async function parseResponse(res) {
            const raw = await res.text();
            try {
                return JSON.parse(raw);
            } catch {
                return { message: `Server returned HTTP ${res.status}. Check routes or application logs.` };
            }
        }

        function syncCharCount() {
            if (!msgInput || !msgCount) return;
            const len = msgInput.value.length;
            const segments = Math.max(1, Math.ceil(len / 160));
            msgCount.textContent = `${len} chars · ${segments} SMS`;
            msgCount.className = len > 160
                ? 'px-2 py-0.5 rounded-md bg-amber-50 text-amber-700 ring-1 ring-inset ring-amber-600/20 text-[11px] font-mono font-semibold'
                : 'px-2 py-0.5 rounded-md bg-slate-100 text-slate-600 text-[11px] font-mono font-medium';
        }
        msgInput?.addEventListener('input', syncCharCount);
        syncCharCount();

        function syncTemplateControls(applyBody = false) {
            if (!templateSelect) return;
            const opt = templateSelect.options[templateSelect.selectedIndex];
            const hasSelected = Boolean(templateSelect.value);
            updateTemplateBtn?.classList.toggle('hidden', !hasSelected);
            deleteTemplateBtn?.classList.toggle('hidden', !hasSelected);

            if (hasSelected && opt) {
                templateNameInput.value = opt.dataset.name || '';
                setDefaultCheckbox.checked = opt.dataset.default === '1';
                if (applyBody && opt.dataset.body !== undefined) {
                    msgInput.value = opt.dataset.body;
                    syncCharCount();
                }
            } else {
                templateNameInput.value = '';
                setDefaultCheckbox.checked = false;
            }
        }
        templateSelect?.addEventListener('change', () => syncTemplateControls(true));
        syncTemplateControls(false);

        async function refreshTemplates(selectId = null, applyBody = false) {
            const res = await fetch(`${apiBase}/templates`, { headers: { 'Accept': 'application/json' } });
            const json = await parseResponse(res);
            if (!res.ok || !Array.isArray(json.data)) return;

            const items = json.data;
            templateSelect.innerHTML = '<option value="">-- Custom / Unsaved Message --</option>' + items.map(t => {
                const safeId = escapeHtml(t.id);
                const safeName = escapeHtml(t.name);
                const safeBody = escapeHtml(t.body);
                const defaultLabel = t.is_default ? ' (Default)' : '';
                return `<option value="${safeId}" data-name="${safeName}" data-body="${safeBody}" data-default="${t.is_default ? '1' : '0'}">${safeName}${defaultLabel}</option>`;
            }).join('');

            if (selectId !== null && selectId !== '') {
                templateSelect.value = String(selectId);
            } else {
                const def = items.find(t => t.is_default) || items[0];
                if (def) templateSelect.value = String(def.id);
            }
            syncTemplateControls(applyBody);
        }

        saveTemplateBtn?.addEventListener('click', async () => {
            const name = templateNameInput.value.trim();
            const body = msgInput.value.trim();
            if (!name || !body) {
                showAlert('Enter both a template label and active SMS message before saving.', 'error');
                return;
            }

            setButtonBusy(saveTemplateBtn, true, 'Saving...');
            try {
                const res = await fetch(`${apiBase}/templates`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
                    body: JSON.stringify({ name, body, is_default: setDefaultCheckbox.checked })
                });
                const json = await parseResponse(res);
                if (!res.ok) {
                    showAlert(json.message || 'Could not save template.', 'error');
                    return;
                }
                showAlert(json.message || 'Message template saved.');
                await refreshTemplates(json.data?.id, false);
            } finally {
                setButtonBusy(saveTemplateBtn, false);
            }
        });

        updateTemplateBtn?.addEventListener('click', async () => {
            const id = templateSelect.value;
            const name = templateNameInput.value.trim();
            const body = msgInput.value.trim();
            if (!id || !name || !body) {
                showAlert('Select a template and provide both name and message text.', 'error');
                return;
            }

            setButtonBusy(updateTemplateBtn, true, 'Updating...');
            try {
                const res = await fetch(`${apiBase}/templates/${id}`, {
                    method: 'PUT',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
                    body: JSON.stringify({ name, body, is_default: setDefaultCheckbox.checked })
                });
                const json = await parseResponse(res);
                if (!res.ok) {
                    showAlert(json.message || 'Could not update template.', 'error');
                    return;
                }
                showAlert(json.message || 'Message template updated.');
                await refreshTemplates(id, false);
            } finally {
                setButtonBusy(updateTemplateBtn, false);
            }
        });

        deleteTemplateBtn?.addEventListener('click', async () => {
            const id = templateSelect.value;
            if (!id) return;

            setButtonBusy(deleteTemplateBtn, true, '...');
            try {
                const res = await fetch(`${apiBase}/templates/${id}`, {
                    method: 'DELETE',
                    headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' }
                });
                const json = await parseResponse(res);
                if (!res.ok) {
                    showAlert(json.message || 'Could not delete template.', 'error');
                    return;
                }
                showAlert(json.message || 'Message template deleted.');
                await refreshTemplates('', true);
            } finally {
                setButtonBusy(deleteTemplateBtn, false);
            }
        });

        function setButtonBusy(btn, busy, busyLabel) {
            if (!btn) return;
            if (busy) {
                btn.dataset.originalHtml = btn.innerHTML;
                btn.disabled = true;
                btn.innerHTML = `
                    <svg class="w-4 h-4 shrink-0 animate-spin" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 0 1 8-8V0C5.373 0 0 5.373 0 12h4z"></path>
                    </svg>
                    <span>${busyLabel}</span>`;
            } else {
                btn.disabled = false;
                if (btn.dataset.originalHtml) btn.innerHTML = btn.dataset.originalHtml;
            }
        }

        function showAlert(message, type = 'success') {
            const box = document.getElementById('alert-box');
            const isError = type === 'error';
            box.className = 'flex items-center justify-between gap-3 px-4 py-3.5 rounded-2xl text-sm font-medium shadow-2xs ' + (
                isError
                    ? 'bg-rose-50 text-rose-800 border border-rose-200/80'
                    : 'bg-emerald-50 text-emerald-800 border border-emerald-200/80'
            );
            box.innerHTML = `
                <div class="flex items-center gap-2.5">
                    <span class="h-2 w-2 rounded-full ${isError ? 'bg-rose-500' : 'bg-emerald-500'} shrink-0"></span>
                    <span>${escapeHtml(message)}</span>
                </div>
                <button type="button" onclick="this.parentElement.classList.add('hidden')" class="text-xs opacity-60 hover:opacity-100 cursor-pointer px-1">✕</button>
            `;
            box.classList.remove('hidden');
        }

        function syncRetryFailedButton(campaign = currentCampaignState, audit = currentAuditState) {
            if (!retryFailedBtn) return;

            const failedCount = Number(
                audit?.failed_count
                ?? campaign?.failed_count
                ?? campaign?.total_failed
                ?? document.getElementById('stat-failed')?.textContent
                ?? 0
            );
            const status = campaign?.status ?? currentCampaignState?.status ?? '';

            if (retryFailedCountEl) {
                retryFailedCountEl.textContent = String(failedCount);
            }

            const shouldShow = failedCount > 0 || status === 'completed_with_errors';
            retryFailedBtn.classList.toggle('hidden', !shouldShow);
            retryFailedBtn.classList.toggle('inline-flex', shouldShow);
            retryFailedBtn.disabled = isRetryingFailed || status === 'processing' || failedCount <= 0;
        }

        function getSmsBadgeMarkup(smsStatus) {
            const status = smsStatus || 'pending';
            const classes = {
                sent: 'bg-emerald-50 text-emerald-700 ring-1 ring-inset ring-emerald-600/20',
                failed: 'bg-rose-50 text-rose-700 ring-1 ring-inset ring-rose-600/25',
                queued: 'bg-indigo-50 text-indigo-700 ring-1 ring-inset ring-indigo-600/20',
            }[status] || 'bg-slate-100 text-slate-700 ring-1 ring-inset ring-slate-200/80';

            const dot = {
                sent: '<span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span>',
                failed: '<span class="h-1.5 w-1.5 rounded-full bg-rose-500"></span>',
                queued: '<span class="h-1.5 w-1.5 rounded-full bg-indigo-500"></span>',
            }[status] || '';

            return `<span class="inline-flex items-center gap-1.5 px-2.5 py-1 text-xs font-medium rounded-full ${classes}">${dot}${escapeHtml(status)}</span>`;
        }

        function updateStats(data) {
            if (!data) return;
            currentCampaignState = { ...currentCampaignState, ...data };

            if (data.total_extracted !== undefined) document.getElementById('stat-extracted').textContent = data.total_extracted;
            if (data.total_eligible !== undefined) {
                document.getElementById('stat-eligible').textContent = data.total_eligible;
                const pill = document.getElementById('eligible-queue-pill');
                if (pill) pill.textContent = data.total_eligible;
            }
            if (data.total_excluded !== undefined) document.getElementById('stat-excluded').textContent = data.total_excluded;
            if (data.total_sent !== undefined) document.getElementById('stat-sent').textContent = data.total_sent;
            if (data.total_failed !== undefined) document.getElementById('stat-failed').textContent = data.total_failed;
            if (data.status) {
                const badge = document.getElementById('campaign-status-badge');
                const dotColor = data.status === 'processing'
                    ? 'bg-indigo-500 animate-pulse'
                    : (data.status === 'completed' ? 'bg-emerald-500' : 'bg-amber-500');
                badge.innerHTML = `<span class="h-2 w-2 rounded-full ${dotColor}"></span>${escapeHtml(data.status)}`;
            }

            const isProcessing = data.status === 'processing';
            if (data.total_sent !== undefined || data.total_eligible !== undefined) {
                syncRealtimeSentCounter(
                    data.total_sent ?? Number(document.getElementById('stat-sent')?.textContent || 0),
                    data.total_eligible ?? Number(document.getElementById('stat-eligible')?.textContent || 0),
                    isProcessing
                );
            }
            if (data.status && !isProcessing) {
                stopTallyHeartbeat();
            }

            syncRetryFailedButton(currentCampaignState, currentAuditState);
        }

        function applyTableFilter() {
            const term = (searchInput?.value || '').trim().toLowerCase();
            document.querySelectorAll('#contacts-tbody tr.contact-row').forEach(row => {
                const matches = !term || row.textContent.toLowerCase().includes(term);
                row.classList.toggle('hidden', !matches);
            });
        }
        searchInput?.addEventListener('input', applyTableFilter);

        async function loadCampaign() {
            const campaignKey = getCampaignKey();
            const res = await fetch(`${apiBase}/campaigns/${campaignKey}`, { headers: { 'Accept': 'application/json' } });
            const json = await parseResponse(res);
            if (!res.ok || !json.data) {
                return null;
            }
            if (json.audit) {
                currentAuditState = json.audit;
            }
            updateStats(json.data);
            return json;
        }

        async function loadContacts(silentOnError = false) {
            const campaignKey = getCampaignKey();
            const res = await fetch(`${apiBase}/campaigns/${campaignKey}/contacts`, { headers: { 'Accept': 'application/json' } });
            const json = await parseResponse(res);
            const rows = Array.isArray(json.data) ? json.data : (Array.isArray(json) ? json : null);
            if (!res.ok || !rows) {
                if (!silentOnError) {
                    showAlert(json.message || 'Could not load masterlist contacts.', 'error');
                }
                return;
            }

            const tbody = document.getElementById('contacts-tbody');

            if (!rows.length) {
                tbody.innerHTML = `
                    <tr>
                        <td colspan="6" class="px-6 py-14 text-center">
                            <div class="mx-auto mb-3 flex h-11 w-11 items-center justify-center rounded-2xl bg-slate-100 text-slate-400">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 13.5h3.86a2.25 2.25 0 0 1 2.012 1.244l.256.512a2.25 2.25 0 0 0 2.013 1.244h3.218a2.25 2.25 0 0 0 2.013-1.244l.256-.512a2.25 2.25 0 0 1 2.013-1.244h3.859m-19.5.338V18a2.25 2.25 0 0 0 2.25 2.25h15A2.25 2.25 0 0 0 21.75 18v-4.162c0-.224-.034-.447-.1-.661L19.24 5.338a2.25 2.25 0 0 0-2.15-1.588H6.911a2.25 2.25 0 0 0-2.15 1.588L2.35 13.177a2.25 2.25 0 0 0-.1.661Z" />
                                </svg>
                            </div>
                            <div class="text-sm font-semibold text-slate-700">No contacts in masterlist</div>
                            <div class="text-xs text-slate-400 mt-1">Upload a CSV, TXT, or PDF file above to populate contacts.</div>
                        </td>
                    </tr>`;
                return;
            }

            tbody.innerHTML = rows.map(c => {
                const isEligible = c.eligibility_status === 'eligible';
                const badgeClass = isEligible
                    ? 'bg-emerald-50 text-emerald-700 ring-1 ring-inset ring-emerald-600/20'
                    : 'bg-rose-50 text-rose-700 ring-1 ring-inset ring-rose-600/20';
                const dotClass = isEligible ? 'bg-emerald-500' : 'bg-rose-500';
                const hasError = Boolean(c.error_message);
                const reasonText = hasError ? c.error_message : (c.exclusion_reason ?? 'Ready for SMS');
                const reasonClass = hasError ? 'text-rose-700 font-medium' : 'text-slate-500';

                return `
                    <tr class="contact-row hover:bg-slate-50/80 transition-colors">
                        <td class="px-5 py-3.5 font-mono text-xs text-slate-500 whitespace-nowrap">${escapeHtml(c.raw_phone ?? '')}</td>
                        <td class="px-5 py-3.5 font-mono text-xs font-semibold text-slate-900 whitespace-nowrap">${escapeHtml(c.phone ?? '—')}</td>
                        <td class="px-5 py-3.5 text-xs text-slate-700 max-w-xs truncate" title="${escapeHtml(c.notes ?? '')}">${escapeHtml(c.notes ?? '—')}</td>
                        <td class="px-5 py-3.5 whitespace-nowrap">
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 text-xs font-semibold rounded-full ${badgeClass}">
                                <span class="h-1.5 w-1.5 rounded-full ${dotClass}"></span>
                                ${escapeHtml(c.eligibility_status)}
                            </span>
                        </td>
                        <td class="px-5 py-3.5 text-xs ${reasonClass}" title="${escapeHtml(reasonText)}">${escapeHtml(reasonText)}</td>
                        <td class="px-5 py-3.5 whitespace-nowrap">${getSmsBadgeMarkup(c.sms_status)}</td>
                    </tr>
                `;
            }).join('');

            applyTableFilter();
        }

        function handleCampaignPayload(payload) {
            if (!payload) return;
            updateStats(payload);

            if (payload.contact_phone && payload.sms_status) {
                loadContacts(true);
            }

            if (payload.status && payload.status !== 'processing') {
                stopPolling();
                loadContacts(true);
            }
        }

        function startPollingIfProcessing(status) {
            stopPolling();
            if (status !== 'processing') return;

            if (!receivedLivePush) {
                startTallyHeartbeat();
            }

            pollTimer = setInterval(async () => {
                const campaignJson = await loadCampaign();
                if (!campaignJson?.data) {
                    stopPolling();
                    return;
                }

                handleCampaignPayload(campaignJson.data);
                if (!receivedLivePush) {
                    await loadContacts(true);
                }

                if (campaignJson.data.status !== 'processing') {
                    stopPolling();
                }
            }, 3000);
        }

        // Public channel subscription — no auth handshake required
        if (window.Echo) {
            window.Echo.channel(`sms-campaign.${getCampaignKey()}`)
                .listen('.campaign.progress', (e) => {
                    receivedLivePush = true;
                    stopTallyHeartbeat();
                    handleCampaignPayload(e);
                });
        }

        resetMasterlistBtn?.addEventListener('click', async () => {
            setButtonBusy(resetMasterlistBtn, true, 'Resetting...');
            stopPolling();
            try {
                const campaignKey = getCampaignKey();
                const res = await fetch(`${apiBase}/campaigns/${campaignKey}/reset`, {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' }
                });
                const json = await parseResponse(res);
                if (!res.ok) {
                    showAlert(json.message || 'Could not reset masterlist.', 'error');
                    return;
                }
                currentAuditState = null;
                if (fileInput) fileInput.value = '';
                resetAuditBox();
                syncRealtimeSentCounter(0, 0, false);
                showAlert(json.message || 'Masterlist reset.');
                if (json.campaign) updateStats(json.campaign);
                await loadContacts(false);
            } finally {
                setButtonBusy(resetMasterlistBtn, false);
                syncRetryFailedButton(currentCampaignState, currentAuditState);
            }
        });

        document.getElementById('masterlist-form').addEventListener('submit', async (e) => {
            e.preventDefault();
            const btn = document.getElementById('upload-btn');
            setButtonBusy(btn, true, 'Extracting...');
            stopPolling();

            try {
                const campaignKey = getCampaignKey();
                const formData = new FormData(e.target);
                const res = await fetch(`${apiBase}/campaigns/${campaignKey}/masterlist`, {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
                    body: formData
                });
                const json = await parseResponse(res);
                if (!res.ok) {
                    showAlert(json.message || 'Failed to process masterlist.', 'error');
                    return;
                }

                currentAuditState = null;
                resetAuditBox();
                showAlert(json.message || 'Contacts extracted and saved successfully.');
                if (json.campaign) updateStats(json.campaign);
                await loadContacts(false);
            } finally {
                setButtonBusy(btn, false);
                syncRetryFailedButton(currentCampaignState, currentAuditState);
            }
        });

        document.getElementById('send-batches-btn').addEventListener('click', async () => {
            const btn = document.getElementById('send-batches-btn');
            setButtonBusy(btn, true, 'Queueing...');

            try {
                const campaignKey = getCampaignKey();
                const message = document.getElementById('default_message').value;
                const batchSize = document.getElementById('batch_size').value;

                const res = await fetch(`${apiBase}/campaigns/${campaignKey}/send`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify({ message, batch_size: Number(batchSize) })
                });
                const json = await parseResponse(res);
                if (!res.ok) {
                    showAlert(json.message || 'Could not queue batches.', 'error');
                    return;
                }

                showAlert(`${json.message} (${json.total_batches} batch(es), ${json.total_queued} eligible messages).`);
                if (json.campaign) updateStats(json.campaign);
                await loadContacts(true);
                startPollingIfProcessing(json.campaign?.status || 'processing');
            } finally {
                setButtonBusy(btn, false);
                syncRetryFailedButton(currentCampaignState, currentAuditState);
            }
        });

        retryFailedBtn?.addEventListener('click', async () => {
            if (isRetryingFailed) return;
            isRetryingFailed = true;
            setButtonBusy(retryFailedBtn, true, 'Retrying...');

            try {
                const campaignKey = getCampaignKey();
                const message = document.getElementById('default_message')?.value || '';
                const batchSize = Number(document.getElementById('batch_size')?.value || 0);
                const payload = {};
                if (message.trim() !== '') payload.message = message.trim();
                if (batchSize > 0) payload.batch_size = batchSize;

                const res = await fetch(`${apiBase}/campaigns/${campaignKey}/retry-failed`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify(payload)
                });
                const json = await parseResponse(res);

                await Promise.all([
                    loadCampaign(),
                    loadContacts(true),
                ]);

                if (!res.ok) {
                    showAlert(json.message || `Could not retry failed contacts (HTTP ${res.status}).`, 'error');
                    return;
                }

                showAlert(json.message || 'Failed contacts queued for retry.');
                if (json.campaign) updateStats(json.campaign);
                startPollingIfProcessing(json.campaign?.status || 'processing');
            } catch (_) {
                await Promise.all([
                    loadCampaign(),
                    loadContacts(true),
                ]);
                showAlert('Network or server error while retrying failed contacts.', 'error');
            } finally {
                isRetryingFailed = false;
                setButtonBusy(retryFailedBtn, false);
                syncRetryFailedButton(currentCampaignState, currentAuditState);
            }
        });

        document.getElementById('run-audit-btn').addEventListener('click', async () => {
            const btn = document.getElementById('run-audit-btn');
            setButtonBusy(btn, true, 'Auditing...');

            try {
                const campaignKey = getCampaignKey();
                const res = await fetch(`${apiBase}/campaigns/${campaignKey}/audit`, { headers: { 'Accept': 'application/json' } });
                const audit = await parseResponse(res);

                if (!res.ok) {
                    auditBox.className = 'p-4 rounded-2xl bg-rose-50 border border-rose-200/80 text-xs text-rose-900 font-medium';
                    auditBox.textContent = audit.message || 'Could not run delivery audit.';
                    return;
                }

                currentAuditState = audit;
                syncRetryFailedButton(currentCampaignState, currentAuditState);

                if (audit.all_eligible_sent) {
                    auditBox.className = 'p-4 rounded-2xl bg-emerald-50 border border-emerald-200/80 text-xs text-emerald-900 font-medium';
                    auditBox.textContent = `Verified: All ${audit.eligible_total} eligible masterlist numbers have been sent (${audit.sent_count} sent, ${audit.failed_count} failed).`;
                } else {
                    auditBox.className = 'p-4 rounded-2xl bg-amber-50 border border-amber-200/80 text-xs text-amber-900 font-medium';
                    auditBox.textContent = `Pending check: ${audit.sent_count}/${audit.eligible_total} sent, ${audit.unprocessed_count} still unprocessed/queued (${(audit.unprocessed_phones || []).join(', ') || 'none'}).`;
                }
            } finally {
                setButtonBusy(btn, false);
            }
        });

        document.getElementById('refresh-table-btn').addEventListener('click', async () => {
            await Promise.all([
                loadCampaign(),
                loadContacts(false),
            ]);
        });

        syncRetryFailedButton(currentCampaignState, currentAuditState);
        startPollingIfProcessing(@json($campaign->status));
    })();
</script>
@endPushOnce