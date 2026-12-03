@extends('layouts.app')

@section('title', 'Internal Access, Stations & PWA Telemetry')

@pushOnce('styles')
    @if (!app()->bound('vite') && !file_exists(public_path('build/manifest.json')))
        <script src="https://cdn.tailwindcss.com"></script>
    @endif
@endPushOnce

@section('content')
<div id="access-monitor-app"
     data-api-base="{{ url('/api') }}"
     data-current-role="{{ request()->user()?->role ?? '' }}"
     class="min-h-screen bg-slate-100/80 text-slate-900 py-6 px-4 sm:px-6 lg:px-8 antialiased">
    <div class="max-w-7xl mx-auto space-y-6">

        {{-- Header --}}
        <header class="bg-white border border-slate-200/80 rounded-3xl shadow-sm p-6 flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div>
                <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full text-xs font-semibold bg-teal-50 text-teal-800 ring-1 ring-inset ring-teal-600/20 mb-2">
                    <span class="h-2 w-2 rounded-full bg-emerald-500 animate-pulse"></span>
                    Live DB Poll: Every 3s · Africa/Nairobi (EAT)
                </div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900">Station Accounts, PWA Installs &amp; Activity Logs</h1>
                <p class="text-xs sm:text-sm text-slate-500 mt-1">
                    Tracks specific user actions (including selecting a station different from the assigned one), station Sqids, generated access links, browser &amp; PWA mode, and Nairobi timestamps.
                </p>
            </div>

            <div class="flex items-center gap-3 self-start md:self-auto">
                <a href="{{ route('admin.activity-logs') }}"
                   class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-xs font-semibold text-slate-700 shadow-sm transition hover:bg-slate-50">
                    View Activity Log
                </a>
                <span id="last-poll-indicator" class="text-[11px] font-mono text-slate-400">Syncing...</span>
                <button type="button" id="refresh-telemetry-btn"
                        class="inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-slate-900 hover:bg-slate-800 disabled:opacity-60 text-white text-xs sm:text-sm font-semibold shadow-2xs transition cursor-pointer">
                    Refresh Telemetry
                </button>
            </div>
        </header>

        {{-- Alert Banner --}}
        <div id="monitor-alert" class="hidden px-4 py-3 rounded-2xl text-sm font-medium border"></div>

        <section class="overflow-hidden rounded-3xl border border-rose-200 bg-white shadow-sm">
            <div class="border-b border-rose-100 px-6 py-4">
                <h2 class="text-base font-bold text-slate-900">Security Blacklist</h2>
                <p class="mt-1 text-xs text-slate-500">Devices are blocked after repeated URL cooldowns. Station emails are blocked after repeated login cooldowns. Admins can revoke a block here.</p>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-left text-xs sm:text-sm">
                    <thead class="bg-slate-50 text-[11px] font-bold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="whitespace-nowrap px-5 py-3">Type</th>
                            <th class="whitespace-nowrap px-5 py-3">Email / Device</th>
                            <th class="min-w-64 px-5 py-3">Reason</th>
                            <th class="whitespace-nowrap px-5 py-3">Cooldowns</th>
                            <th class="whitespace-nowrap px-5 py-3">Blocked (EAT)</th>
                            <th class="whitespace-nowrap px-5 py-3 text-right">Admin action</th>
                        </tr>
                    </thead>
                    <tbody id="security-blacklist-tbody" class="divide-y divide-slate-100">
                        <tr><td colspan="6" class="px-5 py-8 text-center text-xs text-slate-400">Loading security blocks...</td></tr>
                    </tbody>
                </table>
            </div>
        </section>

        {{-- Existing station account access table --}}
        <section class="bg-white border border-slate-200/80 rounded-3xl shadow-sm overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
                <div>
                        <h2 class="text-base font-bold text-slate-900">Station Login Accounts &amp; Expiry</h2>
                    <p class="text-xs text-slate-500">Existing station emails are the login accounts. Deactivation and reactivation notices go to those emails.</p>
                </div>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200/80 text-xs sm:text-sm">
                    <thead class="bg-slate-50 text-slate-500 text-[11px] font-bold uppercase tracking-wider">
                        <tr>
                            <th class="px-5 py-3 text-left">Station Account</th>
                            <th class="px-5 py-3 text-left">Status</th>
                            <th class="px-5 py-3 text-left">Current Station (Sqid)</th>
                            <th class="px-5 py-3 text-left">Generated Link</th>
                            <th class="px-5 py-3 text-left">PWA Installed (EAT)</th>
                            <th class="px-5 py-3 text-left">Last Seen (EAT)</th>
                            <th class="px-5 py-3 text-right">Access Control</th>
                        </tr>
                    </thead>
                    <tbody id="operators-tbody" class="divide-y divide-slate-100 bg-white">
                        <tr>
                            <td colspan="7" class="px-6 py-8 text-center text-slate-400 text-xs">Loading telemetry...</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        {{-- Generated Links Directory View --}}
        <section class="bg-white border border-slate-200/80 rounded-3xl shadow-sm overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
                <div>
                    <h2 class="text-base font-bold text-slate-900">Generated &amp; Saved Access Links View</h2>
                    <p class="text-xs text-slate-500">Hover over any generated link or use the Copy button to copy it directly.</p>
                </div>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200/80 text-xs sm:text-sm">
                    <thead class="bg-slate-50 text-slate-500 text-[11px] font-bold uppercase tracking-wider">
                        <tr>
                            <th class="px-5 py-3 text-left">Operator / Label</th>
                            <th class="px-5 py-3 text-left">Generated Link</th>
                            <th class="px-5 py-3 text-left">Station (Sqid)</th>
                            <th class="px-5 py-3 text-left">Uses</th>
                            <th class="px-5 py-3 text-left">Expires (EAT)</th>
                            <th class="px-5 py-3 text-right">Copy</th>
                        </tr>
                    </thead>
                    <tbody id="generated-links-tbody" class="divide-y divide-slate-100 bg-white">
                        <tr>
                            <td colspan="6" class="px-6 py-8 text-center text-slate-400 text-xs">Loading generated links...</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        {{-- Recent Activity & Station Switch Log --}}
        <section class="bg-white border border-slate-200/80 rounded-3xl shadow-sm overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-100">
                <h2 class="text-base font-bold text-slate-900">Recent User Actions, Station Selections &amp; PWA Events</h2>
                <p class="text-xs text-slate-500">Polls every 3 seconds in Nairobi time (EAT). Highlights when a selected station differs from the assigned station.</p>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200/80 text-xs sm:text-sm">
                    <thead class="bg-slate-50 text-slate-500 text-[11px] font-bold uppercase tracking-wider">
                        <tr>
                            <th class="px-5 py-3 text-left">Time (Nairobi)</th>
                            <th class="px-5 py-3 text-left">User</th>
                            <th class="px-5 py-3 text-left">Action</th>
                            <th class="px-5 py-3 text-left">Station (Sqid)</th>
                            <th class="px-5 py-3 text-left">Action Details</th>
                            <th class="px-5 py-3 text-left">Browser &amp; Mode</th>
                        </tr>
                    </thead>
                    <tbody id="activity-tbody" class="divide-y divide-slate-100 bg-white">
                        <tr>
                            <td colspan="6" class="px-6 py-8 text-center text-slate-400 text-xs">Loading activity log...</td>
                        </tr>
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
    const root = document.getElementById('access-monitor-app');
    const apiBase = root?.dataset.apiBase || '/api';
    const currentRole = root?.dataset.currentRole || '';
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';

    const alertBox = document.getElementById('monitor-alert');
    const operatorsTbody = document.getElementById('operators-tbody');
    const linksTbody = document.getElementById('generated-links-tbody');
    const activityTbody = document.getElementById('activity-tbody');
    const blacklistTbody = document.getElementById('security-blacklist-tbody');
    const refreshBtn = document.getElementById('refresh-telemetry-btn');
    const pollIndicator = document.getElementById('last-poll-indicator');

    const stationsById = new Map();
    const sessionGeneratedLinks = [];
    let pollInFlight = false;
    let pollTimer = null;

    const SQIDS_ALPHABET = 'k3N7pR9xT2vB5mQ8wZ4yF6cJ1hL0gD9sA3eU7oI2nM8bV5xC1zK4rP6tY';

    function encodeSqid(num) {
        const n = Number(num);
        if (!Number.isInteger(n) || n <= 0) return '';
        let val = n + 100000;
        const base = SQIDS_ALPHABET.length;
        let out = '';
        while (val > 0) {
            out = SQIDS_ALPHABET[val % base] + out;
            val = Math.floor(val / base);
        }
        return out.padStart(6, SQIDS_ALPHABET[0]);
    }

    function getStationSqid(stationId, stationObj = null) {
        if (!stationId && !stationObj?.public_id) return '';
        if (typeof stationId === 'string' && !/^\d+$/.test(stationId)) return stationId;
        if (stationObj?.public_id) return String(stationObj.public_id);
        const cached = stationsById.get(String(stationId));
        if (cached?.public_id) return String(cached.public_id);
        return encodeSqid(stationId);
    }

    function formatStationDisplay(stationId) {
        if (!stationId) return '—';
        const key = String(stationId);
        const sqid = getStationSqid(key);
        const station = stationsById.get(key);
        const label = station?.unique_identifier || station?.name || '';
        return label ? `${label} (${sqid})` : (sqid || '—');
    }

    function formatNairobiTime(isoOrDate) {
        if (!isoOrDate) return '—';
        const d = new Date(isoOrDate);
        if (Number.isNaN(d.getTime())) return String(isoOrDate);

        const parts = new Intl.DateTimeFormat('en-GB', {
            timeZone: 'Africa/Nairobi',
            year: 'numeric',
            month: '2-digit',
            day: '2-digit',
            hour: '2-digit',
            minute: '2-digit',
            second: '2-digit',
            hour12: false,
        }).formatToParts(d);

        const map = Object.fromEntries(parts.map(p => [p.type, p.value]));
        return `${map.year}-${map.month}-${map.day} ${map.hour}:${map.minute}:${map.second} EAT`;
    }

    function isExpired(expiresAt) {
        if (!expiresAt) return false;
        const ts = new Date(expiresAt).getTime();
        return !Number.isNaN(ts) && ts < Date.now();
    }

    function detectBrowser(uaString = '') {
        const ua = String(uaString || '');
        if (!ua) return 'Unknown Browser';
        if (/Edg\//i.test(ua)) return 'Microsoft Edge';
        if (/OPR\/|Opera/i.test(ua)) return 'Opera';
        if (/Firefox\//i.test(ua)) return 'Firefox';
        if (/Chrome\//i.test(ua) && !/Chromium|Edg\//i.test(ua)) return 'Google Chrome';
        if (/Safari\//i.test(ua) && !/Chrome|Chromium|Android/i.test(ua)) return 'Safari';
        return 'Browser';
    }

    function showAlert(msg, type = 'success') {
        if (!alertBox) return;
        alertBox.className = 'px-4 py-3 rounded-2xl text-sm font-medium border ' + (
            type === 'error'
                ? 'bg-rose-50 text-rose-800 border-rose-200'
                : 'bg-emerald-50 text-emerald-800 border-emerald-200'
        );
        alertBox.textContent = msg;
        alertBox.classList.remove('hidden');
    }

    function headers(extra = {}) {
        return {
            'Accept': 'application/json',
            ...(csrfToken ? { 'X-CSRF-TOKEN': csrfToken } : {}),
            ...extra,
        };
    }

    function escapeHtml(value) {
        return String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    async function copyText(text, successMsg = 'Generated link copied to clipboard.', triggerEl = null) {
        const cleanText = String(text || '').trim();
        if (!cleanText) return;

        let copied = false;

        if (navigator.clipboard && window.isSecureContext) {
            try {
                await navigator.clipboard.writeText(cleanText);
                copied = true;
            } catch (_) {
                copied = false;
            }
        }

        if (!copied) {
            try {
                const helper = document.createElement('textarea');
                helper.value = cleanText;
                helper.setAttribute('readonly', '');
                helper.style.position = 'fixed';
                helper.style.left = '-9999px';
                document.body.appendChild(helper);
                helper.select();
                helper.setSelectionRange(0, cleanText.length);
                copied = document.execCommand('copy');
                document.body.removeChild(helper);
            } catch (_) {
                copied = false;
            }
        }

        if (!copied) {
            showAlert('Unable to copy automatically; copy the link manually.', 'error');
            return;
        }

        if (triggerEl) {
            const prevText = triggerEl.textContent;
            triggerEl.textContent = 'Copied!';
            setTimeout(() => {
                triggerEl.textContent = prevText || 'Copy';
            }, 1400);
        }

        showAlert(successMsg);
    }

    function renderHoverableLink(url, compact = false) {
        if (!url) {
            return '<span class="text-xs text-slate-400">No link</span>';
        }

        const codeClass = compact
            ? 'font-mono text-[11px] text-teal-800 truncate'
            : 'font-mono text-xs text-teal-800 truncate';

        return `
            <div class="group inline-flex items-center gap-1.5 max-w-xs py-0.5 px-1.5 -mx-1.5 rounded-lg hover:bg-teal-50/90 transition">
                <code class="${codeClass}" title="${escapeHtml(url)}">${escapeHtml(url)}</code>
                <button type="button"
                        data-copy-url="${escapeHtml(url)}"
                        title="Copy generated link"
                        class="copy-row-link-btn opacity-0 group-hover:opacity-100 focus:opacity-100 px-2 py-0.5 rounded bg-teal-600 hover:bg-teal-700 text-white text-[11px] font-semibold shrink-0 transition cursor-pointer">
                    Copy
                </button>
            </div>
        `;
    }

    async function loadStations() {
        try {
            const res = await fetch(`${apiBase}/admin/stations?_t=${Date.now()}`, {
                headers: headers({ 'Cache-Control': 'no-cache' }),
                cache: 'no-store',
            });
            if (!res.ok) return;
            const data = await res.json();
            const list = Array.isArray(data) ? data : (data.data || []);
            stationsById.clear();
            list.forEach(st => {
                stationsById.set(String(st.id), st);
            });
        } catch (_) {}
    }

    function formatActionDetails(log) {
        const meta = (log.meta && typeof log.meta === 'object') ? log.meta : {};
        if (meta.detail) return String(meta.detail);
        if (log.event_type === 'station_switched') {
            const fromId = meta.from_station_sqid || meta.from_station_id;
            const toId = meta.to_station_sqid || meta.to_station_id || log.station_id;
            const fromLabel = fromId ? formatStationDisplay(fromId) : 'None';
            const toLabel = toId ? formatStationDisplay(toId) : '—';
            return `${fromLabel} -> ${toLabel}`;
        }
        if (log.path) {
            return `${log.method ? log.method + ' ' : ''}${log.path}`;
        }
        return '—';
    }

    function renderOperators(users = []) {
        if (!operatorsTbody) return;
        if (!users.length) {
            operatorsTbody.innerHTML = '<tr><td colspan="7" class="px-6 py-8 text-center text-slate-400 text-xs">No station accounts found.</td></tr>';
            return;
        }

        operatorsTbody.innerHTML = users.map(u => {
            const expired = isExpired(u.access_expires_at);
            const active = Boolean(u.is_active) && !u.revoked_at && !expired && Boolean(u.access_expires_at);

            const coolingDown = u.login_cooloff_until && new Date(u.login_cooloff_until) > new Date();
            const permanentlyLocked = Number(u.login_cooloff_count) >= 3;
            const statusBadge = permanentlyLocked
                ? '<span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-rose-50 text-rose-700">Locked — SuperAdmin unlock</span>'
                : (coolingDown
                    ? '<span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-amber-50 text-amber-800">Login cooldown</span>'
                    : (expired
                ? '<span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-amber-50 text-amber-800">Account Expired</span>'
                : (!Boolean(u.is_active) || u.revoked_at
                    ? '<span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-rose-50 text-rose-700">Deactivated</span>'
                    : '<span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-700">Active</span>')));

            const linkUrl = u.access_link || u.invite_url || '';
            const linkCell = renderHoverableLink(linkUrl, true);
            const accountExpiry = u.access_expires_at
                ? `Account expiry: ${formatNairobiTime(u.access_expires_at)}`
                : (u.email_verified_at ? 'No active account period' : 'Awaiting first activation');
            const loginLockStatus = u.login_cooloff_until
                ? `Login cooldown until: ${formatNairobiTime(u.login_cooloff_until)}`
                : `Login cooldowns: ${Number(u.login_cooloff_count) || 0} / 3`;

            const stationReference = String(u.public_id || '');
            const actionBtn = !stationReference
                ? '<span class="text-xs text-slate-400">Station reference unavailable</span>'
                : (permanentlyLocked && currentRole !== 'superadmin'
                ? '<span class="text-xs font-semibold text-rose-700">SuperAdmin unlock required</span>'
                : (active
                ? `<button type="button" data-station-id="${escapeHtml(stationReference)}" data-action="deactivate" class="toggle-access-btn px-3 py-1.5 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-700 text-xs font-semibold cursor-pointer">Deactivate</button>`
                : `<button type="button" data-station-id="${escapeHtml(stationReference)}" data-action="reactivate" class="toggle-access-btn px-3 py-1.5 rounded-xl bg-emerald-50 hover:bg-emerald-100 text-emerald-700 text-xs font-semibold cursor-pointer">Reactivate</button>`));

            return `
                <tr class="hover:bg-slate-50/70">
                    <td class="px-5 py-3.5"><div class="font-medium text-slate-900">${escapeHtml(u.name || ('Station ' + stationReference))}</div><div class="text-[11px] text-slate-500">${escapeHtml(u.email || '')}</div></td>
                    <td class="px-5 py-3.5">${statusBadge}<div class="mt-1 text-[11px] text-slate-500">${escapeHtml(accountExpiry)}</div><div class="text-[11px] text-slate-500">${escapeHtml(loginLockStatus)}</div></td>
                    <td class="px-5 py-3.5 font-mono text-xs text-slate-700">${escapeHtml(formatStationDisplay(u.current_station_id))}</td>
                    <td class="px-5 py-3.5 max-w-xs">${linkCell}</td>
                    <td class="px-5 py-3.5 text-xs text-slate-600">${u.pwa_installed_at ? escapeHtml(formatNairobiTime(u.pwa_installed_at)) : 'Not recorded'}</td>
                    <td class="px-5 py-3.5 text-xs text-slate-500">${u.last_seen_at ? escapeHtml(formatNairobiTime(u.last_seen_at)) : '—'}</td>
                    <td class="px-5 py-3.5 text-right">${actionBtn}</td>
                </tr>
            `;
        }).join('');
    }

    function renderGeneratedLinks(invites = [], users = []) {
        if (!linksTbody) return;

        const mergedMap = new Map();

        (Array.isArray(invites) ? invites : []).forEach(inv => {
            const url = inv.invite_url || (inv.token ? `${window.location.origin}/invite/${inv.token}` : '');
            if (url) {
                mergedMap.set(url, {
                    label: inv.label || 'Unlabeled Invite',
                    invite_url: url,
                    station_id: inv.station_id,
                    uses_count: inv.uses_count ?? 0,
                    max_uses: inv.max_uses ?? '∞',
                    expires_at: inv.expires_at ?? null,
                });
            }
        });

        (Array.isArray(users) ? users : []).forEach(u => {
            const url = u.access_link || u.invite_url || '';
            if (url && !mergedMap.has(url)) {
                mergedMap.set(url, {
                    label: u.name || 'Operator',
                    invite_url: url,
                    station_id: u.current_station_id,
                    uses_count: 1,
                    max_uses: 1,
                    expires_at: u.access_expires_at ?? null,
                });
            }
        });

        sessionGeneratedLinks.forEach(item => {
            if (item.invite_url && !mergedMap.has(item.invite_url)) {
                mergedMap.set(item.invite_url, item);
            }
        });

        const list = Array.from(mergedMap.values());
        if (!list.length) {
            linksTbody.innerHTML = '<tr><td colspan="6" class="px-6 py-8 text-center text-slate-400 text-xs">No generated links yet.</td></tr>';
            return;
        }

        linksTbody.innerHTML = list.map(inv => {
            const expired = isExpired(inv.expires_at);
            const usesText = `${Number(inv.uses_count ?? 0)} / ${inv.max_uses ?? '∞'}`;

            return `
                <tr class="hover:bg-slate-50/70">
                    <td class="px-5 py-3.5 text-xs font-semibold text-slate-900">${escapeHtml(inv.label || 'Unlabeled Invite')}</td>
                    <td class="px-5 py-3.5 max-w-xs">${renderHoverableLink(inv.invite_url, false)}</td>
                    <td class="px-5 py-3.5 font-mono text-xs text-slate-700">${escapeHtml(formatStationDisplay(inv.station_id))}</td>
                    <td class="px-5 py-3.5 font-mono text-xs text-slate-600">${escapeHtml(usesText)}</td>
                    <td class="px-5 py-3.5 text-xs ${expired ? 'text-rose-700 font-semibold' : 'text-slate-600'}">${inv.expires_at ? escapeHtml(formatNairobiTime(inv.expires_at)) : 'Never'}</td>
                    <td class="px-5 py-3.5 text-right">
                        <button type="button" data-copy-url="${escapeHtml(inv.invite_url)}" class="copy-row-link-btn px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-xs font-semibold text-slate-700 cursor-pointer">Copy</button>
                    </td>
                </tr>
            `;
        }).join('');
    }

    function renderLogs(logs = []) {
        if (!activityTbody) return;
        if (!logs.length) {
            activityTbody.innerHTML = '<tr><td colspan="6" class="px-6 py-8 text-center text-slate-400 text-xs">No user actions logged yet.</td></tr>';
            return;
        }

        activityTbody.innerHTML = logs.map(log => {
            const meta = (log.meta && typeof log.meta === 'object') ? log.meta : {};
            const isMismatch = Boolean(meta.different_from_assigned);
            const details = formatActionDetails(log);
            const browserName = detectBrowser(log.user_agent);
            const modeLabel = log.is_pwa ? `${browserName} · PWA` : `${browserName} · Browser`;
            const userName = log.user?.name || meta.user_name || 'Unidentified User';

            return `
                <tr class="${isMismatch ? 'bg-amber-50/60 hover:bg-amber-50' : 'hover:bg-slate-50/70'}">
                    <td class="px-5 py-3 text-xs font-mono text-slate-500 whitespace-nowrap">${escapeHtml(formatNairobiTime(log.created_at))}</td>
                    <td class="px-5 py-3 text-xs font-semibold text-slate-900">${escapeHtml(userName)}</td>
                    <td class="px-5 py-3">
                        <span class="px-2 py-0.5 rounded-md text-xs font-mono ${isMismatch ? 'bg-amber-100 text-amber-900 font-semibold' : 'bg-slate-100 text-slate-700'}">${escapeHtml(log.event_type)}</span>
                    </td>
                    <td class="px-5 py-3 font-mono text-xs text-slate-600">${escapeHtml(formatStationDisplay(log.station_id))}</td>
                    <td class="px-5 py-3 text-xs text-slate-700 max-w-md" title="${escapeHtml(details)}">${escapeHtml(details)}</td>
                    <td class="px-5 py-3 text-xs font-semibold ${log.is_pwa ? 'text-teal-700' : 'text-slate-600'}">${escapeHtml(modeLabel)}</td>
                </tr>
            `;
        }).join('');
    }

    function renderSecurityBlacklist(blacklist = {}) {
        if (!blacklistTbody) return;

        const entries = [
            ...(Array.isArray(blacklist.emails) ? blacklist.emails : []).map(entry => ({ ...entry, type: 'email', label: entry.email || 'Unknown email' })),
            ...(Array.isArray(blacklist.devices) ? blacklist.devices : []).map(entry => ({ ...entry, type: 'device', label: `Device ${String(entry.key || '').slice(0, 12)}…` })),
        ];

        if (!entries.length) {
            blacklistTbody.innerHTML = '<tr><td colspan="6" class="px-5 py-8 text-center text-xs text-slate-400">No security blocks are active.</td></tr>';
            return;
        }

        blacklistTbody.innerHTML = entries.map(entry => `
            <tr class="hover:bg-slate-50">
                <td class="whitespace-nowrap px-5 py-3 font-semibold uppercase text-slate-600">${escapeHtml(entry.type)}</td>
                <td class="px-5 py-3 font-mono text-xs text-slate-800" title="${escapeHtml(entry.key)}">${escapeHtml(entry.label)}</td>
                <td class="px-5 py-3 text-xs text-slate-600">${escapeHtml(entry.reason || 'Repeated security attempts')}</td>
                <td class="whitespace-nowrap px-5 py-3 text-xs text-slate-600">${escapeHtml(entry.cooldown_count || 0)}</td>
                <td class="whitespace-nowrap px-5 py-3 text-xs text-slate-600">${escapeHtml(formatNairobiTime(entry.blocked_at))}</td>
                <td class="whitespace-nowrap px-5 py-3 text-right">
                    <button type="button" data-blacklist-type="${escapeHtml(entry.type)}" data-blacklist-key="${escapeHtml(entry.key)}" class="revoke-blacklist-btn rounded-lg border border-rose-200 px-3 py-1.5 text-xs font-semibold text-rose-700 transition hover:bg-rose-50">Revoke block</button>
                </td>
            </tr>
        `).join('');
    }

    async function loadTelemetry({ manual = false } = {}) {
        if (pollInFlight) return;
        pollInFlight = true;

        if (manual && refreshBtn) {
            refreshBtn.disabled = true;
            refreshBtn.textContent = 'Refreshing...';
        }

        try {
            const res = await fetch(`${apiBase}/admin/telemetry/summary?_t=${Date.now()}`, {
                headers: headers({ 'Cache-Control': 'no-cache' }),
                cache: 'no-store',
            });
            const json = await res.json();

            if (!res.ok) {
                if (manual) showAlert(json.message || 'Unable to load telemetry summary.', 'error');
                return;
            }

            const users = Array.isArray(json.users) ? json.users : [];
            const invites = Array.isArray(json.invites) ? json.invites : [];
            const logs = Array.isArray(json.recent_logs) ? json.recent_logs : [];

            renderOperators(users);
            renderGeneratedLinks(invites, users);
            renderLogs(logs);
            renderSecurityBlacklist(json.security_blacklist || {});

            if (pollIndicator) {
                pollIndicator.textContent = `Polled ${formatNairobiTime(new Date())}`;
            }
            if (manual) {
                showAlert('Telemetry refreshed from database.');
            }
        } catch (_) {
            if (manual) showAlert('Network error while refreshing telemetry.', 'error');
        } finally {
            pollInFlight = false;
            if (manual && refreshBtn) {
                refreshBtn.disabled = false;
                refreshBtn.textContent = 'Refresh Telemetry';
            }
        }
    }

    function startPolling() {
        if (pollTimer) clearInterval(pollTimer);
        pollTimer = setInterval(() => {
            if (!document.hidden) {
                loadTelemetry({ manual: false });
            }
        }, 3000);
    }

    document.addEventListener('click', (e) => {
        const copyBtn = e.target.closest('.copy-row-link-btn');
        if (copyBtn) {
            e.preventDefault();
            e.stopPropagation();
            copyText(copyBtn.dataset.copyUrl || '', 'Generated link copied to clipboard.', copyBtn);
            return;
        }

        const blacklistBtn = e.target.closest('.revoke-blacklist-btn');
        if (blacklistBtn) {
            const type = blacklistBtn.dataset.blacklistType;
            const key = blacklistBtn.dataset.blacklistKey;
            if (!type || !key) return;

            blacklistBtn.disabled = true;
            fetch(`${apiBase}/admin/access/security-blacklist/${encodeURIComponent(type)}/${encodeURIComponent(key)}/revoke`, {
                method: 'POST',
                headers: headers(),
            })
                .then(response => response.json().then(json => ({ ok: response.ok, json })))
                .then(({ ok, json }) => {
                    if (!ok) {
                        showAlert(json.message || 'Could not revoke the security block.', 'error');
                        blacklistBtn.disabled = false;
                        return;
                    }
                    showAlert(json.message || 'Security block revoked.');
                    loadTelemetry({ manual: false });
                })
                .catch(() => {
                    blacklistBtn.disabled = false;
                    showAlert('Network error while revoking the security block.', 'error');
                });
            return;
        }

        const toggleBtn = e.target.closest('.toggle-access-btn');
        if (!toggleBtn) return;
        const stationId = toggleBtn.dataset.stationId;
        const action = toggleBtn.dataset.action;
        if (!stationId || !action) return;

        fetch(`${apiBase}/admin/access/stations/${stationId}/${action}`, {
            method: 'POST',
            headers: headers(),
        })
            .then(r => r.json().then(json => ({ ok: r.ok, json })))
            .then(({ ok, json }) => {
                if (!ok) {
                    showAlert(json.message || 'Could not update station access.', 'error');
                    return;
                }
                showAlert(json.message || 'Station access updated.');
                loadTelemetry({ manual: false });
            })
            .catch(() => showAlert('Network error while updating station access.', 'error'));
    });

    refreshBtn?.addEventListener('click', async () => {
        await loadStations();
        await loadTelemetry({ manual: true });
    });

    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) {
            loadTelemetry({ manual: false });
        }
    });

    startPolling();
    loadStations();
    loadTelemetry({ manual: false });
})();
</script>
@endPushOnce
