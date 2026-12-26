@extends('layouts.app')

@section('title', 'PickUp Hub | Returns')

@section('content')
<div class="min-h-[85vh] flex items-center justify-center py-6 sm:py-12 px-3 sm:px-6 lg:px-8 bg-gradient-to-br from-slate-900 via-zinc-900 to-indigo-950 overflow-x-hidden">
    <div class="w-full max-w-2xl mx-auto">

        <!-- Main Card -->
        <div class="bg-white/95 dark:bg-slate-900/90 backdrop-blur-xl shadow-2xl rounded-2xl sm:rounded-3xl p-4 sm:p-8 border border-white/20 transition-all duration-300 w-full box-border">

            <!-- Header -->
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-5 mb-5 border-b border-slate-100 dark:border-slate-800">
                <div>
                    <h1 class="text-xl sm:text-2xl font-extrabold text-slate-900 dark:text-white flex items-center gap-2.5">
                        <i class="fa-solid fa-boxes-packing text-indigo-500 dark:text-indigo-400 text-xl sm:text-2xl shrink-0" aria-hidden="true"></i>
                        <span>Batch Linehaul Return Dispatch</span>
                    </h1>
                    <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 mt-1">Scan and save return packages. Choose a manager contact from the returns list when you are ready to send the package report.</p>
                </div>
                <a href="{{ route('operations.returns.index') }}" class="inline-flex items-center justify-center gap-1.5 px-4 py-2 text-xs font-semibold text-indigo-600 dark:text-indigo-400 bg-indigo-50 dark:bg-indigo-950/50 hover:bg-indigo-100 dark:hover:bg-indigo-900 rounded-full transition-all duration-200 shadow-sm self-start sm:self-auto">
                    &larr; Returns List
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

            <!-- Station Switch Queue Notice -->
            <div id="stationQueueNotice" class="hidden mb-4 px-3.5 py-2.5 rounded-xl border border-indigo-200 dark:border-indigo-800 bg-indigo-50 dark:bg-indigo-950/50 text-indigo-800 dark:text-indigo-200 text-xs font-medium" role="status"></div>

            <!-- Scan Feedback Banner -->
            <div id="scanFeedbackBanner" class="hidden mb-4 px-3.5 py-2.5 rounded-xl border text-xs font-semibold flex items-center gap-2.5" role="status">
                <span id="scanFeedbackDot" class="w-2 h-2 rounded-full shrink-0"></span>
                <span id="scanFeedbackText"></span>
            </div>

            <!-- Main Form -->
            <form action="{{ route('operations.returns.store') }}" method="POST" class="space-y-5 w-full" id="batchReturnForm">
                @csrf

                <!-- Metadata Grid -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <!-- Station Selection -->
                    <div>
                        <label for="station" class="block text-xs font-bold uppercase tracking-wider text-slate-700 dark:text-slate-300 mb-1.5">
                            Station <span class="text-slate-400 font-normal lowercase">(optional)</span>
                        </label>
                        <select class="w-full px-3 sm:px-4 py-2.5 sm:py-3 bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-700 rounded-xl text-slate-900 dark:text-white text-xs sm:text-sm focus:ring-2 focus:ring-indigo-500 focus:outline-none transition-all" name="station" id="station" @disabled(count($stations) === 1)>
                            @if(count($stations) > 1)<option value="" class="bg-white dark:bg-slate-900 text-slate-400">-- Select Hub Station --</option>@endif
                            @foreach($stations ?? [] as $st)
                                <option value="{{ $st->name }}" class="bg-white dark:bg-slate-900 text-slate-900 dark:text-white py-2">
                                    {{ $st->name }}
                                </option>
                            @endforeach
                        </select>
                        <p class="mt-1.5 text-[11px] text-slate-500 dark:text-slate-400">
                            Logged in for station: <span class="font-semibold text-indigo-600 dark:text-indigo-400">{{ auth()->user()->name ?? auth()->user()->email }}</span>
                        </p>
                    </div>

                    <!-- Linehaul / Courier Selection -->
                    <div>
                        <label for="linehaul_id" class="block text-xs font-bold uppercase tracking-wider text-slate-700 dark:text-slate-300 mb-1.5">
                            Linehaul Courier <span class="text-rose-500">*</span>
                        </label>
                        <select class="w-full px-3 sm:px-4 py-2.5 sm:py-3 bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-700 rounded-xl text-slate-900 dark:text-white text-xs sm:text-sm focus:ring-2 focus:ring-indigo-500"
                                id="linehaul_id" name="linehaul_id" required>
                            <option value="">-- Select Courier --</option>
                            <option value="G4S" data-email="dispatch.g4s@jumia.com">G4S</option>
                            <option value="Lakeland" data-email="dispatch.lakeland@jumia.com">Lakeland</option>
                            <option value="Elegant" data-email="dispatch.elegant@jumia.com">Elegant</option>
                            <option value="Kimcindy" data-email="dispatch.kimcindy@jumia.com">Kimcindy</option>
                            <option value="BeeJohns" data-email="dispatch.beejohns@jumia.com">BeeJohns</option>
                        </select>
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
                        <span id="toggleBtnText">Open Live Camera Scanner for Batching</span>
                    </button>
                </div>

                <button type="button" id="focusHandheldScanner" class="w-full rounded-xl border border-indigo-200 bg-indigo-50 px-4 py-2.5 text-xs font-semibold text-indigo-700 transition hover:bg-indigo-100 dark:border-indigo-900 dark:bg-indigo-950/40 dark:text-indigo-300 dark:hover:bg-indigo-900/60 cursor-pointer">
                    Focus for Handheld Barcode Scanner
                </button>

                <!-- Collapsible Camera Viewport -->
                <div id="scannerContainer" class="hidden p-3 sm:p-4 bg-slate-950 rounded-2xl shadow-inner border border-slate-800 text-white w-full box-border transition-all">
                    <div id="scannerInnerWrap" class="max-w-2xl mx-auto w-full flex flex-col gap-3">
                        <div class="flex flex-wrap justify-between items-center gap-2">
                            <span class="text-[11px] sm:text-xs font-bold uppercase tracking-wider text-rose-400 flex items-center gap-1.5">
                                <span class="w-2 h-2 rounded-full bg-rose-500 animate-pulse"></span> Continuous Scanning
                            </span>
                            <div class="flex items-center gap-1.5 sm:gap-2 flex-wrap justify-end">
                                <select id="cameraSourceSelect" onchange="switchCameraSource(this.value)" aria-label="Camera source" class="hidden bg-slate-800 hover:bg-slate-700 text-slate-200 border border-slate-700 text-xs font-semibold rounded-lg px-2.5 py-1 max-w-44 truncate focus:outline-none focus:ring-2 focus:ring-indigo-400 cursor-pointer"></select>
                                <button type="button" id="toggleTorchBtn" onclick="toggleTorch()" class="hidden inline-flex items-center gap-1 px-2.5 py-1 text-xs font-semibold text-slate-200 bg-slate-800 hover:bg-slate-700 border border-slate-700 rounded-lg transition cursor-pointer">
                                    <svg class="w-3.5 h-3.5 text-amber-300" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                                    <span id="torchBtnText">Torch Off</span>
                                </button>
                                <button type="button" id="toggleFullscreenBtn" onclick="toggleFullscreenScan()" class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-semibold text-indigo-300 bg-slate-800 hover:bg-slate-700 border border-slate-700 rounded-lg transition cursor-pointer">
                                    <svg id="fullscreenExpandIcon" class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 8V4m0 0h4M4 4l5 5m11-1V4m0 0h-4m4 0l-5 5M4 16v4m0 0h4m-4 0l5-5m11 5l-5-5m5 5v-4m0 4h-4"/></svg>
                                    <svg id="fullscreenExitIcon" class="w-3.5 h-3.5 hidden" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 4v5H4m16 0h-5V4M4 15h5v5m11-5h-5v5"/></svg>
                                    <span id="fullscreenBtnText">Full Screen</span>
                                </button>
                                <button type="button" id="scannerCloseBtn" onclick="closeScanner()" class="px-2.5 py-1 text-xs text-slate-300 bg-slate-800 hover:bg-slate-700 border border-slate-700 rounded-lg cursor-pointer">Close</button>
                            </div>
                        </div>

                        <div id="fullscreenScanToast" class="hidden px-3.5 py-2 rounded-xl border text-xs font-semibold flex items-center gap-2.5">
                            <span id="fullscreenToastDot" class="w-2 h-2 rounded-full shrink-0"></span>
                            <span id="fullscreenToastText"></span>
                        </div>

                        <div id="viewfinderFrame" style="width: 100%; height: clamp(300px, 58dvh, 560px); position: relative;" class="relative rounded-xl overflow-hidden bg-black border border-slate-800 ring-1 ring-white/10 transition-all duration-150">
                            <div id="reader" class="w-full h-full"></div>
                            <div id="viewfinderOverlayBorder" class="pointer-events-none absolute inset-3 sm:inset-4 rounded-lg border border-indigo-400/25 transition-all duration-150"></div>
                        </div>

                        <div id="cameraErrorMsg" class="text-rose-400 text-xs hidden"></div>
                        <div class="text-center text-slate-400 text-[11px] sm:text-xs">Aim anywhere inside the larger scan area. QR codes and common parcel barcodes are supported.</div>
                    </div>
                </div>

                <!-- Manual Code Input Row -->
                <div class="flex flex-col sm:flex-row gap-2 w-full">
                    <input type="text" id="manual_code_input" autocomplete="off" autocapitalize="off" spellcheck="false" class="w-full sm:flex-1 px-4 py-3 bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-700 rounded-xl text-slate-900 dark:text-white placeholder-slate-400 text-xs sm:text-sm" placeholder="Scan with handheld scanner or type barcode..." aria-describedby="handheld-scan-help">
                    <button type="button" onclick="addScannedCodeManually()" class="w-full sm:w-auto px-5 py-3 bg-indigo-600 hover:bg-indigo-500 text-white font-semibold rounded-xl text-xs sm:text-sm transition shrink-0 cursor-pointer">Add to Queue</button>
                </div>
                <p id="handheld-scan-help" class="-mt-3 text-[11px] text-slate-500 dark:text-slate-400">Handheld scanners that send Enter or Tab after a code add it automatically. Use the focus button to direct scans here.</p>

                <!-- Scanned Batch Queue Table/List -->
                <div class="border border-slate-200 dark:border-slate-800 rounded-2xl overflow-hidden w-full">
                    <div class="bg-slate-50 dark:bg-slate-800/60 px-4 py-3 flex justify-between items-center border-b border-slate-200 dark:border-slate-800">
                        <span class="text-xs font-bold uppercase tracking-wider text-slate-700 dark:text-slate-300">Scanned Packages Queue</span>
                        <span id="queueCountBadge" class="px-2.5 py-0.5 text-xs font-bold bg-indigo-100 dark:bg-indigo-950 text-indigo-600 dark:text-indigo-400 rounded-full">0 items</span>
                    </div>
                    <div id="batchQueueContainer" class="max-h-48 overflow-y-auto divide-y divide-slate-100 dark:divide-slate-800">
                        <div id="emptyQueueMsg" class="p-6 text-center text-xs sm:text-sm text-slate-400">No packages scanned yet. Use camera or manual entry above.</div>
                    </div>
                </div>

                <!-- Hidden inputs container -->
                <div id="hiddenInputsContainer"></div>

                <!-- Final Submit Button -->
                <button type="submit" id="submitBatchBtn" class="w-full py-3.5 sm:py-4 px-4 bg-emerald-600 hover:bg-emerald-500 text-white font-bold rounded-xl shadow-lg shadow-emerald-600/20 transition flex items-center justify-center gap-2 text-xs sm:text-sm opacity-50 cursor-not-allowed" disabled>
                    <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="currentColor" class="bi bi-send-check shrink-0" viewBox="0 0 16 16">
                        <path fill-rule="evenodd" d="M15.964.686a.5.5 0 0 0-.65-.65L.767 5.855H.766l-.452.18a.5.5 0 0 0-.082.887l.41.26.001.002 4.995 3.178 3.178 4.995.002.002.26.41a.5.5 0 0 0 .887-.082l5.17-14.546zm-1.214 1.15L6.5 10.15l-.653-.413L1.5 6.908l13.25-5.072z"/>
                    </svg>
                    <span>Save Scanned Packages</span>
                </button>
            </form>

        </div>
    </div>
</div>

<!-- Include HTML5-QRCode Scanner CDN (PINNED + NONCE) -->
<script src="https://unpkg.com/html5-qrcode@2.3.8" type="text/javascript" nonce="{{ $cspNonce ?? '' }}"></script>
<script nonce="{{ $cspNonce ?? '' }}">
    let scannedPackages = [];
    let html5QrCode = null;
    let isScannerOpen = false;
    let isStartingCamera = false;
    let scannerSessionToken = 0;
    let isFullscreenScan = false;
    let handheldScannerMode = false;
    let barcodeBuffer = '';
    let barcodeTimeout = null;
    let lastScanCode = '';
    let lastScanTime = 0;
    let activeVideoTrack = null;
    let supportsTorch = false;
    let isTorchOn = false;
    let selectedCameraId = '';
    let flashTimeout = null;
    let audioCtx = null;

    const packageStatuses = new Map();
    const packageMessages = new Map();
    const stationQueues = new Map();

    const stationSelect = document.getElementById('station');
    const stationQueueNotice = document.getElementById('stationQueueNotice');
    const scanFeedbackBanner = document.getElementById('scanFeedbackBanner');
    const scanFeedbackDot = document.getElementById('scanFeedbackDot');
    const scanFeedbackText = document.getElementById('scanFeedbackText');
    const fullscreenScanToast = document.getElementById('fullscreenScanToast');
    const fullscreenToastDot = document.getElementById('fullscreenToastDot');
    const fullscreenToastText = document.getElementById('fullscreenToastText');
    const handheldInput = document.getElementById('manual_code_input');
    const handheldFocusButton = document.getElementById('focusHandheldScanner');
    const returnForm = document.getElementById('batchReturnForm');
    const submitBatchButton = document.getElementById('submitBatchBtn');
    const scannerContainer = document.getElementById('scannerContainer');
    const scannerInnerWrap = document.getElementById('scannerInnerWrap');
    const viewfinderFrame = document.getElementById('viewfinderFrame');
    const viewfinderOverlayBorder = document.getElementById('viewfinderOverlayBorder');
    const cameraSourceSelect = document.getElementById('cameraSourceSelect');
    const toggleTorchBtn = document.getElementById('toggleTorchBtn');
    const torchBtnText = document.getElementById('torchBtnText');
    const fullscreenBtnText = document.getElementById('fullscreenBtnText');
    const fullscreenExpandIcon = document.getElementById('fullscreenExpandIcon');
    const fullscreenExitIcon = document.getElementById('fullscreenExitIcon');
    const scannerCloseBtn = document.getElementById('scannerCloseBtn');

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

    function getStationKey(rawValue) {
        const val = String(rawValue ?? '').trim().toLowerCase();
        return val || '__unassigned__';
    }
    function getStationLabel(rawValue) {
        const val = String(rawValue ?? '').trim();
        return val || 'Unassigned Station';
    }

    let currentStationKey = getStationKey(stationSelect?.value);

    function showStationNotice(message) {
        if (!stationQueueNotice) return;
        stationQueueNotice.textContent = message;
        stationQueueNotice.classList.remove('hidden');
    }

    function saveCurrentStationQueue() {
        stationQueues.set(currentStationKey, {
            packages: [...scannedPackages],
            statuses: new Map(packageStatuses),
            messages: new Map(packageMessages),
        });
    }

    function applyStationQueue(nextRawValue, { announce = false } = {}) {
        const nextKey = getStationKey(nextRawValue);
        const nextLabel = getStationLabel(nextRawValue);
        if (nextKey === currentStationKey && announce) return;
        saveCurrentStationQueue();
        currentStationKey = nextKey;
        const savedSnapshot = stationQueues.get(nextKey);
        if (savedSnapshot && Array.isArray(savedSnapshot.packages) && savedSnapshot.packages.length > 0) {
            scannedPackages = [...savedSnapshot.packages];
            packageStatuses.clear();
            packageMessages.clear();
            savedSnapshot.statuses.forEach((v, k) => packageStatuses.set(k, v));
            savedSnapshot.messages.forEach((v, k) => packageMessages.set(k, v));
            if (announce) showStationNotice(`Switched back to ${nextLabel}: restored ${scannedPackages.length} previously scanned package(s).`);
        } else {
            scannedPackages = [];
            packageStatuses.clear();
            packageMessages.clear();
            if (announce) showStationNotice(`Switched to ${nextLabel}: queue reset to 0.`);
        }
        renderQueue();
    }

    function normalizePackageCode(code) {
        return String(code || '')
            .replace(/\uFFFD/g, '')
            .replace(/[^\x20-\x7E]/g, '')
            .trim()
            .toUpperCase();
    }

    function isPackageSaved(code) {
        return packageStatuses.get(normalizePackageCode(code)) === 'saved';
    }

    function updateSubmitState() {
        const pendingCodes = scannedPackages.filter((code) => !isPackageSaved(code));
        const isUploading = pendingCodes.some((code) => packageStatuses.get(normalizePackageCode(code)) === 'uploading');
        submitBatchButton.disabled = pendingCodes.length === 0 || isUploading;
        submitBatchButton.classList.toggle('opacity-50', submitBatchButton.disabled);
        submitBatchButton.classList.toggle('cursor-not-allowed', submitBatchButton.disabled);
        submitBatchButton.querySelector('span').textContent = isUploading
            ? 'Saving scanned packages...'
            : pendingCodes.length === 0 && scannedPackages.length > 0
                ? 'All Scanned Packages Saved'
                : 'Retry Saving Unsent Packages';
    }

    async function uploadScannedPackage(code) {
        const normalizedCode = normalizePackageCode(code);
        if (!normalizedCode || ['saved', 'uploading'].includes(packageStatuses.get(normalizedCode))) return;

        const targetStationKey = currentStationKey;
        const targetStationValue = stationSelect?.value || '';
        const targetLinehaulValue = document.getElementById('linehaul_id').value;

        packageStatuses.set(normalizedCode, 'uploading');
        saveCurrentStationQueue();
        if (currentStationKey === targetStationKey) renderQueue();

        try {
            const response = await fetch(returnForm.action, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': returnForm.querySelector('input[name="_token"]').value,
                },
                body: JSON.stringify({
                    station: targetStationValue,
                    linehaul_id: targetLinehaulValue,
                    tracking_numbers: [normalizedCode],
                }),
            });
            const result = await response.json();
            if (!response.ok || result.success !== true) {
                const validationError = result.errors ? Object.values(result.errors).flat()[0] : null;
                throw new Error(validationError || result.message || 'Could not save this return package.');
            }
            const statusText = result.saved_count === 0 && result.duplicate_count > 0
                ? 'Package already existed in this station.'
                : 'Saved to database.';
            const stationSnap = stationQueues.get(targetStationKey);
            if (stationSnap) {
                stationSnap.statuses.set(normalizedCode, 'saved');
                stationSnap.messages.set(normalizedCode, statusText);
            }
            if (currentStationKey === targetStationKey) {
                packageStatuses.set(normalizedCode, 'saved');
                packageMessages.set(normalizedCode, statusText);
                setScanFeedback(`${normalizedCode}: ${statusText}`, 'success');
            }
        } catch (error) {
            const errText = error.message || 'Upload failed. Use Retry Saving Unsent Packages.';
            const stationSnap = stationQueues.get(targetStationKey);
            if (stationSnap) {
                stationSnap.statuses.set(normalizedCode, 'failed');
                stationSnap.messages.set(normalizedCode, errText);
            }
            if (currentStationKey === targetStationKey) {
                packageStatuses.set(normalizedCode, 'failed');
                packageMessages.set(normalizedCode, errText);
                playAudioSignal('error');
                triggerScanFlash('error');
                setScanFeedback(`${normalizedCode}: ${errText}`, 'error');
            }
        }
        if (currentStationKey === targetStationKey) renderQueue();
    }

    function handleGlobalBarcodeScan(event) {
        if (isScannerOpen || ['INPUT', 'TEXTAREA'].includes(document.activeElement?.tagName)) return;
        if (event.key === 'Enter' || event.key === 'Tab') {
            const code = barcodeBuffer.trim();
            if (code) {
                event.preventDefault();
                addPackageCode(code);
            }
            barcodeBuffer = '';
            clearTimeout(barcodeTimeout);
            return;
        }
        if (event.key.length === 1 && !event.ctrlKey && !event.altKey && !event.metaKey) {
            barcodeBuffer += event.key;
            clearTimeout(barcodeTimeout);
            barcodeTimeout = setTimeout(() => { barcodeBuffer = ''; }, 120);
        }
    }

    window.addEventListener('keydown', handleGlobalBarcodeScan);

    stationSelect?.addEventListener('change', () => {
        applyStationQueue(stationSelect.value, { announce: true });
    });

    handheldFocusButton.addEventListener('click', () => {
        handheldScannerMode = true;
        handheldInput.setAttribute('inputmode', 'none');
        handheldInput.focus();
        handheldFocusButton.textContent = 'Handheld Scanner Ready · Click to Focus Again';
    });

    handheldInput.addEventListener('pointerdown', () => {
        handheldScannerMode = false;
        handheldInput.setAttribute('inputmode', 'text');
        handheldFocusButton.textContent = 'Focus for Handheld Barcode Scanner';
    });

    handheldInput.addEventListener('keydown', (event) => {
        if ((event.key === 'Enter' || event.key === 'Tab') && handheldInput.value.trim()) {
            event.preventDefault();
            addScannedCodeManually();
            if (handheldScannerMode) handheldInput.focus();
        }
    });

    returnForm.addEventListener('submit', (event) => {
        const pendingCodes = scannedPackages.filter((code) => !isPackageSaved(code));
        if (pendingCodes.length === 0 || pendingCodes.some((code) => packageStatuses.get(normalizePackageCode(code)) === 'uploading')) {
            event.preventDefault();
            return;
        }
        document.getElementById('hiddenInputsContainer').replaceChildren(...pendingCodes.map((code) => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'tracking_numbers[]';
            input.value = code;
            return input;
        }));
    });

    // ---------- CAMERA & FULLSCREEN HELPERS ----------
    function showCameraError(msg) {
        const errorMsgDiv = document.getElementById('cameraErrorMsg');
        if (!errorMsgDiv) return;
        errorMsgDiv.textContent = msg;
        errorMsgDiv.classList.remove('hidden');
    }
    function clearCameraError() {
        const errorMsgDiv = document.getElementById('cameraErrorMsg');
        if (!errorMsgDiv) return;
        errorMsgDiv.textContent = '';
        errorMsgDiv.classList.add('hidden');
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
            viewfinderFrame.style.height = 'clamp(300px, 58dvh, 560px)';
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

    async function listVideoDevices() {
        try {
            if (!navigator.mediaDevices || !navigator.mediaDevices.enumerateDevices) return [];
            const devices = await navigator.mediaDevices.enumerateDevices();
            return devices
                .filter(d => d.kind === 'videoinput')
                .map((d, idx) => ({
                    deviceId: d.deviceId,
                    label: d.label || `Camera ${idx + 1}`,
                }));
        } catch (_) {
            return [];
        }
    }

    async function refreshCameraDevices() {
        if (!cameraSourceSelect) return;
        const devices = await listVideoDevices();
        if (devices.length <= 1) {
            cameraSourceSelect.classList.add('hidden');
            cameraSourceSelect.innerHTML = '';
            return;
        }

        const currentExists = devices.some(d => d.deviceId === selectedCameraId);
        if (!currentExists) {
            const rear = devices.find(d => /back|rear|environment|traseira|arrière|rück/i.test(d.label || ''));
            selectedCameraId = (rear || devices[0]).deviceId;
        }

        cameraSourceSelect.innerHTML = '';
        devices.forEach((cam) => {
            const opt = document.createElement('option');
            opt.value = cam.deviceId;
            opt.textContent = cam.label;
            opt.selected = cam.deviceId === selectedCameraId;
            opt.className = 'bg-slate-900 text-white';
            cameraSourceSelect.appendChild(opt);
        });
        cameraSourceSelect.classList.remove('hidden');
    }

    async function switchCameraSource(deviceId) {
        selectedCameraId = deviceId;
        if (isScannerOpen) {
            await restartCameraForViewport();
        }
    }

    async function getPreferredCameraConfig() {
        if (selectedCameraId) {
            return { deviceId: { exact: selectedCameraId } };
        }
        const videoDevices = await listVideoDevices();
        const rear = videoDevices.find(d =>
            /back|rear|environment|traseira|arrière|rück/i.test(d.label || '')
        );
        if (rear && rear.deviceId) {
            selectedCameraId = rear.deviceId;
            return { deviceId: { exact: rear.deviceId } };
        }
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

    async function restartCameraForViewport() {
        if (!isScannerOpen) return;
        await stopCamera();
        await new Promise((r) => requestAnimationFrame(() => setTimeout(r, 120)));
        if (!isScannerOpen) return;
        await startCamera();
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

    async function startCamera() {
        if (!window.Html5Qrcode) {
            showCameraError('Scanner library failed to load. Check your internet connection or Content-Security-Policy (unpkg.com must be allowed).');
            return;
        }
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            showCameraError('Camera API is not supported in this browser. Use HTTPS and a modern browser.');
            return;
        }
        if (location.protocol !== 'https:' && location.hostname !== 'localhost' && location.hostname !== '127.0.0.1') {
            showCameraError('Camera access requires HTTPS (or localhost). Current protocol: ' + location.protocol);
            return;
        }
        if (isStartingCamera) {
            await stopCamera();
        }
        const sessionToken = ++scannerSessionToken;
        isStartingCamera = true;
        supportsTorch = false;
        isTorchOn = false;
        activeVideoTrack = null;
        updateTorchUi();

        try {
            if (!isSessionActive(sessionToken)) {
                await stopCamera();
                return;
            }

            if (!html5QrCode) html5QrCode = new Html5Qrcode("reader");
        } catch (e) {
            isStartingCamera = false;
            showCameraError('Could not initialize scanner: ' + (e.message || e));
            return;
        }

        const config = {
            fps: 15,
            qrbox: (vw, vh) => {
                const widthRatio = isFullscreenScan ? 0.9 : 0.94;
                const heightRatio = isFullscreenScan ? 0.65 : 0.72;
                const maxWidth = isFullscreenScan ? 920 : 720;
                const maxHeight = isFullscreenScan ? 440 : 260;
                const w = Math.min(Math.floor(vw * widthRatio), maxWidth);
                const h = Math.min(Math.floor(vh * heightRatio), maxHeight);
                return { width: Math.max(w, 220), height: Math.max(h, 140) };
            },
            useBarCodeDetectorIfSupported: true,
            videoConstraints: {
                facingMode: 'environment',
                width: { ideal: 1280 },
                height: { ideal: 720 },
            },
        };

        const preferredConfig = await getPreferredCameraConfig();
        if (!isSessionActive(sessionToken)) {
            await stopCamera();
            return;
        }

        const attempts = [
            preferredConfig,
            { facingMode: 'environment' },
            { facingMode: 'user' },
            true,
        ];
        let lastErr = null;
        try {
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
                    await refreshCameraDevices();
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
            const msg = lastErr?.message || String(lastErr || 'Unknown camera error');
            if (/NotAllowedError|Permission/i.test(msg)) {
                showCameraError('Camera permission denied. Allow camera access in your browser/OS settings and reload.');
            } else if (/NotFoundError|DevicesNotFound/i.test(msg)) {
                showCameraError('No camera found on this device.');
            } else {
                showCameraError('Camera error: ' + msg);
            }
        } finally {
            isStartingCamera = false;
            if (!isScannerOpen) {
                await stopCamera();
            }
        }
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
            } catch (err) {
                console.warn('Failed to stop scanner:', err);
            }
            try {
                await html5QrCode.clear();
            } catch (err) {
                console.warn('Failed to clear scanner:', err);
            }
            html5QrCode = null;
        }

        stopMediaTracksInReader();
    }

    async function closeScanner() {
        isScannerOpen = false;
        scannerSessionToken++;
        isFullscreenScan = false;
        clearCameraError();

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

        const btnText = document.getElementById('toggleBtnText');
        if (btnText) {
            btnText.textContent = 'Open Live Camera Scanner for Batching';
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
        requestAnimationFrame(() => {
            setTimeout(() => {
                if (isScannerOpen) startCamera();
            }, 150);
        });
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
    function onScanFailure(_error) {}

    function addScannedCodeManually() {
        const code = handheldInput.value.trim();
        if (code) {
            addPackageCode(code);
            handheldInput.value = '';
        }
    }

    function addPackageCode(code) {
        const normalizedCode = normalizePackageCode(code);
        if (!normalizedCode) {
            playAudioSignal('error');
            triggerScanFlash('error');
            setScanFeedback('Invalid barcode value.', 'error');
            return;
        }
        if (scannedPackages.includes(normalizedCode)) {
            playAudioSignal('error');
            triggerScanFlash('error');
            setScanFeedback(`Duplicate ignored: ${normalizedCode} is already in the queue.`, 'error');
            return;
        }
        scannedPackages.push(normalizedCode);
        packageStatuses.set(normalizedCode, 'queued');
        saveCurrentStationQueue();
        renderQueue();
        playAudioSignal('success');
        triggerScanFlash('success');
        setScanFeedback(`Queued & uploading: ${normalizedCode}`, 'success');
        uploadScannedPackage(normalizedCode);
    }

    function removePackageCode(index) {
        const [removedCode] = scannedPackages.splice(index, 1);
        packageStatuses.delete(normalizePackageCode(removedCode));
        packageMessages.delete(normalizePackageCode(removedCode));
        saveCurrentStationQueue();
        renderQueue();
    }

    function renderQueue() {
        const container = document.getElementById('batchQueueContainer');
        const hiddenContainer = document.getElementById('hiddenInputsContainer');
        const countBadge = document.getElementById('queueCountBadge');

        container.innerHTML = '';
        hiddenContainer.innerHTML = '';
        countBadge.textContent = `${scannedPackages.length} items`;

        if (scannedPackages.length === 0) {
            container.innerHTML = `<div class="p-6 text-center text-xs sm:text-sm text-slate-400" id="emptyQueueMsg">No packages scanned yet. Use camera or manual entry above.</div>`;
            submitBatchButton.disabled = true;
            submitBatchButton.classList.add('opacity-50', 'cursor-not-allowed');
            submitBatchButton.querySelector('span').textContent = 'Save Scanned Packages';
            return;
        }

        scannedPackages.forEach((pkg, index) => {
            const row = document.createElement('div');
            row.className = 'px-4 py-2.5 flex items-center justify-between gap-3 text-xs sm:text-sm bg-white dark:bg-slate-900';
            row.dataset.packageCode = pkg;

            const details = document.createElement('div');
            details.className = 'min-w-0 flex flex-col gap-1';
            const codeLabel = document.createElement('span');
            codeLabel.className = 'font-mono font-medium text-slate-800 dark:text-slate-200 truncate';
            codeLabel.textContent = `${index + 1}. ${pkg}`;
            const statusLabel = document.createElement('span');
            const currentStatus = packageStatuses.get(pkg);
            statusLabel.textContent = packageMessages.get(pkg) || (currentStatus === 'saved'
                ? 'Saved to database'
                : currentStatus === 'uploading'
                    ? 'Uploading...'
                    : currentStatus === 'failed'
                        ? 'Upload failed. Retry below.'
                        : 'Waiting to upload');
            if (currentStatus === 'saved') statusLabel.className = 'text-[10px] font-semibold text-emerald-700 dark:text-emerald-400';
            else if (currentStatus === 'failed') statusLabel.className = 'text-[10px] font-semibold text-rose-600 dark:text-rose-400';
            else statusLabel.className = 'text-[10px] font-semibold text-slate-500';
            details.append(codeLabel, statusLabel);

            if (currentStatus === 'saved') {
                const savedLabel = document.createElement('span');
                savedLabel.textContent = 'Stored';
                savedLabel.className = 'text-emerald-700 dark:text-emerald-400 text-[10px] font-bold uppercase shrink-0';
                row.append(details, savedLabel);
            } else {
                const removeButton = document.createElement('button');
                removeButton.type = 'button';
                removeButton.textContent = currentStatus === 'uploading' ? 'Saving...' : 'Remove';
                removeButton.disabled = currentStatus === 'uploading';
                removeButton.className = 'text-rose-500 hover:text-rose-700 text-xs font-semibold px-2 py-1 bg-rose-50 dark:bg-rose-950/50 rounded-lg transition shrink-0 disabled:cursor-wait disabled:opacity-50 cursor-pointer';
                removeButton.addEventListener('click', () => removePackageCode(index));
                row.append(details, removeButton);
            }
            container.appendChild(row);

            if (!isPackageSaved(pkg)) {
                const hiddenInput = document.createElement('input');
                hiddenInput.type = 'hidden';
                hiddenInput.name = 'tracking_numbers[]';
                hiddenInput.value = pkg;
                hiddenContainer.appendChild(hiddenInput);
            }
        });

        updateSubmitState();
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
    window.switchCameraSource = switchCameraSource;
    window.toggleTorch = toggleTorch;
    window.toggleFullscreenScan = toggleFullscreenScan;
    window.addScannedCodeManually = addScannedCodeManually;

    saveCurrentStationQueue();
    handheldFocusButton.click();
</script>
@endsection