@extends('layouts.app')

@section('title', 'PickUp Hub | Incoming Create')

@section('content')
<div class="min-h-[85vh] flex items-center justify-center py-6 sm:py-12 px-3 sm:px-6 lg:px-8 bg-gradient-to-br from-slate-900 via-zinc-900 to-indigo-950 overflow-x-hidden">
    <div class="w-full max-w-2xl mx-auto">

        <!-- Main Card -->
        <div class="bg-white/95 dark:bg-slate-900/90 backdrop-blur-xl shadow-2xl rounded-2xl sm:rounded-3xl p-4 sm:p-8 border border-white/20 transition-all duration-300 w-full box-border">

            <!-- Header -->
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-5 mb-5 border-b border-slate-100 dark:border-slate-800">
                <div>
                    <h1 class="text-xl sm:text-2xl font-extrabold text-slate-900 dark:text-white flex items-center gap-2">
                        <span class="text-2xl sm:text-3xl">📥</span> Batch Incoming Packages Intake
                    </h1>
                    <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 mt-1">Scan arriving packages, record inbound courier, and log station inventory.</p>
                </div>
                <a href="{{ route('dashboard.index') }}" class="inline-flex items-center justify-center gap-1.5 px-4 py-2 text-xs font-semibold text-indigo-600 dark:text-indigo-400 bg-indigo-50 dark:bg-indigo-950/50 hover:bg-indigo-100 dark:hover:bg-indigo-900 rounded-full transition-all duration-200 shadow-sm self-start sm:self-auto">
                    &larr; Dashboard
                </a>
            </div>

            <!-- Success Message -->
            @if(session('success'))
                <div class="mb-5 p-4 bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800 text-emerald-800 dark:text-emerald-300 rounded-2xl flex items-start gap-3 shadow-sm text-xs sm:text-sm" role="alert">
                    <svg class="w-5 h-5 text-emerald-500 mt-0.5 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                    <div class="font-medium">{{ session('success') }}</div>
                </div>
            @endif

            <!-- Validation Errors -->
            @if($errors->any())
                <div class="mb-5 p-4 bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800 text-rose-800 dark:text-rose-300 rounded-2xl shadow-sm" role="alert">
                    <div class="flex items-center gap-2 font-semibold text-xs mb-1">
                        <svg class="w-4 h-4 text-rose-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
                        Please check inputs:
                    </div>
                    <ul class="list-disc list-inside text-xs space-y-1">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <!-- Scan Feedback Banner -->
            <div id="scanFeedbackBanner" class="hidden mb-4 px-3.5 py-2.5 rounded-xl border text-xs font-semibold flex items-center gap-2.5" role="status">
                <span id="scanFeedbackDot" class="w-2 h-2 rounded-full shrink-0"></span>
                <span id="scanFeedbackText"></span>
            </div>

            <!-- Main Form (Submits Batch Array) -->
            <form action="{{ route('operations.incoming.store') }}" method="POST" class="space-y-5 w-full" id="batchIncomingForm">
                @csrf

                <!-- Metadata Grid -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <!-- Station Selection -->
                    <div>
                        <label for="station" class="block text-xs font-bold uppercase tracking-wider text-slate-700 dark:text-slate-300 mb-1.5">
                            Station <span class="text-slate-400 font-normal lowercase">(optional)</span>
                        </label>
                        <select class="w-full px-3 sm:px-4 py-2.5 sm:py-3 bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-700 rounded-xl text-slate-900 dark:text-white text-xs sm:text-sm focus:ring-2 focus:ring-indigo-500 focus:outline-none transition-all" name="station" id="station" @disabled(! $isPrivileged)>
                            @if($isPrivileged)<option value="" class="bg-white dark:bg-slate-900 text-slate-400">-- Select Hub Station --</option>@endif
                            @foreach($stations ?? [] as $st)
                                <option value="{{ $st->name }}" {{ (!$isPrivileged || old('station') == $st->name) ? 'selected' : '' }} class="bg-white dark:bg-slate-900 text-slate-900 dark:text-white py-2">
                                    {{ $st->name }}
                                </option>
                            @endforeach
                        </select>
                        <p class="mt-1.5 text-[11px] text-slate-500 dark:text-slate-400">
                            Logged in for station: <span class="font-semibold text-indigo-600 dark:text-indigo-400">{{ auth()->user()->name ?? auth()->user()->email }}</span>
                        </p>
                    </div>

                    <!-- Inbound Courier Selection -->
                    <div>
                        <label for="inbound_courier" class="block text-xs font-bold uppercase tracking-wider text-slate-700 dark:text-slate-300 mb-1.5">
                            Inbound Courier <span class="text-rose-500">*</span>
                        </label>
                        <select class="w-full px-3 sm:px-4 py-2.5 sm:py-3 bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-700 rounded-xl text-slate-900 dark:text-white text-xs sm:text-sm focus:ring-2 focus:ring-indigo-500"
                                id="inbound_courier" name="inbound_courier" required>
                            <option value="">-- Select Courier --</option>
                            @foreach(['G4S', 'Lakeland', 'Elegant', 'Kimcindy', 'BeeJohns'] as $courier)
                                <option value="{{ $courier }}" {{ old('inbound_courier') == $courier ? 'selected' : '' }}>{{ $courier }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <!-- Courier Phone Number & Linehaul ID Grid -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="courier_phone" class="block text-xs font-bold uppercase tracking-wider text-slate-700 dark:text-slate-300 mb-1.5">
                            Courier Driver / Manager Phone <span class="text-slate-400 font-normal lowercase">(for delivery acknowledgment)</span>
                        </label>
                        <input type="text" class="w-full px-3 sm:px-4 py-2.5 sm:py-3 bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-700 rounded-xl text-slate-900 dark:text-white placeholder-slate-400 text-xs sm:text-sm focus:ring-2 focus:ring-indigo-500"
                               id="courier_phone" name="courier_phone" value="{{ old('courier_phone') }}" placeholder="e.g. +254712345678" required>
                    </div>

                    <div>
                        <label for="linehaul_id" class="block text-xs font-bold uppercase tracking-wider text-slate-700 dark:text-slate-300 mb-1.5">
                            Linehaul ID / Dispatch Reference <span class="text-rose-500">*</span>
                        </label>
                        <input type="text" class="w-full px-3 sm:px-4 py-2.5 sm:py-3 bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-700 rounded-xl text-slate-900 dark:text-white placeholder-slate-400 text-xs sm:text-sm focus:ring-2 focus:ring-indigo-500"
                               id="linehaul_id" name="linehaul_id" value="{{ old('linehaul_id') }}" placeholder="e.g. LH-2026-001" required>
                    </div>
                </div>

                <!-- Camera Toggle Button -->
                <div>
                    <button type="button" id="toggleScannerBtn" onclick="toggleScanner()"
                            class="w-full py-3 px-4 bg-gradient-to-r from-slate-900 to-indigo-900 hover:from-slate-800 hover:to-indigo-800 text-white font-semibold rounded-2xl shadow-lg transition-all flex items-center justify-center gap-3 text-xs sm:text-sm cursor-pointer">
                        <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="currentColor" class="bi bi-camera-fill text-indigo-300 shrink-0" viewBox="0 0 16 16">
                            <path d="M10.5 8.5a2.5 2.5 0 1 1-5 0 2.5 2.5 0 0 1 5 0z"/>
                            <path d="M2 4a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2h-1.72a2 2 0 0 1-1.414-.586l-.828-.828A2 2 0 0 0 9.172 2H6.828a2 2 0 0 0-1.414.586l-.828.828A2 2 0 0 1 3.172 4H2zm.5 2a.5.5 0 1 1 0-1 .5.5 0 0 1 0 1zm9 2.5a3.5 3.5 0 1 1-7 0 3.5 3.5 0 0 1 7 0z"/>
                        </svg>
                        <span id="toggleBtnText">Open Live Camera Scanner for Incoming Intake</span>
                    </button>
                </div>

                <!-- Collapsible Camera Viewport -->
                <div id="scannerContainer" class="hidden p-3 sm:p-4 bg-slate-950 rounded-2xl shadow-inner border border-slate-800 text-white w-full box-border transition-all">
                    <div id="scannerInnerWrap" class="max-w-2xl mx-auto w-full flex flex-col gap-3">
                        <div class="flex flex-wrap justify-between items-center gap-2">
                            <span class="text-[11px] sm:text-xs font-bold uppercase tracking-wider text-rose-400 flex items-center gap-1.5">
                                <span class="w-2 h-2 rounded-full bg-rose-500 animate-pulse"></span> Continuous Scanning
                            </span>
                            <div class="flex items-center gap-1.5 sm:gap-2 ml-auto flex-wrap justify-end">
                                <label for="cameraSelect" class="sr-only">Select Camera</label>
                                <select id="cameraSelect" onchange="switchCamera(this.value)" class="max-w-[180px] sm:max-w-xs px-2.5 py-1 text-xs bg-slate-900 text-slate-200 border border-slate-700 rounded-lg focus:outline-none focus:ring-1 focus:ring-indigo-500 cursor-pointer">
                                    <option value="">Default / Auto Camera</option>
                                </select>
                                <button type="button" id="toggleTorchBtn" onclick="toggleTorch()" class="hidden inline-flex items-center gap-1 px-2.5 py-1 text-xs font-semibold text-slate-200 bg-slate-800 hover:bg-slate-700 border border-slate-700 rounded-lg transition cursor-pointer">
                                    <svg class="w-3.5 h-3.5 text-amber-300" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                                    <span id="torchBtnText">Torch Off</span>
                                </button>
                                <button type="button" id="toggleFullscreenBtn" onclick="toggleFullscreenScan()" class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-semibold text-indigo-300 bg-slate-800 hover:bg-slate-700 border border-slate-700 rounded-lg transition cursor-pointer">
                                    <svg id="fullscreenExpandIcon" class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 8V4m0 0h4M4 4l5 5m11-1V4m0 0h-4m4 0l-5 5M4 16v4m0 0h4m-4 0l5-5m11 5l-5-5m5 5v-4m0 4h-4"/></svg>
                                    <svg id="fullscreenExitIcon" class="w-3.5 h-3.5 hidden" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 4v5H4m16 0h-5V4M4 15h5v5m11-5h-5v5"/></svg>
                                    <span id="fullscreenBtnText">Full Screen</span>
                                </button>
                                <button type="button" id="scannerCloseBtn" onclick="closeScanner()" class="px-2.5 py-1 text-xs text-slate-300 bg-slate-800 hover:bg-slate-700 border border-slate-700 rounded-lg shrink-0 cursor-pointer">Close</button>
                            </div>
                        </div>

                        <div id="fullscreenScanToast" class="hidden px-3.5 py-2 rounded-xl border text-xs font-semibold flex items-center gap-2.5">
                            <span id="fullscreenToastDot" class="w-2 h-2 rounded-full shrink-0"></span>
                            <span id="fullscreenToastText"></span>
                        </div>

                        <div id="viewfinderFrame" style="width: 100%; min-height: 280px; height: clamp(280px, 55dvh, 480px); position: relative;" class="relative rounded-xl overflow-hidden bg-black border border-slate-800 ring-1 ring-white/10 transition-all duration-150">
                            <div id="reader" class="w-full h-full"></div>
                            <div id="viewfinderOverlayBorder" class="pointer-events-none absolute inset-3 sm:inset-4 rounded-lg border border-indigo-400/25 transition-all duration-150"></div>
                        </div>

                        <div id="cameraErrorMsg" class="text-rose-400 text-xs mt-2 hidden space-y-2"></div>
                        <div class="text-center text-slate-400 text-[11px] sm:text-xs">Scanned barcodes will append to the queue automatically.</div>
                    </div>
                </div>

                <!-- Manual Code Input Row -->
                <div class="flex flex-col sm:flex-row gap-2 w-full">
                    <input type="text" id="manual_code_input" autocomplete="off" autocapitalize="off" spellcheck="false" onkeydown="if(event.key === 'Enter') { event.preventDefault(); addScannedCodeManually(); }" class="w-full sm:flex-1 px-4 py-3 bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-700 rounded-xl text-slate-900 dark:text-white placeholder-slate-400 text-xs sm:text-sm" placeholder="Type barcode and press Add or Enter...">
                    <button type="button" onclick="addScannedCodeManually()" class="w-full sm:w-auto px-5 py-3 bg-indigo-600 hover:bg-indigo-500 text-white font-semibold rounded-xl text-xs sm:text-sm transition shrink-0 cursor-pointer">Add to Queue</button>
                </div>

                <!-- Scanned Batch Queue Table/List -->
                <div class="border border-slate-200 dark:border-slate-800 rounded-2xl overflow-hidden w-full">
                    <div class="bg-slate-50 dark:bg-slate-800/60 px-4 py-3 flex justify-between items-center border-b border-slate-200 dark:border-slate-800">
                        <span class="text-xs font-bold uppercase tracking-wider text-slate-700 dark:text-slate-300">Incoming Packages Queue</span>
                        <span id="queueCountBadge" class="px-2.5 py-0.5 text-xs font-bold bg-indigo-100 dark:bg-indigo-950 text-indigo-600 dark:text-indigo-400 rounded-full">0 items</span>
                    </div>
                    <div id="batchQueueContainer" class="max-h-48 overflow-y-auto divide-y divide-slate-100 dark:divide-slate-800">
                        <div id="emptyQueueMsg" class="p-6 text-center text-xs sm:text-sm text-slate-400">No packages scanned yet. Use camera or manual entry above.</div>
                    </div>
                </div>

                <!-- Hidden inputs container injected dynamically via JS for form submission -->
                <div id="hiddenInputsContainer"></div>

                <!-- Final Submit Button -->
                <button type="submit" id="submitBatchBtn" class="w-full py-3.5 sm:py-4 px-4 bg-emerald-600 hover:bg-emerald-500 text-white font-bold rounded-xl shadow-lg shadow-emerald-600/20 transition flex items-center justify-center gap-2 text-xs sm:text-sm opacity-50 cursor-not-allowed" disabled>
                    <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="currentColor" class="bi bi-send-check shrink-0" viewBox="0 0 16 16">
                        <path fill-rule="evenodd" d="M15.964.686a.5.5 0 0 0-.65-.65L.767 5.855H.766l-.452.18a.5.5 0 0 0-.082.887l.41.26.001.002 4.995 3.178 3.178 4.995.002.002.26.41a.5.5 0 0 0 .887-.082l5.17-14.546zm-1.214 1.15L6.5 10.15l-.653-.413L1.5 6.908l13.25-5.072z"/>
                    </svg>
                    <span>Confirm Inbound Intake & Save Batch Inventory</span>
                </button>
            </form>

        </div>
    </div>
</div>

<!-- Include HTML5-QRCode Scanner CDN (PINNED MINIFIED) -->
<script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js" type="text/javascript"></script>
<script>
    let scannedPackages = [];
    let html5QrCode = null;
    let isScannerOpen = false;
    let startingCamera = false;
    let scannerSessionToken = 0;
    let isFullscreenScan = false;
    let activeDeviceId = '';
    let activeVideoTrack = null;
    let supportsTorch = false;
    let isTorchOn = false;
    let flashTimeout = null;
    let audioCtx = null;
    let lastScanCode = '';
    let lastScanTime = 0;

    const scannerContainer = document.getElementById('scannerContainer');
    const scannerInnerWrap = document.getElementById('scannerInnerWrap');
    const viewfinderFrame = document.getElementById('viewfinderFrame');
    const viewfinderOverlayBorder = document.getElementById('viewfinderOverlayBorder');
    const scanFeedbackBanner = document.getElementById('scanFeedbackBanner');
    const scanFeedbackDot = document.getElementById('scanFeedbackDot');
    const scanFeedbackText = document.getElementById('scanFeedbackText');
    const fullscreenScanToast = document.getElementById('fullscreenScanToast');
    const fullscreenToastDot = document.getElementById('fullscreenToastDot');
    const fullscreenToastText = document.getElementById('fullscreenToastText');
    const toggleTorchBtn = document.getElementById('toggleTorchBtn');
    const torchBtnText = document.getElementById('torchBtnText');
    const fullscreenBtnText = document.getElementById('fullscreenBtnText');
    const fullscreenExpandIcon = document.getElementById('fullscreenExpandIcon');
    const fullscreenExitIcon = document.getElementById('fullscreenExitIcon');
    const scannerCloseBtn = document.getElementById('scannerCloseBtn');
    const toggleScannerBtn = document.getElementById('toggleScannerBtn');

    function isSessionActive(token) {
        return isScannerOpen && token === scannerSessionToken;
    }

    function playAudioSignal(type) {
        try {
            if (!audioCtx) audioCtx = new (window.AudioContext || window.webkitAudioContext)();
            if (audioCtx.state === 'suspended') audioCtx.resume();
            if (type === 'success') {
                const osc = audioCtx.createOscillator();
                const gain = audioCtx.createGain();
                osc.type = 'sine';
                osc.frequency.setValueAtTime(880, audioCtx.currentTime);
                gain.gain.setValueAtTime(0.15, audioCtx.currentTime);
                gain.gain.exponentialRampToValueAtTime(0.01, audioCtx.currentTime + 0.15);
                osc.connect(gain);
                gain.connect(audioCtx.destination);
                osc.start();
                osc.stop(audioCtx.currentTime + 0.15);
            } else if (type === 'error') {
                [0, 0.12].forEach((delay) => {
                    const osc = audioCtx.createOscillator();
                    const gain = audioCtx.createGain();
                    osc.type = 'sawtooth';
                    osc.frequency.setValueAtTime(220, audioCtx.currentTime + delay);
                    gain.gain.setValueAtTime(0.2, audioCtx.currentTime + delay);
                    gain.gain.exponentialRampToValueAtTime(0.01, audioCtx.currentTime + delay + 0.1);
                    osc.connect(gain);
                    gain.connect(audioCtx.destination);
                    osc.start(audioCtx.currentTime + delay);
                    osc.stop(audioCtx.currentTime + delay + 0.1);
                });
            }
        } catch (_) {}
    }

    function setScanFeedback(message, type = 'success') {
        if (!message) {
            scanFeedbackBanner?.classList.add('hidden');
            fullscreenScanToast?.classList.add('hidden');
            return;
        }
        const isError = type === 'error';

        if (scanFeedbackBanner && scanFeedbackDot && scanFeedbackText) {
            scanFeedbackBanner.className = isError
                ? 'mb-4 px-3.5 py-2.5 rounded-xl border border-rose-200 dark:border-rose-800 bg-rose-50 dark:bg-rose-950/40 text-rose-800 dark:text-rose-300 text-xs font-semibold flex items-center gap-2.5'
                : 'mb-4 px-3.5 py-2.5 rounded-xl border border-emerald-200 dark:border-emerald-800 bg-emerald-50 dark:bg-emerald-950/40 text-emerald-800 dark:text-emerald-300 text-xs font-semibold flex items-center gap-2.5';
            scanFeedbackDot.className = `w-2 h-2 rounded-full shrink-0 ${isError ? 'bg-rose-500' : 'bg-emerald-500'}`;
            scanFeedbackText.textContent = message;
            scanFeedbackBanner.classList.remove('hidden');
        }

        if (fullscreenScanToast && fullscreenToastDot && fullscreenToastText) {
            fullscreenScanToast.className = isError
                ? 'px-3.5 py-2 rounded-xl border border-rose-500/40 bg-rose-950/90 text-rose-200 text-xs font-semibold flex items-center gap-2.5 shadow-lg'
                : 'px-3.5 py-2 rounded-xl border border-emerald-500/40 bg-emerald-950/90 text-emerald-200 text-xs font-semibold flex items-center gap-2.5 shadow-lg';
            fullscreenToastDot.className = `w-2 h-2 rounded-full shrink-0 ${isError ? 'bg-rose-400' : 'bg-emerald-400'}`;
            fullscreenToastText.textContent = message;
            fullscreenScanToast.classList.toggle('hidden', !isFullscreenScan);
        }
    }

    function triggerScanFlash(type) {
        if (!viewfinderFrame || !viewfinderOverlayBorder) return;
        if (flashTimeout) clearTimeout(flashTimeout);

        viewfinderFrame.classList.remove('ring-1', 'ring-white/10', 'ring-4', 'ring-emerald-400', 'ring-rose-500', 'shadow-lg', 'shadow-emerald-500/30', 'shadow-rose-500/30');
        viewfinderOverlayBorder.classList.remove('border', 'border-2', 'border-indigo-400/25', 'border-emerald-400', 'border-rose-500', 'bg-emerald-400/10', 'bg-rose-500/10');

        if (type === 'success') {
            viewfinderFrame.classList.add('ring-4', 'ring-emerald-400', 'shadow-lg', 'shadow-emerald-500/30');
            viewfinderOverlayBorder.classList.add('border-2', 'border-emerald-400', 'bg-emerald-400/10');
        } else if (type === 'error') {
            viewfinderFrame.classList.add('ring-4', 'ring-rose-500', 'shadow-lg', 'shadow-rose-500/30');
            viewfinderOverlayBorder.classList.add('border-2', 'border-rose-500', 'bg-rose-500/10');
        } else {
            viewfinderFrame.classList.add('ring-1', 'ring-white/10');
            viewfinderOverlayBorder.classList.add('border', 'border-indigo-400/25');
            return;
        }

        flashTimeout = setTimeout(() => {
            viewfinderFrame.classList.remove('ring-4', 'ring-emerald-400', 'ring-rose-500', 'shadow-lg', 'shadow-emerald-500/30', 'shadow-rose-500/30');
            viewfinderFrame.classList.add('ring-1', 'ring-white/10');
            viewfinderOverlayBorder.classList.remove('border-2', 'border-emerald-400', 'border-rose-500', 'bg-emerald-400/10', 'bg-rose-500/10');
            viewfinderOverlayBorder.classList.add('border', 'border-indigo-400/25');
        }, 450);
    }

    function updateFullscreenUi() {
        if (!scannerContainer || !scannerInnerWrap || !viewfinderFrame) return;

        if (isFullscreenScan) {
            scannerContainer.className = 'fixed inset-0 z-50 w-screen h-screen rounded-none bg-slate-950 p-4 sm:p-6 flex flex-col justify-between overflow-y-auto text-white transition-all';
            scannerInnerWrap.className = 'w-full max-w-5xl mx-auto flex-1 flex flex-col justify-between gap-3';
            viewfinderFrame.style.height = 'clamp(320px, 64dvh, 720px)';
            if (fullscreenBtnText) fullscreenBtnText.textContent = 'Exit Full Screen';
            fullscreenExpandIcon?.classList.add('hidden');
            fullscreenExitIcon?.classList.remove('hidden');
            if (fullscreenScanToast && fullscreenToastText?.textContent) {
                fullscreenScanToast.classList.remove('hidden');
            }
        } else {
            scannerContainer.className = (isScannerOpen ? '' : 'hidden ') + 'p-3 sm:p-4 bg-slate-950 rounded-2xl shadow-inner border border-slate-800 text-white w-full box-border transition-all';
            scannerInnerWrap.className = 'max-w-2xl mx-auto w-full flex flex-col gap-3';
            viewfinderFrame.style.height = 'clamp(280px, 55dvh, 480px)';
            if (fullscreenBtnText) fullscreenBtnText.textContent = 'Full Screen';
            fullscreenExpandIcon?.classList.remove('hidden');
            fullscreenExitIcon?.classList.add('hidden');
            fullscreenScanToast?.classList.add('hidden');
        }
    }

    function updateTorchUi() {
        if (!toggleTorchBtn || !torchBtnText) return;
        toggleTorchBtn.classList.toggle('hidden', !supportsTorch);
        torchBtnText.textContent = isTorchOn ? 'Torch On' : 'Torch Off';
        toggleTorchBtn.classList.toggle('border-amber-400/50', isTorchOn);
        toggleTorchBtn.classList.toggle('bg-amber-400/20', isTorchOn);
        toggleTorchBtn.classList.toggle('text-amber-300', isTorchOn);
        toggleTorchBtn.classList.toggle('border-slate-700', !isTorchOn);
        toggleTorchBtn.classList.toggle('bg-slate-800', !isTorchOn);
        toggleTorchBtn.classList.toggle('text-slate-200', !isTorchOn);
    }

    function detectTorchSupport() {
        supportsTorch = false;
        isTorchOn = false;
        activeVideoTrack = null;

        try {
            const readerEl = document.getElementById('reader');
            const videoEl = readerEl?.querySelector('video');
            const track = videoEl?.srcObject?.getVideoTracks?.()?.[0] || null;
            if (track && typeof track.getCapabilities === 'function') {
                const caps = track.getCapabilities();
                if (caps && caps.torch) {
                    activeVideoTrack = track;
                    supportsTorch = true;
                }
            }
        } catch (_) {}

        updateTorchUi();
    }

    async function setTorchState(enabled) {
        if (!activeVideoTrack || !supportsTorch || typeof activeVideoTrack.applyConstraints !== 'function') {
            return false;
        }
        try {
            await activeVideoTrack.applyConstraints({
                advanced: [{ torch: Boolean(enabled) }],
            });
            isTorchOn = Boolean(enabled);
            updateTorchUi();
            return true;
        } catch (_) {
            setScanFeedback('Unable to toggle camera flashlight on this device.', 'error');
            return false;
        }
    }

    async function toggleTorch() {
        if (!supportsTorch || !activeVideoTrack) return;
        await setTorchState(!isTorchOn);
    }

    async function restartCameraForViewport() {
        if (!isScannerOpen) return;
        await stopCamera();
        await nextAnimationFrame();
        await nextAnimationFrame();
        if (!isScannerOpen) return;
        await startCamera(activeDeviceId);
    }

    async function enterFullscreenScan() {
        if (!isScannerOpen) return;
        isFullscreenScan = true;
        updateFullscreenUi();
        try {
            if (scannerContainer?.requestFullscreen) {
                await scannerContainer.requestFullscreen();
            } else if (scannerContainer?.webkitRequestFullscreen) {
                scannerContainer.webkitRequestFullscreen();
            }
        } catch (_) {}
        await restartCameraForViewport();
    }

    async function exitFullscreenScan() {
        isFullscreenScan = false;
        updateFullscreenUi();
        try {
            if (document.fullscreenElement && document.exitFullscreen) {
                await document.exitFullscreen();
            } else if (document.webkitFullscreenElement && document.webkitExitFullscreen) {
                document.webkitExitFullscreen();
            }
        } catch (_) {}
        if (isScannerOpen) {
            await restartCameraForViewport();
        }
    }

    async function toggleFullscreenScan() {
        if (isFullscreenScan) {
            await exitFullscreenScan();
        } else {
            await enterFullscreenScan();
        }
    }

    function handleFullscreenChange() {
        const fsEl = document.fullscreenElement || document.webkitFullscreenElement;
        if (!fsEl && isFullscreenScan) {
            isFullscreenScan = false;
            updateFullscreenUi();
            if (isScannerOpen) {
                restartCameraForViewport();
            }
        }
    }

    function handleFullscreenKeyDown(event) {
        if (event.key === 'Escape' && isFullscreenScan) {
            exitFullscreenScan();
        }
    }

    document.addEventListener('fullscreenchange', handleFullscreenChange);
    document.addEventListener('webkitfullscreenchange', handleFullscreenChange);
    window.addEventListener('keydown', handleFullscreenKeyDown);

    function showCameraError(msg, isPermissionDenied = false) {
        const errorMsgDiv = document.getElementById('cameraErrorMsg');
        if (!errorMsgDiv) return;

        errorMsgDiv.innerHTML = '';

        const textEl = document.createElement('div');
        textEl.textContent = msg;
        errorMsgDiv.appendChild(textEl);

        if (isPermissionDenied) {
            const helpEl = document.createElement('div');
            helpEl.className = 'text-slate-300 text-[11px] leading-relaxed';
            helpEl.textContent = 'To reset: tap the site/lock/tune icon in the address bar → Camera → Allow (also check OS Camera permissions and ensure HTTPS), then click Retry Camera.';
            errorMsgDiv.appendChild(helpEl);
        }

        const retryBtn = document.createElement('button');
        retryBtn.type = 'button';
        retryBtn.className = 'px-3 py-1.5 text-xs font-semibold bg-indigo-600 hover:bg-indigo-500 text-white rounded-lg transition cursor-pointer';
        retryBtn.textContent = 'Retry Camera';
        retryBtn.addEventListener('click', () => {
            clearCameraError();
            startCamera(activeDeviceId);
        });
        errorMsgDiv.appendChild(retryBtn);

        errorMsgDiv.classList.remove('hidden');
    }

    function clearCameraError() {
        const errorMsgDiv = document.getElementById('cameraErrorMsg');
        if (!errorMsgDiv) return;
        errorMsgDiv.innerHTML = '';
        errorMsgDiv.classList.add('hidden');
    }

    async function checkCameraPermissionState() {
        if (!navigator.permissions || !navigator.permissions.query) return null;
        try {
            const status = await navigator.permissions.query({ name: 'camera' });
            return status.state;
        } catch (_) {
            return null;
        }
    }

    async function refreshCameraList(selectedId = '') {
        const selectEl = document.getElementById('cameraSelect');
        if (!selectEl || !navigator.mediaDevices || !navigator.mediaDevices.enumerateDevices) {
            return [];
        }

        try {
            const devices = await navigator.mediaDevices.enumerateDevices();
            const videoDevices = devices.filter(d => d.kind === 'videoinput');

            selectEl.innerHTML = '';
            if (videoDevices.length === 0) {
                const opt = document.createElement('option');
                opt.value = '';
                opt.textContent = 'Default Camera';
                selectEl.appendChild(opt);
                return [];
            }

            videoDevices.forEach((device, idx) => {
                const opt = document.createElement('option');
                opt.value = device.deviceId;
                opt.textContent = device.label || `Camera ${idx + 1}`;
                if (selectedId && device.deviceId === selectedId) {
                    opt.selected = true;
                }
                selectEl.appendChild(opt);
            });

            return videoDevices;
        } catch (_) {
            return [];
        }
    }

    async function getPreferredCameraConfig(explicitDeviceId = '') {
        if (explicitDeviceId) {
            return { deviceId: { exact: explicitDeviceId } };
        }

        try {
            if (navigator.mediaDevices && navigator.mediaDevices.enumerateDevices) {
                const devices = await navigator.mediaDevices.enumerateDevices();
                const videoDevices = devices.filter(d => d.kind === 'videoinput');
                const rear = videoDevices.find(d =>
                    /back|rear|environment|traseira|arrière|rück/i.test(d.label || '')
                );
                if (rear && rear.deviceId) {
                    return { deviceId: { exact: rear.deviceId } };
                }
            }
        } catch (_) {}

        return { facingMode: 'environment' };
    }

    function stopMediaTracksInReader() {
        try {
            const readerEl = document.getElementById('reader');
            const videos = readerEl ? Array.from(readerEl.querySelectorAll('video')) : [];
            videos.forEach((videoEl) => {
                const stream = videoEl.srcObject;
                if (stream && typeof stream.getTracks === 'function') {
                    stream.getTracks().forEach((track) => {
                        try { track.stop(); } catch (_) {}
                    });
                }
                try { videoEl.srcObject = null; } catch (_) {}
            });
            if (readerEl) {
                readerEl.innerHTML = '';
            }
        } catch (_) {}
    }

    async function stopCamera() {
        if (activeVideoTrack) {
            try {
                if (isTorchOn && typeof activeVideoTrack.applyConstraints === 'function') {
                    await activeVideoTrack.applyConstraints({ advanced: [{ torch: false }] });
                }
            } catch (_) {}
            try {
                activeVideoTrack.stop();
            } catch (_) {}
            activeVideoTrack = null;
        }

        supportsTorch = false;
        isTorchOn = false;
        updateTorchUi();

        if (html5QrCode) {
            try {
                if (html5QrCode.isScanning) {
                    await html5QrCode.stop();
                }
            } catch (_) {}
            try {
                await html5QrCode.clear();
            } catch (_) {}
            html5QrCode = null;
        }

        stopMediaTracksInReader();
    }

    async function switchCamera(deviceId) {
        if (!isScannerOpen) return;
        activeDeviceId = deviceId || '';
        await stopCamera();
        if (!isScannerOpen) return;
        await startCamera(activeDeviceId);
    }

    async function startCamera(requestedDeviceId = '') {
        if (startingCamera) {
            await stopCamera();
        }
        const sessionToken = ++scannerSessionToken;
        startingCamera = true;
        clearCameraError();
        supportsTorch = false;
        isTorchOn = false;
        activeVideoTrack = null;
        updateTorchUi();

        try {
            if (!isSessionActive(sessionToken)) {
                await stopCamera();
                return;
            }

            if (!window.Html5Qrcode) {
                showCameraError('Scanner library failed to load. Check network access to unpkg.com or bundle html5-qrcode locally.');
                return;
            }

            if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                showCameraError('Camera API (getUserMedia) is unavailable in this browser.');
                return;
            }

            const isLocalhost = location.hostname === 'localhost' || location.hostname === '127.0.0.1';
            if (location.protocol !== 'https:' && !isLocalhost) {
                showCameraError('Camera access requires HTTPS (or localhost). Current origin: ' + location.origin);
                return;
            }

            const permState = await checkCameraPermissionState();
            if (!isSessionActive(sessionToken)) {
                await stopCamera();
                return;
            }
            if (permState === 'denied') {
                showCameraError('Camera permission is currently blocked in browser/site settings.', true);
                return;
            }

            const readerEl = document.getElementById('reader');
            if (!readerEl) {
                showCameraError('Camera viewport element (#reader) not found in DOM.');
                return;
            }

            const rect = readerEl.getBoundingClientRect();
            if (rect.width <= 0 || rect.height <= 0) {
                showCameraError('Scanner container has zero dimensions. Check parent layout visibility.');
                return;
            }

            if (!html5QrCode) {
                html5QrCode = new Html5Qrcode('reader', { verbose: false });
            }

            const config = {
                fps: 10,
                qrbox: (vw, vh) => {
                    const widthRatio = isFullscreenScan ? 0.9 : 0.85;
                    const heightRatio = isFullscreenScan ? 0.65 : 0.65;
                    const maxWidth = isFullscreenScan ? 840 : 520;
                    const maxHeight = isFullscreenScan ? 360 : 220;
                    const w = Math.min(Math.floor(vw * widthRatio), maxWidth);
                    const h = Math.min(Math.floor(vh * heightRatio), maxHeight);
                    return { width: Math.max(w, 200), height: Math.max(h, 120) };
                },
                useBarCodeDetectorIfSupported: false,
            };

            const targetId = requestedDeviceId || activeDeviceId || document.getElementById('cameraSelect')?.value || '';
            const preferred = await getPreferredCameraConfig(targetId);

            if (!isSessionActive(sessionToken)) {
                await stopCamera();
                return;
            }

            const attempts = targetId
                ? [preferred, { facingMode: 'environment' }, {}]
                : [preferred, { facingMode: 'environment' }, { facingMode: 'user' }, {}];

            let lastErr = null;
            for (const constraint of attempts) {
                if (!isSessionActive(sessionToken)) {
                    await stopCamera();
                    return;
                }
                try {
                    await html5QrCode.start(
                        constraint,
                        config,
                        (decodedText) => {
                            if (!isSessionActive(sessionToken)) return;
                            onScanSuccess(decodedText);
                        },
                        onScanFailure
                    );

                    if (!isSessionActive(sessionToken)) {
                        await stopCamera();
                        return;
                    }

                    clearCameraError();

                    const devices = await refreshCameraList(targetId);
                    const selectEl = document.getElementById('cameraSelect');
                    if (selectEl) {
                        if (targetId) {
                            activeDeviceId = targetId;
                            selectEl.value = targetId;
                        } else if (devices.length > 0 && !selectEl.value) {
                            const rear = devices.find(d => /back|rear|environment|traseira|arrière|rück/i.test(d.label || ''));
                            const chosen = (rear || devices[0]).deviceId;
                            activeDeviceId = chosen;
                            selectEl.value = chosen;
                        }
                    }

                    await nextAnimationFrame();
                    if (!isSessionActive(sessionToken)) {
                        await stopCamera();
                        return;
                    }
                    setTimeout(() => {
                        if (isSessionActive(sessionToken)) detectTorchSupport();
                    }, 150);
                    return;
                } catch (err) {
                    lastErr = err;
                    try {
                        if (html5QrCode && html5QrCode.isScanning) {
                            await html5QrCode.stop();
                        }
                        if (html5QrCode) {
                            await html5QrCode.clear();
                        }
                    } catch (_) {}
                    stopMediaTracksInReader();
                }
            }

            if (!isSessionActive(sessionToken)) {
                await stopCamera();
                return;
            }

            const errName = lastErr?.name || '';
            const msg = lastErr?.message || String(lastErr || 'Unknown camera error');

            if (/NotAllowedError|PermissionDeniedError/i.test(errName + ' ' + msg)) {
                showCameraError('Camera permission denied.', true);
            } else if (/NotFoundError|DevicesNotFoundError/i.test(errName + ' ' + msg)) {
                showCameraError('No camera found on this device.');
            } else if (/NotReadableError|TrackStartError/i.test(errName + ' ' + msg)) {
                showCameraError('Camera is busy (another app or tab is using it). Close other camera apps and retry.');
            } else if (/OverconstrainedError/i.test(errName + ' ' + msg)) {
                showCameraError('Selected camera constraint is not supported by this device.');
            } else {
                showCameraError('Camera error: ' + msg);
            }
        } finally {
            startingCamera = false;
            if (!isScannerOpen) {
                await stopCamera();
            }
        }
    }

    function nextAnimationFrame() {
        return new Promise(resolve => requestAnimationFrame(() => resolve()));
    }

    async function closeScanner() {
        isScannerOpen = false;
        scannerSessionToken++;
        isFullscreenScan = false;

        try {
            const fsEl = document.fullscreenElement || document.webkitFullscreenElement;
            if (fsEl) {
                if (document.exitFullscreen) await document.exitFullscreen();
                else if (document.webkitExitFullscreen) await document.webkitExitFullscreen();
            }
        } catch (_) {}

        if (scannerContainer) {
            scannerContainer.className = 'hidden p-3 sm:p-4 bg-slate-950 rounded-2xl shadow-inner border border-slate-800 text-white w-full box-border transition-all';
            scannerContainer.classList.add('hidden');
            scannerContainer.style.display = '';
        }

        updateFullscreenUi();
        clearCameraError();

        const btnText = document.getElementById('toggleBtnText');
        if (btnText) {
            btnText.textContent = 'Open Live Camera Scanner for Incoming Intake';
        }

        await stopCamera();
    }

    async function toggleScanner() {
        if (isScannerOpen) {
            await closeScanner();
            return;
        }

        const btnText = document.getElementById('toggleBtnText');
        isScannerOpen = true;
        clearCameraError();

        if (scannerContainer) {
            scannerContainer.classList.remove('hidden');
        }
        updateFullscreenUi();
        if (btnText) {
            btnText.textContent = 'Close Camera Scanner';
        }

        await nextAnimationFrame();
        await nextAnimationFrame();
        if (!isScannerOpen) return;
        await startCamera(activeDeviceId);
    }

    function onScanSuccess(decodedText) {
        if (!isScannerOpen) return;
        const cleanedCode = decodedText.trim();
        if (!cleanedCode) return;
        const now = Date.now();
        if (cleanedCode === lastScanCode && now - lastScanTime < 2000) return;
        lastScanCode = cleanedCode;
        lastScanTime = now;
        addPackageCode(cleanedCode);
        if (navigator.vibrate) navigator.vibrate(100);
    }

    function onScanFailure(_error) { /* frequent during normal scanning */ }

    function addScannedCodeManually() {
        const input = document.getElementById('manual_code_input');
        const code = input.value.trim();
        if (code) {
            addPackageCode(code);
            input.value = '';
        }
    }

    function addPackageCode(code) {
        if (!code) {
            playAudioSignal('error');
            triggerScanFlash('error');
            setScanFeedback('Please enter or scan a valid tracking code.', 'error');
            return;
        }
        if (scannedPackages.includes(code)) {
            playAudioSignal('error');
            triggerScanFlash('error');
            setScanFeedback(`Duplicate ignored: ${code} is already in the queue.`, 'error');
            return;
        }
        scannedPackages.push(code);
        renderQueue();
        playAudioSignal('success');
        triggerScanFlash('success');
        setScanFeedback(`Added to incoming queue: ${code}`, 'success');
    }

    function removePackageCode(index) {
        scannedPackages.splice(index, 1);
        renderQueue();
    }

    function renderQueue() {
        const container = document.getElementById('batchQueueContainer');
        const hiddenContainer = document.getElementById('hiddenInputsContainer');
        const countBadge = document.getElementById('queueCountBadge');
        const submitBtn = document.getElementById('submitBatchBtn');

        container.innerHTML = '';
        hiddenContainer.innerHTML = '';
        countBadge.textContent = `${scannedPackages.length} items`;

        if (scannedPackages.length === 0) {
            container.innerHTML = `<div class="p-6 text-center text-xs sm:text-sm text-slate-400" id="emptyQueueMsg">No packages scanned yet. Use camera or manual entry above.</div>`;
            submitBtn.disabled = true;
            submitBtn.classList.add('opacity-50', 'cursor-not-allowed');
            return;
        }

        submitBtn.disabled = false;
        submitBtn.classList.remove('opacity-50', 'cursor-not-allowed');

        scannedPackages.forEach((pkg, index) => {
            const row = document.createElement('div');
            row.className = "px-4 py-2.5 flex items-center justify-between text-xs sm:text-sm bg-white dark:bg-slate-900";
            const codeSpan = document.createElement('span');
            codeSpan.className = 'font-mono font-medium text-slate-800 dark:text-slate-200 truncate pr-2';
            codeSpan.textContent = `${index + 1}. ${pkg}`;
            const removeBtn = document.createElement('button');
            removeBtn.type = 'button';
            removeBtn.className = 'text-rose-500 hover:text-rose-700 text-xs font-semibold px-2 py-1 bg-rose-50 dark:bg-rose-950/50 rounded-lg transition shrink-0 cursor-pointer';
            removeBtn.textContent = 'Remove';
            removeBtn.addEventListener('click', () => removePackageCode(index));
            row.append(codeSpan, removeBtn);
            container.appendChild(row);

            const hiddenInput = document.createElement('input');
            hiddenInput.type = 'hidden';
            hiddenInput.name = 'tracking_numbers[]';
            hiddenInput.value = pkg;
            hiddenContainer.appendChild(hiddenInput);
        });
    }

    scannerCloseBtn?.addEventListener('click', (e) => {
        e.preventDefault();
        e.stopPropagation();
        closeScanner();
    });

    window.addEventListener('beforeunload', () => {
        isScannerOpen = false;
        scannerSessionToken++;
        stopCamera();
    });

    window.closeScanner = closeScanner;
    window.toggleScanner = toggleScanner;
    window.switchCamera = switchCamera;
    window.toggleTorch = toggleTorch;
    window.toggleFullscreenScan = toggleFullscreenScan;
    window.addScannedCodeManually = addScannedCodeManually;
</script>
@endsection