<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'PickUp Hub | Warehouse & Station Management')</title>

    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['resources/css/app.css', 'resources/js/app.js'], null, ['nonce' => $cspNonce ?? ''])
    @else
        <script src="https://cdn.tailwindcss.com" nonce="{{ $cspNonce ?? '' }}"></script>
        <script nonce="{{ $cspNonce ?? '' }}">
            if (window.tailwind) {
                window.tailwind.config = {
                    theme: {
                        extend: {
                            fontFamily: { sans: ['Inter', 'sans-serif'] },
                            colors: {
                                hub: {
                                    50: '#f0f7ff',
                                    100: '#e0effe',
                                    500: '#0284c7',
                                    600: '#0369a1',
                                    700: '#075985',
                                    800: '#0c4a6e',
                                    900: '#082f49',
                                }
                            }
                        }
                    }
                };
            }
        </script>
    @endif

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" crossorigin="anonymous" referrerpolicy="no-referrer">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">

    <script nonce="{{ $cspNonce ?? '' }}">
        window.LaravelUser = {
            id: @json(auth()->id()),
            name: @json(auth()->user()?->name),
            role: @json(auth()->user()?->role),
            station_id: @json(auth()->user() instanceof \App\Models\User ? auth()->user()->current_station_id : (auth()->user() instanceof \App\Models\Station ? auth()->user()->id : null))
        };
        window.userAssignedStationId = window.LaravelUser.station_id;
        window.activeStationId = window.LaravelUser.station_id;
    </script>

    <style nonce="{{ $cspNonce ?? '' }}">
        body { font-family: 'Inter', sans-serif; }
        ::-webkit-scrollbar { width: 6px; height: 6px; }
        ::-webkit-scrollbar-track { background: #f1f5f9; }
        ::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 4px; }
        ::-webkit-scrollbar-thumb:hover { background: #94a3b8; }
    </style>

    @stack('styles')
</head>
<body class="bg-slate-50 font-sans text-slate-800 antialiased min-h-screen flex flex-col">
    @php($layoutAccount = auth()->user())

    <div id="app" class="flex-1 flex flex-col">
        @unless(request()->routeIs('invite.required'))
        <header class="bg-slate-900 text-white sticky top-0 z-30 shadow-md">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between">
                <div class="flex items-center space-x-3">
                    <div class="w-9 h-9 rounded-lg bg-sky-600 flex items-center justify-center text-white font-bold text-lg shadow-sm">
                        <i class="fa-solid fa-boxes-packing"></i>
                    </div>
                    <div>
                        <div class="flex items-center gap-2">
                            @if($layoutAccount instanceof \App\Models\Station)
                                <span class="hidden sm:inline-block bg-slate-800 text-slate-300 text-[11px] px-2 py-0.5 rounded border border-slate-700 font-medium">{{ $layoutAccount->name }}</span>
                            @elseif(session('station_name'))
                                <span class="hidden sm:inline-block bg-slate-800 text-slate-300 text-[11px] px-2 py-0.5 rounded border border-slate-700 font-medium">{{ session('station_name') }}</span>
                            @endif
                        </div>
                        <p class="text-[11px] text-slate-400">Dispatch &amp; Master Manifest Engine</p>
                    </div>
                </div>

                <div class="flex items-center space-x-6">
                    <nav class="hidden md:flex items-center space-x-4 text-xs font-medium text-slate-300">
                        @if($layoutAccount && in_array($layoutAccount->role, ['admin', 'superadmin'], true) && !request()->routeIs('dashboard.index'))
                            <a href="{{ route('admin.stations.index') }}" class="hover:text-white transition">View Stations</a>
                        @endif

                        @if($layoutAccount && in_array($layoutAccount->role, ['admin', 'superadmin'], true) && request()->is('admin', 'admin/*') && !request()->routeIs('admin.delivery-notes.*', 'admin.incoming.*', 'admin.returns*'))
                            <a href="{{ route('admin.activity-logs') }}" class="hover:text-white transition">Access &amp; Activity Logs</a>
                        @endif

                        @if(request()->routeIs('admin.dashboard'))
                            <a href="{{ route('admin.dashboard') }}" class="hover:text-white transition">Admin Dashboard</a>
                        @endif

                        <a href="/app/" class="hover:text-white transition">Scanner PWA</a>
                    </nav>

                    @if($layoutAccount)
                    <div class="flex items-center space-x-3 border-l border-slate-700 pl-4">
                        <div class="text-right hidden sm:block">
                            <div class="text-xs font-medium text-slate-200">
                                {{ $layoutAccount->email }}
                            </div>
                            <div class="flex items-center justify-end gap-1.5 mt-0.5">
                                <span class="px-2 py-0.5 text-[10px] font-semibold rounded-full bg-sky-500/20 text-sky-300 border border-sky-500/30 uppercase tracking-wider">
                                    {{ $layoutAccount->role }}
                                </span>
                            </div>
                        </div>
                    </div>
                    @endif
                </div>
            </div>
        </header>
        @endunless

        <main class="flex-1 flex flex-col w-full">
            @if(session('success'))
                <div data-session-alert class="bg-emerald-50 border border-emerald-200 text-emerald-800 px-4 py-3 rounded-xl text-xs flex justify-between items-center shadow-sm">
                    <span>{{ session('success') }}</span>
                    <button type="button" data-dismiss-alert class="text-emerald-600 hover:text-emerald-800 font-bold" aria-label="Dismiss alert">&times;</button>
                </div>
            @endif

            @if(session('error'))
                <div data-session-alert class="bg-red-50 border border-red-200 text-red-800 px-4 py-3 rounded-xl text-xs flex justify-between items-center shadow-sm">
                    <span>{{ session('error') }}</span>
                    <button type="button" data-dismiss-alert class="text-red-600 hover:text-red-800 font-bold" aria-label="Dismiss alert">&times;</button>
                </div>
            @endif

            @yield('content')
        </main>
    </div>

    <script nonce="{{ $cspNonce ?? '' }}">
    (() => {
        document.addEventListener('click', (event) => {
            const btn = event.target instanceof Element ? event.target.closest('[data-dismiss-alert]') : null;
            if (!btn) return;
            btn.closest('[data-session-alert]')?.remove();
        });
    })();
    </script>

    <script nonce="{{ $cspNonce ?? '' }}">
    (() => {
        const isStandalone = window.matchMedia('(display-mode: standalone)').matches
            || window.navigator.standalone === true;
        const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
        const sessionUserId = window.LaravelUser?.id ? Number(window.LaravelUser.id) : null;

        function reportPwa(eventName) {
            fetch('/api/telemetry/pwa-installed', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-App-Display-Mode': isStandalone ? 'standalone' : 'browser',
                    ...(csrf ? { 'X-CSRF-TOKEN': csrf } : {}),
                },
                body: JSON.stringify({
                    user_id: Number.isInteger(sessionUserId) && sessionUserId > 0 ? sessionUserId : null,
                    platform: navigator.platform || '',
                    display_mode: isStandalone ? 'standalone' : 'browser',
                    event: eventName,
                }),
            }).catch(() => {});
        }

        window.addEventListener('appinstalled', () => reportPwa('appinstalled'));
        if (isStandalone) {
            reportPwa('standalone_launch');
        }
    })();
    </script>

    <script nonce="{{ $cspNonce ?? '' }}">
    (() => {
        if (!window.LaravelUser?.id) return;

        const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
        document.addEventListener('click', (event) => {
            const target = event.target instanceof Element ? event.target : event.target?.parentElement;
            const control = target?.closest('a[href], button, [role="button"], select, input, [tabindex]') || target;
            if (!control || control === document.body || control === document.documentElement || control.dataset?.activityLog === 'off') return;

            const label = (control.getAttribute('aria-label') || control.title || control.innerText || control.textContent || control.name || control.tagName)
                .replace(/\s+/g, ' ')
                .trim()
                .slice(0, 120);
            const href = control instanceof HTMLAnchorElement ? control.getAttribute('href') : '';
            let safeHref = '';
            if (href) {
                try {
                    const parsed = new URL(href, window.location.href);
                    safeHref = parsed.origin === window.location.origin ? parsed.pathname : parsed.origin;
                    if (safeHref.startsWith('/invite/')) safeHref = '/invite/[redacted]';
                } catch (_) {}
            }
            const detail = `Clicked ${control.tagName.toLowerCase()} "${label}"${safeHref ? ` (${safeHref})` : ''}`.slice(0, 255);

            fetch('/api/telemetry/action', {
                method: 'POST',
                keepalive: true,
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-App-Display-Mode': window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true ? 'standalone' : 'browser',
                    ...(csrf ? { 'X-CSRF-TOKEN': csrf } : {}),
                },
                body: JSON.stringify({
                    event_type: 'ui_click',
                    action_summary: detail,
                    station_id: window.activeStationId || window.userAssignedStationId || window.LaravelUser?.station_id || null,
                }),
            }).catch(() => {});
        }, true);
    })();
    </script>

    @stack('scripts')
</body>
</html>