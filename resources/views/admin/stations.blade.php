@extends('layouts.app')

@section('title', 'PickUp Hub | Station Management')

@section('content')
<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

    <!-- PAGE HEADER -->
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 bg-white p-6 rounded-2xl border border-slate-200 shadow-sm">
        <div>
            <span style="background-color: #eff6ff; color: #1d4ed8; border-color: #bfdbfe;" class="border text-[10px] font-bold px-2.5 py-1 rounded-md uppercase tracking-wider">Access Management</span>
            <h1 class="text-2xl font-bold text-slate-900 mt-1 flex items-center gap-2">
                <i class="fa-solid fa-building-shield" style="color: #2563eb;"></i> Station Management
            </h1>
            <p class="text-xs text-slate-500 mt-0.5">Manage station workspaces, accounts, operator permissions, and bulk security configurations.</p>
        </div>
        <div class="flex items-center gap-2.5">
            <button type="button" onclick="openModal('createStationModal')" style="background-color: #2563eb; color: #ffffff;" class="bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold px-4 py-2.5 rounded-lg shadow-sm transition flex items-center gap-2 cursor-pointer">
                <i class="fa-solid fa-plus"></i> Add New Station
            </button>
            <a href="{{ route('admin.dashboard') }}" class="bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-medium px-3.5 py-2.5 rounded-lg transition flex items-center gap-2">
                <i class="fa-solid fa-arrow-left"></i> Back to Dashboard
            </a>
        </div>
    </div>

    @if(session('success'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800" role="status">
            {{ session('success') }}
        </div>
    @endif

    @if(session('create_station_error'))
        <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-medium text-rose-800" role="alert">
            {{ session('create_station_error') }}
        </div>
    @endif

    <!-- BULK SELECTION ACTION BAR -->
    <div id="bulkActionBar" class="hidden bg-slate-900 text-white p-4 rounded-2xl shadow-lg border border-slate-800 flex flex-col sm:flex-row items-center justify-between gap-4 transition-all duration-200">
        <div class="flex items-center gap-3">
            <span style="background-color: #2563eb; color: #ffffff;" class="bg-blue-600 text-white font-bold text-xs px-2.5 py-1 rounded-lg" id="selectedCountBadge">0</span>
            <span class="text-xs font-medium text-slate-200">Stations selected for batch operations</span>
        </div>

        <div class="flex flex-wrap items-center gap-2.5 w-full sm:w-auto">
            <!-- Trigger Mass Edit Modal -->
            <button type="button" onclick="triggerMassEdit()" style="background-color: #2563eb; color: #ffffff;" class="flex-1 sm:flex-initial bg-blue-600 hover:bg-blue-700 text-white font-semibold text-xs px-4 py-2 rounded-lg transition flex items-center justify-center gap-1.5 shadow-sm cursor-pointer">
                <i class="fa-solid fa-sliders"></i> Mass Edit Selected
            </button>
            
            <!-- Quick Action: Disable Manual Input -->
            <button type="button" onclick="applyMassSetting(true)" class="flex-1 sm:flex-initial bg-amber-500 hover:bg-amber-600 text-slate-950 font-semibold text-xs px-3.5 py-2 rounded-lg transition flex items-center justify-center gap-1.5 cursor-pointer">
                <i class="fa-solid fa-keyboard"></i> Disable Manual Input
            </button>
            
            <!-- Quick Action: Enable Manual Input -->
            <button type="button" onclick="applyMassSetting(false)" class="flex-1 sm:flex-initial bg-emerald-600 hover:bg-emerald-500 text-white font-semibold text-xs px-3.5 py-2 rounded-lg transition flex items-center justify-center gap-1.5 cursor-pointer">
                <i class="fa-solid fa-barcode"></i> Allow Manual Input
            </button>

            <!-- Deselect All Button -->
            <button type="button" onclick="clearAllSelections()" class="text-xs text-slate-400 hover:text-white px-2.5 py-2 cursor-pointer">
                Clear Selection
            </button>
        </div>
    </div>

    <div id="securityAlert" class="hidden rounded-xl p-3 text-xs mb-4"></div>

    <!-- STATIONS TABLE CARD -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden flex flex-col">
        <div class="overflow-x-auto flex-1">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 text-slate-600 font-semibold uppercase tracking-wider border-b border-slate-200">
                    <tr>
                        <th class="p-4 pl-6 w-10">
                            <input type="checkbox" id="selectAllCheckbox" class="w-4 h-4 text-blue-600 border-slate-300 rounded focus:ring-blue-500 cursor-pointer">
                        </th>
                        <th class="p-4">#</th>
                        <th class="p-4">Station Identifier</th>
                        <th class="p-4">Name</th>
                        <th class="p-4">Email</th>
                        <th class="p-4">Role</th>
                        <th class="p-4">Manual Entry</th>
                        <th class="p-4">Master Items</th>
                        <th class="p-4">Scan Logs</th>
                        <th class="p-4 pr-6 text-end">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-slate-700">
                    @forelse($stations as $station)
                    <tr class="hover:bg-slate-50 transition station-row" data-station-id="{{ $station->id }}">
                        <td class="p-4 pl-6">
                            <input type="checkbox" class="station-checkbox w-4 h-4 text-blue-600 border-slate-300 rounded focus:ring-blue-500 cursor-pointer" value="{{ $station->id }}">
                        </td>
                        <td class="p-4 font-mono text-slate-400">#{{ $station->id }}</td>
                        <td class="p-4 font-mono font-bold text-slate-900">{{ $station->unique_identifier }}</td>
                        <td class="p-4 font-semibold text-slate-900">{{ $station->name }}</td>
                        <td class="p-4 text-slate-500">{{ $station->email }}</td>
                        <td class="p-4">
                            @if($station->role === 'superadmin')
                                <span class="bg-purple-50 text-purple-700 border border-purple-200 text-[10px] font-semibold px-2.5 py-1 rounded-full uppercase tracking-wider">Superadmin</span>
                            @elseif($station->role === 'admin')
                                <span class="bg-blue-50 text-blue-700 border border-blue-200 text-[10px] font-semibold px-2.5 py-1 rounded-full uppercase tracking-wider">Admin</span>
                            @else
                                <span class="bg-slate-100 text-slate-600 border border-slate-200 text-[10px] font-semibold px-2.5 py-1 rounded-full uppercase tracking-wider">User</span>
                            @endif
                        </td>
                        <td class="p-4">
                            @if($station->disable_manual)
                                <span class="bg-amber-50 text-amber-800 border border-amber-200 text-[10px] font-semibold px-2 py-0.5 rounded-full">Disabled</span>
                            @else
                                <span class="bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10px] font-semibold px-2 py-0.5 rounded-full">Allowed</span>
                            @endif
                        </td>
                        <td class="p-4">
                            <span class="bg-slate-100 text-slate-700 px-2 py-0.5 rounded font-mono">{{ $station->master_lists_count }}</span>
                        </td>
                        <td class="p-4">
                            <span class="bg-slate-100 text-slate-700 px-2 py-0.5 rounded font-mono">{{ $station->scan_logs_count }}</span>
                        </td>
                        <td class="p-4 pr-6 text-end space-x-1">
                            <!-- Edit Modal Trigger -->
                            <button type="button" onclick="openModal('editStationModal{{ $station->id }}')" class="bg-slate-100 hover:bg-slate-200 text-slate-700 font-medium py-1.5 px-3 rounded-lg border border-slate-200 transition text-xs inline-flex items-center gap-1">
                                <i class="fa-solid fa-pen text-[10px]"></i> Edit
                            </button>
                            
                            <!-- Delete Form -->
                            <form action="{{ route('admin.stations.destroy', $station->id) }}" method="POST" class="inline-block" onsubmit="return confirm('Are you sure you want to delete this station?');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="bg-rose-50 hover:bg-rose-600 text-rose-700 hover:text-white font-medium py-1.5 px-3 rounded-lg border border-rose-200 transition text-xs inline-flex items-center gap-1">
                                    <i class="fa-solid fa-trash-can text-[10px]"></i> Delete
                                </button>
                            </form>
                        </td>
                    </tr>

                    <!-- Edit Modal (Tailwind Modal) -->
                    <div id="editStationModal{{ $station->id }}" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm">
                        <div class="bg-white rounded-2xl max-w-lg w-full shadow-2xl border border-slate-100 overflow-hidden text-left">
                            <div class="bg-slate-900 text-white p-5 flex justify-between items-center">
                                <h3 class="text-sm font-bold flex items-center gap-2">
                                    <i class="fa-solid fa-pen-to-square text-blue-400"></i> Edit Station Workspace
                                </h3>
                                <button type="button" onclick="closeModal('editStationModal{{ $station->id }}')" class="text-slate-400 hover:text-white">
                                    <i class="fa-solid fa-xmark text-base"></i>
                                </button>
                            </div>

                            <form action="{{ route('admin.stations.update', $station->id) }}" method="POST" class="p-6 space-y-4">
                                @csrf
                                @method('PUT')
                                
                                <div>
                                    <label class="block text-xs font-medium text-slate-700 uppercase tracking-wider mb-1">Station Identifier</label>
                                    <input type="text" name="unique_identifier" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-xs focus:ring-2 focus:ring-blue-500 bg-white" value="{{ $station->unique_identifier }}" required>
                                </div>
                                <div>
                                    <label class="block text-xs font-medium text-slate-700 uppercase tracking-wider mb-1">Station Name</label>
                                    <input type="text" name="name" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-xs focus:ring-2 focus:ring-blue-500 bg-white" value="{{ $station->name }}" required>
                                </div>
                                <div>
                                    <label class="block text-xs font-medium text-slate-700 uppercase tracking-wider mb-1">Email</label>
                                    <input type="email" name="email" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-xs focus:ring-2 focus:ring-blue-500 bg-white" value="{{ $station->email }}" required>
                                </div>
                                <div>
                                    <label class="block text-xs font-medium text-slate-700 uppercase tracking-wider mb-1">New Password (leave blank to keep current)</label>
                                    <input type="password" name="password" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-xs focus:ring-2 focus:ring-blue-500 bg-white" placeholder="••••••••">
                                </div>
                                <div>
                                    <label class="block text-xs font-medium text-slate-700 uppercase tracking-wider mb-1">Role</label>
                                    <select name="role" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-xs focus:ring-2 focus:ring-blue-500 bg-white" required>
                                        <option value="user" {{ $station->role === 'user' ? 'selected' : '' }}>User</option>
                                        <option value="admin" {{ $station->role === 'admin' ? 'selected' : '' }}>Admin</option>
                                        <option value="superadmin" {{ $station->role === 'superadmin' ? 'selected' : '' }}>Superadmin</option>
                                    </select>
                                </div>

                                <div class="flex gap-3 pt-2">
                                    <button type="button" onclick="closeModal('editStationModal{{ $station->id }}')" class="flex-1 bg-slate-100 hover:bg-slate-200 text-slate-700 font-medium py-2.5 rounded-lg text-xs transition">Cancel</button>
                                    <button type="submit" style="background-color: #2563eb; color: #ffffff;" class="flex-1 bg-blue-600 hover:bg-blue-700 text-white font-semibold py-2.5 rounded-lg text-xs shadow-sm transition">Update Station</button>
                                </div>
                            </form>
                        </div>
                    </div>
                    @empty
                    <tr>
                        <td colspan="10" class="p-12 text-center text-slate-400 italic">
                            No stations created yet.
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

</div>

<!-- MASS EDIT STATIONS MODAL -->
<div id="massEditModal" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm">
    <div class="bg-white rounded-2xl max-w-lg w-full shadow-2xl border border-slate-100 overflow-hidden text-left">
        <div class="bg-slate-900 text-white p-5 flex justify-between items-center">
            <div>
                <h3 class="text-sm font-bold flex items-center gap-2">
                    <i class="fa-solid fa-sliders text-blue-400"></i> Mass Edit Selected Stations
                </h3>
                <p class="text-[11px] text-slate-400 mt-0.5">Updating <span id="massEditCount" class="font-bold text-blue-300">0</span> stations simultaneously</p>
            </div>
            <button type="button" onclick="closeModal('massEditModal')" class="text-slate-400 hover:text-white">
                <i class="fa-solid fa-xmark text-base"></i>
            </button>
        </div>

        <div class="p-6 space-y-4">
            <div>
                <label class="block text-xs font-medium text-slate-700 uppercase tracking-wider mb-1">Assign Mass Role</label>
                <select id="massRole" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-xs focus:ring-2 focus:ring-blue-500 bg-white">
                    <option value="" selected>-- Leave Unchanged --</option>
                    <option value="user">User</option>
                    <option value="admin">Admin</option>
                    <option value="superadmin">Superadmin</option>
                </select>
            </div>

            <div>
                <label class="block text-xs font-medium text-slate-700 uppercase tracking-wider mb-1">Barcode Scanner Restriction</label>
                <select id="massDisableManual" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-xs focus:ring-2 focus:ring-blue-500 bg-white">
                    <option value="" selected>-- Leave Unchanged --</option>
                    <option value="1">Disable Manual Type-In (Enforce Physical Barcode Reader)</option>
                    <option value="0">Allow Manual Type-In</option>
                </select>
            </div>

            <div class="flex gap-3 pt-3">
                <button type="button" onclick="closeModal('massEditModal')" class="flex-1 bg-slate-100 hover:bg-slate-200 text-slate-700 font-medium py-2.5 rounded-lg text-xs transition">
                    Cancel
                </button>
                <button type="button" id="submitMassEditBtn" onclick="submitMassEdit()" style="background-color: #2563eb; color: #ffffff;" class="flex-1 bg-blue-600 hover:bg-blue-700 text-white font-semibold py-2.5 rounded-lg text-xs shadow-sm transition flex items-center justify-center gap-2">
                    <i class="fa-solid fa-floppy-disk"></i>
                    <span>Apply Batch Updates</span>
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Create Modal (Tailwind Modal) -->
<div id="createStationModal" class="fixed inset-0 z-50 items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm {{ $errors->createStation->any() ? 'flex' : 'hidden' }}">
    <div class="bg-white rounded-2xl max-w-lg w-full shadow-2xl border border-slate-100 overflow-hidden text-left">
        <div class="bg-slate-900 text-white p-5 flex justify-between items-center">
            <h3 class="text-sm font-bold flex items-center gap-2">
                <i class="fa-solid fa-circle-plus text-blue-400"></i> Create Station Account
            </h3>
            <button type="button" onclick="closeModal('createStationModal')" class="text-slate-400 hover:text-white">
                <i class="fa-solid fa-xmark text-base"></i>
            </button>
        </div>

        <form action="{{ route('admin.stations.store') }}" method="POST" class="p-6 space-y-4">
            @csrf
            @if($errors->createStation->any())
                <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800" role="alert">
                    <p class="font-semibold">Station was not created. Correct the following fields and try again:</p>
                    <ul class="mt-2 list-disc space-y-1 pl-5">
                        @foreach($errors->createStation->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
            <div>
                <label class="block text-xs font-medium text-slate-700 uppercase tracking-wider mb-1">Unique Identifier</label>
                <input type="text" name="unique_identifier" value="{{ old('unique_identifier') }}" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-xs focus:ring-2 focus:ring-blue-500 bg-white" placeholder="KE-3PL-Flexcom Cheptiret-Station" required>
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-700 uppercase tracking-wider mb-1">Station Name</label>
                <input type="text" name="name" value="{{ old('name') }}" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-xs focus:ring-2 focus:ring-blue-500 bg-white" placeholder="Cheptiret Station" required>
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-700 uppercase tracking-wider mb-1">Email</label>
                <input type="email" name="email" value="{{ old('email') }}" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-xs focus:ring-2 focus:ring-blue-500 bg-white" placeholder="cheptiret@station.com" required>
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-700 uppercase tracking-wider mb-1">Password</label>
                <input type="password" name="password" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-xs focus:ring-2 focus:ring-blue-500 bg-white" placeholder="••••••••" required>
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-700 uppercase tracking-wider mb-1">Role</label>
                <select name="role" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-xs focus:ring-2 focus:ring-blue-500 bg-white" required>
                    <option value="admin" @selected(old('role', 'user') === 'admin')>Admin</option>
                    <option value="user" @selected(old('role', 'user') === 'user')>User</option>
                    <option value="superadmin" @selected(old('role', 'user') === 'superadmin')>Superadmin</option>
                </select>
            </div>

            <div class="flex gap-3 pt-2">
                <button type="button" onclick="closeModal('createStationModal')" class="flex-1 bg-slate-100 hover:bg-slate-200 text-slate-700 font-medium py-2.5 rounded-lg text-xs transition">Cancel</button>
                <button type="submit" style="background-color: #2563eb; color: #ffffff;" class="flex-1 bg-blue-600 hover:bg-blue-700 text-white font-semibold py-2.5 rounded-lg text-xs shadow-sm transition">Save Station</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Control & Bulk Selection Script -->
<script>
    function openModal(modalId) {
        const modal = document.getElementById(modalId);
        modal.classList.remove('hidden');
        modal.classList.add('flex');
    }
    function closeModal(modalId) {
        const modal = document.getElementById(modalId);
        modal.classList.remove('flex');
        modal.classList.add('hidden');
    }

    document.addEventListener('DOMContentLoaded', () => {
        const selectAllCheckbox = document.getElementById('selectAllCheckbox');
        const stationCheckboxes = document.querySelectorAll('.station-checkbox');
        const bulkActionBar = document.getElementById('bulkActionBar');
        const selectedCountBadge = document.getElementById('selectedCountBadge');
        const securityAlert = document.getElementById('securityAlert');

        function updateBulkBar() {
            const selected = document.querySelectorAll('.station-checkbox:checked');
            const count = selected.length;
            
            if (count > 0) {
                selectedCountBadge.textContent = count;
                bulkActionBar.classList.remove('hidden');
            } else {
                bulkActionBar.classList.add('hidden');
            }
        }

        selectAllCheckbox.addEventListener('change', (e) => {
            const isChecked = e.target.checked;
            stationCheckboxes.forEach(cb => {
                cb.checked = isChecked;
            });
            updateBulkBar();
        });

        stationCheckboxes.forEach(cb => {
            cb.addEventListener('change', () => {
                const total = stationCheckboxes.length;
                const checked = document.querySelectorAll('.station-checkbox:checked').length;
                selectAllCheckbox.checked = (total === checked);
                updateBulkBar();
            });
        });

        window.clearAllSelections = function() {
            selectAllCheckbox.checked = false;
            stationCheckboxes.forEach(cb => cb.checked = false);
            updateBulkBar();
        };

        window.showSecurityAlert = function(message, type = 'success') {
            securityAlert.className = type === 'success' 
                ? 'rounded-xl p-3 text-xs mb-4 bg-emerald-50 border border-emerald-200 text-emerald-800 flex items-center gap-2'
                : 'rounded-xl p-3 text-xs mb-4 bg-red-50 border border-red-200 text-red-800 flex items-center gap-2';
            securityAlert.innerHTML = `<i class="fa-solid fa-circle-${type === 'success' ? 'check' : 'exclamation'} text-sm"></i> <span>${message}</span>`;
            securityAlert.classList.remove('hidden');
            setTimeout(() => securityAlert.classList.add('hidden'), 4000);
        };

        window.triggerMassEdit = function() {
            const selectedBoxes = document.querySelectorAll('.station-checkbox:checked');
            if (selectedBoxes.length === 0) {
                alert('Please select at least one station to edit.');
                return;
            }
            document.getElementById('massEditCount').textContent = selectedBoxes.length;
            document.getElementById('massRole').value = "";
            document.getElementById('massDisableManual').value = "";
            openModal('massEditModal');
        };

        window.submitMassEdit = async function() {
            const selectedBoxes = document.querySelectorAll('.station-checkbox:checked');
            const stationIds = Array.from(selectedBoxes).map(cb => cb.value);
            
            const role = document.getElementById('massRole').value;
            const disableManual = document.getElementById('massDisableManual').value;

            if (!role && disableManual === '') {
                alert('Please select at least one field to change.');
                return;
            }

            const payload = { station_ids: stationIds };
            if (role) payload.role = role;
            if (disableManual !== '') payload.disable_manual = (disableManual === '1');

            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            const btn = document.getElementById('submitMassEditBtn');
            btn.disabled = true;
            btn.textContent = 'Applying...';

            try {
                const res = await fetch(`/api/admin/stations/bulk-update`, {
                    method: 'PUT',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken
                    },
                    body: JSON.stringify(payload)
                });

                if (res.ok) {
                    const data = await res.json();
                    showSecurityAlert(data.message || 'Mass configuration updated successfully!', 'success');
                    closeModal('massEditModal');
                    setTimeout(() => window.location.reload(), 1000);
                } else {
                    throw new Error('Update failed');
                }
            } catch (e) {
                showSecurityAlert('Failed to apply mass updates.', 'danger');
            } finally {
                btn.disabled = false;
                btn.innerHTML = '<i class="fa-solid fa-floppy-disk"></i> <span>Apply Batch Updates</span>';
            }
        };

        window.applyMassSetting = async function(disableManual) {
            const selectedBoxes = document.querySelectorAll('.station-checkbox:checked');
            if (selectedBoxes.length === 0) return;

            const stationIds = Array.from(selectedBoxes).map(cb => cb.value);
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

            try {
                const res = await fetch(`/api/admin/stations/settings`, {
                    method: 'PUT',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken
                    },
                    body: JSON.stringify({ station_ids: stationIds, disable_manual: disableManual })
                });

                if (res.ok) {
                    const data = await res.json();
                    showSecurityAlert(data.message || 'Mass configuration updated successfully!', 'success');
                    setTimeout(() => window.location.reload(), 1200);
                } else {
                    throw new Error('Failed response from server');
                }
            } catch (e) {
                showSecurityAlert('Failed to dispatch bulk security settings to server.', 'danger');
            }
        };
    });
</script>
@endsection