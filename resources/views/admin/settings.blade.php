@extends('layouts.app')

@section('title', 'PickUp Hub | Station Security Controls')

@section('content')
<div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 py-8">

    <!-- PAGE HEADER -->
    <div class="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm mb-6 flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
        <div>
            <span class="bg-hub-50 text-hub-700 border border-hub-200 text-[10px] font-bold px-2.5 py-1 rounded-md uppercase tracking-wider">Security & Access</span>
            <h1 class="text-2xl font-bold text-slate-900 mt-1 flex items-center gap-2">
                <i class="fa-solid fa-shield-cat text-hub-600"></i> Station Security & Access Controls
            </h1>
            <p class="text-xs text-slate-500 mt-0.5">Configure operator permission restrictions and scanner behavior for selected station hubs.</p>
        </div>
        <div>
            <a href="{{ route('admin.dashboard') }}" class="bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-medium px-3.5 py-2 rounded-lg transition flex items-center gap-2">
                <i class="fa-solid fa-arrow-left"></i> Back to Dashboard
            </a>
        </div>
    </div>

    <!-- MAIN CONFIGURATION CARD -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 sm:p-8 space-y-6">
        
        <!-- Station Selector -->
        <div>
            <label class="block text-xs font-medium text-slate-700 uppercase tracking-wider mb-1.5">Select Station to Configure:</label>
            <select id="adminStationSelect" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-xs focus:ring-2 focus:ring-hub-500 bg-white">
                @foreach($stations as $station)
                    <option value="{{ $station->id }}">{{ $station->unique_identifier }}</option>
                @endforeach
            </select>
        </div>

        <!-- Toggle Option Box -->
        <div class="p-4 bg-slate-50 border border-slate-200 rounded-xl flex items-center justify-between gap-4">
            <div>
                <label for="adminDisableManual" class="text-xs font-bold text-slate-900 cursor-pointer select-none">Disable Manual Type-in for Normal Users</label>
                <p class="text-[11px] text-slate-500 mt-0.5">When enabled, regular scanning operators cannot use the keyboard tab to type in tracking codes manually, forcing strict barcode scanning.</p>
            </div>
            <label class="relative inline-flex items-center cursor-pointer flex-shrink-0">
                <input type="checkbox" id="adminDisableManual" class="sr-only peer">
                <div class="w-9 h-5 bg-slate-300 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:bg-hub-600"></div>
            </label>
        </div>

        <!-- Submit Button -->
        <button id="saveSettingsBtn" class="w-full sm:w-auto bg-hub-600 hover:bg-hub-700 text-white font-medium py-2.5 px-6 rounded-lg text-xs shadow-sm transition flex items-center justify-center gap-2">
            <i class="fa-solid fa-floppy-disk"></i>
            <span>Save Security Settings</span>
        </button>

    </div>
</div>

<script>
    const stationSelect = document.getElementById('adminStationSelect');
    const disableManualCheckbox = document.getElementById('adminDisableManual');
    const saveBtn = document.getElementById('saveSettingsBtn');

    async function loadSettings(stationId) {
        try {
            const res = await fetch(`/api/admin/stations/${stationId}/details`);
            if (res.ok) {
                const data = await res.json();
                disableManualCheckbox.checked = Boolean(data.station?.disable_manual);
            }
        } catch (e) {
            console.error('Error fetching station settings', e);
        }
    }

    stationSelect.addEventListener('change', (e) => loadSettings(e.target.value));
    
    // Load initial selection
    if (stationSelect.value) loadSettings(stationSelect.value);

    saveBtn.addEventListener('click', async () => {
        const stationId = stationSelect.value;
        const disableManual = disableManualCheckbox.checked;
        const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

        saveBtn.disabled = true;
        saveBtn.textContent = 'Saving Changes...';

        try {
            const res = await fetch(`/api/admin/stations/${stationId}/settings`, {
                method: 'PUT',
                headers: { 
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': token
                },
                body: JSON.stringify({ disable_manual: disableManual })
            });

            if (res.ok) {
                alert('Station security settings updated successfully!');
            } else {
                alert('Failed to update settings.');
            }
        } catch (e) {
            console.error('Save failed', e);
            alert('An error occurred while saving.');
        } finally {
            saveBtn.disabled = false;
            saveBtn.innerHTML = '<i class="fa-solid fa-floppy-disk"></i> <span>Save Security Settings</span>';
        }
    });
</script>
@endsection