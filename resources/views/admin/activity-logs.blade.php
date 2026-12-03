@extends('layouts.app')

@section('title', 'PickUp Hub | Access & Activity Logs')

@section('content')
<div id="activity-log-page" data-api-base="{{ url('/api') }}" class="min-h-screen bg-slate-100/80 px-4 py-6 text-slate-900 sm:px-6 lg:px-8">
    <div class="mx-auto max-w-7xl space-y-6">
        <header class="flex flex-col gap-4 rounded-3xl border border-slate-200 bg-white p-6 shadow-sm sm:flex-row sm:items-center sm:justify-between">
            <div>
                <p class="mb-2 inline-flex rounded-full bg-teal-50 px-3 py-1 text-xs font-semibold text-teal-800">Admin / SuperAdmin</p>
                <h1 class="text-2xl font-bold tracking-tight">Access &amp; Activity Logs</h1>
                <p class="mt-1 text-sm text-slate-500">Recent page visits, clicks, and account actions across station accounts. Updates every 3 seconds.</p>
            </div>
            <div class="flex flex-wrap items-center gap-3">
                <a href="{{ route('admin.access.dashboard') }}" class="rounded-xl border border-slate-200 px-4 py-2.5 text-sm font-semibold text-slate-700 transition hover:bg-slate-50">Access dashboard</a>
                <button id="refresh-activity-logs" type="button" class="rounded-xl bg-slate-900 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-slate-700">Refresh logs</button>
            </div>
        </header>

        <div class="flex items-center justify-between rounded-2xl border border-slate-200 bg-white px-5 py-3 text-xs text-slate-500 shadow-sm">
            <span>Showing the latest 100 entries. Times are displayed in East Africa Time.</span>
            <span id="activity-log-status" aria-live="polite">Loading...</span>
        </div>

        <section class="grid gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:grid-cols-[minmax(0,1fr)_16rem]">
            <label class="space-y-1 text-xs font-semibold text-slate-600">
                <span>Search station, Sqid, URL, or account</span>
                <input id="activity-station-search" type="search" autocomplete="off" placeholder="e.g. Nakuru or EfhxLZ"
                       class="w-full rounded-xl border border-slate-300 px-3 py-2.5 text-sm font-normal text-slate-900 outline-none focus:border-teal-600 focus:ring-2 focus:ring-teal-100">
            </label>
            <label class="space-y-1 text-xs font-semibold text-slate-600">
                <span>Event type</span>
                <select id="activity-event-filter" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm font-normal text-slate-900 outline-none focus:border-teal-600 focus:ring-2 focus:ring-teal-100">
                    <option value="">All events</option>
                </select>
            </label>
        </section>

        <section class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                    <thead class="bg-slate-50 text-[11px] font-bold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="whitespace-nowrap px-5 py-3">Time (EAT)</th>
                            <th class="whitespace-nowrap px-5 py-3">Account</th>
                            <th class="whitespace-nowrap px-5 py-3">Email</th>
                            <th class="whitespace-nowrap px-5 py-3">Event</th>
                            <th class="whitespace-nowrap px-5 py-3">Station</th>
                            <th class="min-w-72 px-5 py-3">Action / URL</th>
                            <th class="whitespace-nowrap px-5 py-3">Method</th>
                            <th class="whitespace-nowrap px-5 py-3">Mode</th>
                        </tr>
                    </thead>
                    <tbody id="activity-log-rows" class="divide-y divide-slate-100">
                        <tr><td colspan="8" class="px-5 py-10 text-center text-sm text-slate-400">Loading activity...</td></tr>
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
    const root = document.getElementById('activity-log-page');
    if (!root) return;

    const apiBase = root.dataset.apiBase || '/api';
    const rows = document.getElementById('activity-log-rows');
    const status = document.getElementById('activity-log-status');
    const refresh = document.getElementById('refresh-activity-logs');
    const stationSearch = document.getElementById('activity-station-search');
    const eventFilter = document.getElementById('activity-event-filter');
    let loading = false;
    let allLogs = [];
    let stationNames = new Map();

    const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (char) => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;',
    })[char]);

    const formatTime = (value) => {
        if (!value) return '—';
        const date = new Date(String(value).replace(' ', 'T'));
        return Number.isNaN(date.getTime()) ? String(value) : new Intl.DateTimeFormat('en-KE', {
            timeZone: 'Africa/Nairobi', dateStyle: 'medium', timeStyle: 'medium',
        }).format(date);
    };

    function renderLogs() {
        const search = (stationSearch?.value || '').trim().toLocaleLowerCase();
        const selectedEvent = eventFilter?.value || '';
        const filteredLogs = allLogs.filter((log) => {
            const meta = log.meta && typeof log.meta === 'object' ? log.meta : {};
            const station = log.visited_station_name || stationNames.get(String(log.station_id)) || '';
            const detail = meta.detail || log.path || '';
            const searchable = [station, log.visited_station_sqid, log.station_id, detail, log.event_type, log.user?.name, meta.user_name, meta.actor_email].join(' ').toLocaleLowerCase();
            return (!search || searchable.includes(search)) && (!selectedEvent || log.event_type === selectedEvent);
        });

        if (!filteredLogs.length) {
            rows.innerHTML = `<tr><td colspan="8" class="px-5 py-10 text-center text-sm text-slate-400">${allLogs.length ? 'No activity matches these filters.' : 'No activity has been recorded yet.'}</td></tr>`;
        } else {
            rows.innerHTML = filteredLogs.map((log) => {
                const meta = log.meta && typeof log.meta === 'object' ? log.meta : {};
                const accountName = log.user?.name || meta.user_name || 'Unknown account';
                const email = meta.actor_email || log.user?.email || '—';
                const detail = meta.detail || log.path || '—';
                const station = log.visited_station_name || stationNames.get(String(log.station_id)) || (log.station_id ? `Station #${log.station_id}` : '—');
                const mode = log.is_pwa ? 'PWA' : 'Browser';

                return `<tr class="hover:bg-slate-50">
                    <td class="whitespace-nowrap px-5 py-3 text-xs text-slate-500">${escapeHtml(formatTime(log.created_at))}</td>
                    <td class="whitespace-nowrap px-5 py-3 font-medium text-slate-900">${escapeHtml(accountName)}</td>
                    <td class="whitespace-nowrap px-5 py-3 text-xs text-slate-600">${escapeHtml(email)}</td>
                    <td class="whitespace-nowrap px-5 py-3"><span class="rounded-md bg-slate-100 px-2 py-1 font-mono text-xs text-slate-700">${escapeHtml(log.event_type)}</span></td>
                    <td class="whitespace-nowrap px-5 py-3 text-xs text-slate-600">${escapeHtml(station)}</td>
                    <td class="max-w-xl px-5 py-3 text-xs text-slate-700" title="${escapeHtml(detail)}">${escapeHtml(detail)}</td>
                    <td class="whitespace-nowrap px-5 py-3 font-mono text-xs text-slate-500">${escapeHtml(log.method || '—')}</td>
                    <td class="whitespace-nowrap px-5 py-3 text-xs text-slate-500">${escapeHtml(mode)}</td>
                </tr>`;
            }).join('');
        }

        if (status) status.textContent = `Live · Showing ${filteredLogs.length} of ${allLogs.length} · Updated ${formatTime(new Date().toISOString())}`;
    }

    function updateEventOptions() {
        if (!eventFilter) return;
        const selected = eventFilter.value;
        const eventTypes = [...new Set(allLogs.map((log) => log.event_type).filter(Boolean))].sort();
        eventFilter.innerHTML = '<option value="">All events</option>' + eventTypes.map((eventType) => `<option value="${escapeHtml(eventType)}">${escapeHtml(eventType)}</option>`).join('');
        eventFilter.value = eventTypes.includes(selected) ? selected : '';
    }

    async function loadLogs() {
        if (loading) return;
        loading = true;
        if (refresh) refresh.disabled = true;
        if (status) status.textContent = 'Refreshing...';

        try {
            const response = await fetch(`${apiBase}/admin/telemetry/summary?_=${Date.now()}`, {
                headers: { Accept: 'application/json', 'Cache-Control': 'no-cache' },
                cache: 'no-store',
            });
            const payload = await response.json();
            if (!response.ok) throw new Error(payload.message || 'Unable to load activity logs.');

            allLogs = Array.isArray(payload.recent_logs) ? payload.recent_logs : [];
            stationNames = new Map((Array.isArray(payload.users) ? payload.users : []).map((station) => [String(station.id), station.name]));
            updateEventOptions();
            renderLogs();
        } catch (error) {
            if (status) status.textContent = error.message || 'Unable to load activity logs.';
            if (!rows.querySelector('tr')) {
                rows.innerHTML = '<tr><td colspan="8" class="px-5 py-10 text-center text-sm text-rose-600">Could not load activity logs. Check your Admin/SuperAdmin access and try again.</td></tr>';
            }
        } finally {
            loading = false;
            if (refresh) refresh.disabled = false;
        }
    }

    refresh?.addEventListener('click', loadLogs);
    stationSearch?.addEventListener('input', renderLogs);
    eventFilter?.addEventListener('change', renderLogs);
    loadLogs();
    const pollTimer = window.setInterval(() => {
        if (!document.hidden) loadLogs();
    }, 3000);
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) loadLogs();
    });
    window.addEventListener('pagehide', () => window.clearInterval(pollTimer), { once: true });
})();
</script>
@endPushOnce
