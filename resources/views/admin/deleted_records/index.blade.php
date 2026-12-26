@extends('layouts.app')

@section('title', 'Deleted Records Archive')

@php($nonce = $cspNonce ?? '')
@php($nonceAttr = $nonce !== '' ? 'nonce="' . e($nonce) . '"' : '')

@section('content')
<div class="max-w-7xl mx-auto space-y-6 py-6 px-4 sm:px-6 lg:px-8">

    <!-- Header -->
    <div class="bg-white rounded-xl shadow-sm border border-slate-200 px-6 py-4 flex flex-wrap items-center justify-between gap-3">
        <div>
            <span class="text-[11px] uppercase tracking-wider text-slate-400 font-semibold">Administration Audit</span>
            <h1 class="text-lg font-semibold text-slate-800">Deleted Records &amp; Recovery Archive</h1>
            <p class="text-xs text-slate-500 mt-0.5">Central snapshot log of soft, hard, force, and external deletions across the platform.</p>
        </div>
        <a href="{{ route('admin.dashboard') }}"
           class="text-xs px-3.5 py-2 rounded-lg border border-slate-300 text-slate-700 hover:bg-slate-50 transition-colors">
            Back to Admin Dashboard
        </a>
    </div>

    @if (session('success'))
        <div class="rounded-lg p-3.5 text-xs bg-emerald-50 text-emerald-800 border border-emerald-200">
            {{ session('success') }}
        </div>
    @endif

    @if ($errors->any())
        <div class="rounded-lg p-3.5 text-xs bg-red-50 text-red-800 border border-red-200">
            {{ $errors->first() }}
        </div>
    @endif

    <!-- KPI Strip -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-4">
            <div class="text-[11px] uppercase tracking-wider text-slate-400 font-semibold">Total Deleted</div>
            <div class="text-2xl font-bold text-slate-900 mt-1">{{ number_format($stats['total'] ?? 0) }}</div>
            <div class="text-[11px] text-slate-500 mt-0.5">All captured deletion snapshots</div>
        </div>

        <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-4">
            <div class="text-[11px] uppercase tracking-wider text-amber-600 font-semibold">Restorable Soft Deletes</div>
            <div class="text-2xl font-bold text-amber-700 mt-1">{{ number_format($stats['soft_open'] ?? 0) }}</div>
            <div class="text-[11px] text-slate-500 mt-0.5">Eligible for one-click restore</div>
        </div>

        <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-4">
            <div class="text-[11px] uppercase tracking-wider text-emerald-600 font-semibold">Restored</div>
            <div class="text-2xl font-bold text-emerald-700 mt-1">{{ number_format($stats['restored'] ?? 0) }}</div>
            <div class="text-[11px] text-slate-500 mt-0.5">Recovered back into active tables</div>
        </div>

        <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-4">
            <div class="text-[11px] uppercase tracking-wider text-rose-600 font-semibold">Permanent / External</div>
            <div class="text-2xl font-bold text-rose-700 mt-1">{{ number_format($stats['permanent'] ?? 0) }}</div>
            <div class="text-[11px] text-slate-500 mt-0.5">Force, hard, or non-Eloquent deletes</div>
        </div>
    </div>

    <!-- Filter Bar -->
    <form method="GET" action="{{ route('admin.deleted-records.index') }}"
          class="bg-white rounded-xl shadow-sm border border-slate-200 p-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 items-end">
        <div>
            <label for="filterType" class="block text-[11px] font-semibold uppercase tracking-wider text-slate-500 mb-1">Module</label>
            <select id="filterType" name="type"
                    class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs text-slate-900 bg-white focus:ring-2 focus:ring-blue-500 focus:outline-none">
                <option value="">All Modules</option>
                @foreach ($types as $type)
                    <option value="{{ $type }}" @selected(request('type') === $type)>{{ $type }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label for="filterMode" class="block text-[11px] font-semibold uppercase tracking-wider text-slate-500 mb-1">Mode</label>
            <select id="filterMode" name="mode"
                    class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs text-slate-900 bg-white focus:ring-2 focus:ring-blue-500 focus:outline-none">
                <option value="">All Modes</option>
                <option value="soft" @selected(request('mode') === 'soft')>Soft</option>
                <option value="force" @selected(request('mode') === 'force')>Force</option>
                <option value="hard" @selected(request('mode') === 'hard')>Hard</option>
                <option value="external" @selected(request('mode') === 'external')>External</option>
            </select>
        </div>

        <div>
            <label for="filterState" class="block text-[11px] font-semibold uppercase tracking-wider text-slate-500 mb-1">Recovery State</label>
            <select id="filterState" name="state"
                    class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs text-slate-900 bg-white focus:ring-2 focus:ring-blue-500 focus:outline-none">
                <option value="">All States</option>
                <option value="restorable" @selected(request('state') === 'restorable')>Restorable (Open)</option>
                <option value="restored" @selected(request('state') === 'restored')>Restored</option>
            </select>
        </div>

        <div>
            <label for="filterSearch" class="block text-[11px] font-semibold uppercase tracking-wider text-slate-500 mb-1">Search</label>
            <input type="text" id="filterSearch" name="search" value="{{ request('search') }}"
                   placeholder="Key, actor email, snapshot..."
                   class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs text-slate-900 focus:ring-2 focus:ring-blue-500 focus:outline-none">
        </div>

        <div class="flex items-center gap-2">
            <button type="submit"
                    class="flex-1 bg-blue-600 hover:bg-blue-700 text-white text-xs font-medium py-2 px-3 rounded-lg transition-colors cursor-pointer">
                Apply Filters
            </button>
            <a href="{{ route('admin.deleted-records.index') }}"
               class="text-xs px-3 py-2 rounded-lg border border-slate-300 text-slate-700 hover:bg-slate-50 transition-colors">
                Reset
            </a>
        </div>
    </form>

    <!-- Records Table -->
    <div class="bg-white rounded-xl shadow-sm border border-slate-200 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="border-b border-slate-200 bg-slate-50 text-[11px] uppercase text-slate-500">
                        <th class="py-3 px-4 font-semibold">Module</th>
                        <th class="py-3 px-4 font-semibold">Record Key</th>
                        <th class="py-3 px-4 font-semibold">Station</th>
                        <th class="py-3 px-4 font-semibold">Deleted By</th>
                        <th class="py-3 px-4 font-semibold">Mode</th>
                        <th class="py-3 px-4 font-semibold">Timestamp</th>
                        <th class="py-3 px-4 text-right font-semibold">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-xs">
                    @forelse ($records as $record)
                        @php($isRestorable = $record->deletion_mode === 'soft' && is_null($record->restored_at))
                        @php($modeClasses = match($record->deletion_mode) {
                            'soft'     => 'bg-amber-50 text-amber-700 border-amber-200',
                            'external' => 'bg-indigo-50 text-indigo-700 border-indigo-200',
                            default    => 'bg-rose-50 text-rose-700 border-rose-200',
                        })
                        <tr class="hover:bg-slate-50 transition-colors">
                            <td class="py-3 px-4 align-top whitespace-nowrap">
                                <span class="inline-flex items-center px-2 py-0.5 rounded-md bg-slate-100 text-slate-800 border border-slate-200 font-semibold text-[11px]">
                                    {{ $record->model_label }}
                                </span>
                            </td>
                            <td class="py-3 px-4 align-top font-mono text-slate-900 break-all">
                                {{ $record->record_key ?? ('#' . $record->id) }}
                            </td>
                            <td class="py-3 px-4 align-top text-slate-700 whitespace-nowrap">
                                @if ($record->station)
                                    <div class="font-medium text-slate-800">{{ $record->station->name }}</div>
                                    @if ($record->station->unique_identifier)
                                        <div class="text-[10px] text-slate-400 font-mono">{{ $record->station->unique_identifier }}</div>
                                    @endif
                                @elseif ($record->station_id)
                                    <span class="font-mono text-slate-500">Station #{{ $record->station_id }}</span>
                                @else
                                    <span class="text-slate-400 italic">Global / None</span>
                                @endif
                            </td>
                            <td class="py-3 px-4 align-top text-slate-700">
                                {{ $record->deleted_by_email ?? ($record->deleted_by_id ? 'User #' . $record->deleted_by_id : 'System') }}
                            </td>
                            <td class="py-3 px-4 align-top whitespace-nowrap">
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full border text-[11px] font-semibold {{ $modeClasses }}">
                                    {{ strtoupper($record->deletion_mode) }}
                                </span>
                                @if ($record->restored_at)
                                    <div class="text-[10px] text-emerald-700 font-medium mt-1">
                                        Restored {{ $record->restored_at->format('Y-m-d H:i') }}
                                    </div>
                                @endif
                            </td>
                            <td class="py-3 px-4 align-top text-slate-500 whitespace-nowrap">
                                {{ optional($record->created_at)->format('Y-m-d H:i:s') }}
                            </td>
                            <td class="py-3 px-4 align-top text-right whitespace-nowrap">
                                <div class="inline-flex items-center justify-end gap-2">
                                    <button type="button"
                                            data-inspect-record="{{ $record->id }}"
                                            class="text-blue-600 hover:underline font-medium cursor-pointer">
                                        Inspect JSON
                                    </button>

                                    @if ($isRestorable)
                                        <form method="POST"
                                              action="{{ route('admin.deleted-records.restore', $record) }}"
                                              class="inline"
                                              data-restore-form>
                                            @csrf
                                            <button type="submit"
                                                    class="px-2.5 py-1 rounded-md bg-emerald-600 hover:bg-emerald-700 text-white font-medium transition-colors cursor-pointer">
                                                Restore
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="py-10 px-4 text-center text-slate-400">
                                No deleted record snapshots match the current filters.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($records->hasPages())
            <div class="px-4 py-3 border-t border-slate-200 bg-slate-50">
                {{ $records->links() }}
            </div>
        @endif
    </div>
</div>

<!-- Snapshot JSON Modal -->
<div id="snapshotModal" class="hidden fixed inset-0 bg-slate-900/50 backdrop-blur-sm z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-xl max-w-3xl w-full max-h-[88vh] flex flex-col shadow-xl overflow-hidden">
        <div class="px-5 py-3.5 border-b border-slate-200 flex items-center justify-between shrink-0">
            <div>
                <h3 id="snapshotModalTitle" class="font-semibold text-sm text-slate-800">Deleted Record Snapshot</h3>
                <p id="snapshotModalMeta" class="text-[11px] text-slate-500 font-mono"></p>
            </div>
            <div class="flex items-center gap-2">
                <button type="button" id="copySnapshotBtn"
                        class="text-xs px-2.5 py-1 rounded-md border border-slate-300 text-slate-700 hover:bg-slate-50 cursor-pointer">
                    Copy JSON
                </button>
                <button type="button" id="closeSnapshotModal"
                        class="text-slate-400 hover:text-slate-700 text-xl leading-none cursor-pointer">&times;</button>
            </div>
        </div>
        <div class="p-5 min-h-0 flex-1 overflow-y-auto bg-slate-950">
            <pre id="snapshotJsonOutput" class="text-xs font-mono text-emerald-300 whitespace-pre-wrap break-words"></pre>
        </div>
    </div>
</div>

@php($snapshotPayload = $records->getCollection()->mapWithKeys(fn ($r) => [
    $r->id => [
        'title' => $r->model_label . ' — ' . ($r->record_key ?? ('#' . $r->id)),
        'meta'  => strtoupper($r->deletion_mode) . ' · ' . ($r->deleted_by_email ?? 'System') . ' · ' . optional($r->created_at)->toDateTimeString(),
        'data'  => $r->snapshot,
    ],
]))
@endsection

@push('scripts')
<script {!! $nonceAttr !!}>
const SNAPSHOT_MAP = @json($snapshotPayload);
const snapshotModal = document.getElementById('snapshotModal');
const snapshotModalTitle = document.getElementById('snapshotModalTitle');
const snapshotModalMeta = document.getElementById('snapshotModalMeta');
const snapshotJsonOutput = document.getElementById('snapshotJsonOutput');
const copySnapshotBtn = document.getElementById('copySnapshotBtn');

function closeSnapshotModal() {
    snapshotModal.classList.add('hidden');
}

document.addEventListener('click', event => {
    const inspectBtn = event.target.closest('[data-inspect-record]');
    if (inspectBtn) {
        const id = inspectBtn.dataset.inspectRecord;
        const entry = SNAPSHOT_MAP[id];
        if (!entry) return;

        snapshotModalTitle.textContent = entry.title;
        snapshotModalMeta.textContent = entry.meta;
        snapshotJsonOutput.textContent = JSON.stringify(entry.data ?? {}, null, 2);
        copySnapshotBtn.textContent = 'Copy JSON';
        snapshotModal.classList.remove('hidden');
    }
});

document.querySelectorAll('[data-restore-form]').forEach(form => {
    form.addEventListener('submit', event => {
        if (!confirm('Restore this deleted record back into its active table?')) {
            event.preventDefault();
        }
    });
});

copySnapshotBtn.addEventListener('click', async () => {
    try {
        await navigator.clipboard.writeText(snapshotJsonOutput.textContent || '');
        copySnapshotBtn.textContent = 'Copied';
    } catch {
        copySnapshotBtn.textContent = 'Copy failed';
    }
});

document.getElementById('closeSnapshotModal').addEventListener('click', closeSnapshotModal);
snapshotModal.addEventListener('click', event => {
    if (event.target === snapshotModal) closeSnapshotModal();
});
document.addEventListener('keydown', event => {
    if (event.key === 'Escape' && !snapshotModal.classList.contains('hidden')) {
        closeSnapshotModal();
    }
});
</script>
@endpush