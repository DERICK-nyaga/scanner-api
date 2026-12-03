@extends('layouts.app')

@section('title', 'PickUp Hub | Reverse Logistics & Returns')

@section('content')
<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

    <!-- PAGE HEADER -->
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 bg-white p-6 rounded-2xl border border-slate-200 shadow-sm">
        <div>
            <span class="bg-rose-50 text-rose-700 border border-rose-200 text-[10px] font-bold px-2.5 py-1 rounded-md uppercase tracking-wider">Reverse Logistics</span>
            <h1 class="text-2xl font-bold text-slate-900 mt-1 flex items-center gap-2">
                <i class="fa-solid fa-rotate-left text-rose-600"></i> Jumia Returned Packages & OTP Handover
            </h1>
            <p class="text-xs text-slate-500 mt-0.5">Select scanned return packages, then send the tracking list and total count to a manager by phone or email.</p>
        </div>
        <div>
            <a href="{{ route('dashboard.index') }}" class="bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-medium px-3.5 py-2 rounded-lg transition flex items-center gap-2">
                <i class="fa-solid fa-arrow-left"></i> Back to Dashboard
            </a>
        </div>
    </div>

    <div id="return-send-alert" class="hidden rounded-xl border px-4 py-3 text-sm font-medium" role="status"></div>

    <!-- MAIN DATA TABLE CARD -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="p-6 border-b border-slate-100 flex flex-col sm:flex-row sm:justify-between sm:items-center gap-3">
            <h3 class="text-base font-bold text-slate-900 flex items-center gap-2">
                <i class="fa-solid fa-boxes-packing text-indigo-600"></i> Scanned Return Packages
            </h3>
            <div class="flex flex-wrap items-center gap-3">
                <label class="inline-flex items-center gap-2 text-xs font-medium text-slate-600">
                    <input type="checkbox" id="select-all-return-packages" class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                    Select all pending
                </label>
                <span class="bg-rose-50 text-rose-700 text-xs font-semibold px-2.5 py-1 rounded-full border border-rose-200">
                    {{ $returns->count() }} Total Packages
                </span>
                <button type="button" id="verify-selected-returns" disabled class="rounded-xl bg-indigo-600 px-4 py-2 text-xs font-semibold text-white transition enabled:hover:bg-indigo-500 disabled:cursor-not-allowed disabled:opacity-50">
                    Verify &amp; Send Selected (<span id="selected-return-count">0</span>)
                </button>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 text-slate-600 font-semibold uppercase tracking-wider border-b border-slate-200">
                    <tr>
                        <th class="p-4">Select</th>
                        <th class="p-4">Tracking #</th>
                        <th class="p-4">Return Date (EAT)</th>
                        <th class="p-4">Reason</th>
                        <th class="p-4">Status</th>
                        <th class="p-4">Agent Pickup Details</th>
                        <th class="p-4">Report Sent To</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-slate-700">
                    @forelse($returns as $ret)
                    <tr class="hover:bg-slate-50 transition">
                        <td class="p-4">
                            @if($ret->report_sent_at)
                                <input type="checkbox" class="return-package-checkbox rounded border-slate-300 text-indigo-600 focus:ring-indigo-500" checked disabled aria-label="{{ $ret->tracking_number }} report already sent">
                                <span class="block mt-1 text-[10px] font-semibold uppercase text-emerald-700">Sent</span>
                            @elseif($ret->status !== 'Returned to Jumia Network')
                                <input type="checkbox" class="return-package-checkbox rounded border-slate-300 text-indigo-600 focus:ring-indigo-500" value="{{ $ret->id }}" aria-label="Select {{ $ret->tracking_number }}">
                            @else
                                <span class="text-[10px] font-semibold uppercase text-slate-400">Done</span>
                            @endif
                        </td>
                        <td class="p-4 font-mono font-bold text-slate-900">{{ $ret->tracking_number }}</td>
                        <td class="p-4 text-slate-500 font-mono">
                            @if($ret->return_date)
                                {{ \Carbon\Carbon::parse($ret->return_date)->timezone('Africa/Nairobi')->format('Y-m-d H:i:s') }}
                            @else
                                —
                            @endif
                        </td>
                        <td class="p-4 text-slate-600">{{ $ret->reason ?? '—' }}</td>
                        <td class="p-4">
                            <span class="bg-amber-50 text-amber-800 border border-amber-200 text-[10px] font-semibold px-2.5 py-1 rounded-full">
                                {{ $ret->status }}
                            </span>
                        </td>
                        <td class="p-4">
                            @if($ret->pickup)
                                <div class="font-medium text-slate-800" data-agent-name>{{ $ret->pickup->agent_name }}</div>
                                <div class="text-[11px] text-slate-400 font-mono" data-agent-phone>{{ $ret->pickup->agent_phone }}</div>
                                @if($ret->pickup->otp_verified)
                                    <span class="mt-1 inline-block text-[10px] font-semibold uppercase text-slate-500">Handover verified · locked</span>
                                @else
                                    <button type="button"
                                            class="mt-2 rounded-lg border border-indigo-200 bg-indigo-50 px-2.5 py-1.5 text-[10px] font-semibold text-indigo-700 hover:bg-indigo-100"
                                            data-edit-return-pickup
                                            data-pickup-id="{{ $ret->pickup->id }}"
                                            data-agent-name-value="{{ $ret->pickup->agent_name }}"
                                            data-agent-phone-value="{{ $ret->pickup->agent_phone }}"
                                            data-agent-id-details-value="{{ $ret->pickup->agent_id_details }}">
                                        Edit pickup details
                                    </button>
                                @endif
                            @else
                                <span class="text-slate-400 italic">Pending Handover Assignment</span>
                                <button type="button"
                                        class="mt-2 block rounded-lg border border-indigo-200 bg-indigo-50 px-2.5 py-1.5 text-[10px] font-semibold text-indigo-700 hover:bg-indigo-100"
                                        data-create-return-pickup
                                        data-returned-package-id="{{ $ret->id }}">
                                    Assign pickup details
                                </button>
                            @endif
                        </td>
                        <td class="p-4" data-report-recipient-cell>
                            @if($ret->report_sent_at)
                                <div class="font-medium text-slate-800">{{ $ret->report_recipient }}</div>
                                <div class="text-[11px] text-slate-500">{{ ucfirst($ret->report_channel) }} · {{ $ret->report_sent_at->timezone('Africa/Nairobi')->format('Y-m-d H:i') }}</div>
                            @else
                                <span class="text-slate-400 italic">Not sent</span>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="7" class="p-12 text-center text-slate-400 italic">
                            No scanned return packages are available for this station.
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

</div>

<div id="return-contact-modal" class="hidden fixed inset-0 z-50 items-center justify-center bg-slate-950/60 p-4 backdrop-blur-sm" role="dialog" aria-modal="true" aria-labelledby="return-contact-title">
    <div class="w-full max-w-lg overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl">
        <div class="flex items-start justify-between gap-4 border-b border-slate-100 p-5">
            <div>
                <h2 id="return-contact-title" class="text-base font-bold text-slate-900">Send selected package list</h2>
                <p class="mt-1 text-xs text-slate-500">The manager will receive the selected tracking numbers and total count.</p>
            </div>
            <button type="button" id="close-return-contact" class="rounded-lg px-2 py-1 text-slate-500 hover:bg-slate-100" aria-label="Close">&times;</button>
        </div>
        <form id="return-contact-form" class="space-y-4 p-5">
            <p class="rounded-xl bg-indigo-50 px-3 py-2 text-sm font-semibold text-indigo-800">Selected packages: <span id="modal-return-count">0</span></p>
            <div>
                <label for="return-manager-contact" class="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-slate-700">Manager phone or email</label>
                <input id="return-manager-contact" name="contact" type="text" required maxlength="255" autocomplete="email" placeholder="e.g. manager@station.com or +254712345678" class="w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm text-slate-900 placeholder:text-slate-400 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-200">
            </div>
            <div id="return-contact-error" class="hidden rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-800" role="alert"></div>
            <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                <button type="button" id="cancel-return-contact" class="rounded-xl bg-slate-100 px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-200">Cancel</button>
                <button type="submit" id="send-return-contact" class="rounded-xl bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-indigo-500 disabled:cursor-wait disabled:opacity-60">Send Package List</button>
            </div>
        </form>
    </div>
</div>

<div id="return-pickup-edit-modal" class="hidden fixed inset-0 z-50 items-center justify-center bg-slate-950/60 p-4 backdrop-blur-sm" role="dialog" aria-modal="true" aria-labelledby="return-pickup-edit-title">
    <div class="w-full max-w-lg overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl">
        <div class="flex items-start justify-between gap-4 border-b border-slate-100 p-5">
            <div>
                <h2 id="return-pickup-edit-title" class="text-base font-bold text-slate-900">Edit pickup details</h2>
                <p class="mt-1 text-xs text-slate-500">Details can only be changed before the handover OTP is verified. Changing the phone number issues a replacement OTP.</p>
            </div>
            <button type="button" id="close-return-pickup-edit" class="rounded-lg px-2 py-1 text-slate-500 hover:bg-slate-100" aria-label="Close">&times;</button>
        </div>
        <form id="return-pickup-edit-form" class="space-y-4 p-5">
            <input type="hidden" id="return-pickup-edit-id">
            <div>
                <label for="return-pickup-agent-name" class="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-slate-700">Agent name</label>
                <input id="return-pickup-agent-name" name="agent_name" type="text" required maxlength="255" class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-200">
            </div>
            <div>
                <label for="return-pickup-agent-phone" class="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-slate-700">Agent phone</label>
                <input id="return-pickup-agent-phone" name="agent_phone" type="tel" required maxlength="50" class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-200">
            </div>
            <div>
                <label for="return-pickup-agent-id" class="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-slate-700">Agent ID details</label>
                <input id="return-pickup-agent-id" name="agent_id_details" type="text" required maxlength="255" class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-200">
            </div>
            <div id="return-pickup-edit-error" class="hidden rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-800" role="alert"></div>
            <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                <button type="button" id="cancel-return-pickup-edit" class="rounded-xl bg-slate-100 px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-200">Cancel</button>
                <button type="submit" id="save-return-pickup-edit" class="rounded-xl bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-indigo-500 disabled:cursor-wait disabled:opacity-60">Save pickup details</button>
            </div>
        </form>
    </div>
</div>

<script>
(() => {
    const checkboxes = [...document.querySelectorAll('.return-package-checkbox:not(:disabled)')];
    const selectAll = document.getElementById('select-all-return-packages');
    const openButton = document.getElementById('verify-selected-returns');
    const selectedCount = document.getElementById('selected-return-count');
    const modalCount = document.getElementById('modal-return-count');
    const modal = document.getElementById('return-contact-modal');
    const form = document.getElementById('return-contact-form');
    const contactInput = document.getElementById('return-manager-contact');
    const sendButton = document.getElementById('send-return-contact');
    const errorBox = document.getElementById('return-contact-error');
    const alertBox = document.getElementById('return-send-alert');
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const sendUrl = @json(route('api.operations.returns.send-contact'));
    const pickupEditModal = document.getElementById('return-pickup-edit-modal');
    const pickupEditForm = document.getElementById('return-pickup-edit-form');
    const pickupEditId = document.getElementById('return-pickup-edit-id');
    const pickupEditError = document.getElementById('return-pickup-edit-error');
    const savePickupEditButton = document.getElementById('save-return-pickup-edit');
    const pickupEditTitle = document.getElementById('return-pickup-edit-title');
    const updatePickupUrlTemplate = @json(route('api.operations.returns.update-pickup', ['pickupId' => '__PICKUP_ID__']));
    const createPickupUrlTemplate = @json(route('api.operations.returns.pickup', ['returnedPackageId' => '__RETURNED_PACKAGE_ID__']));
    let activePickupButton = null;

    function selectedPackageIds() {
        return checkboxes.filter((checkbox) => !checkbox.disabled && checkbox.checked).map((checkbox) => checkbox.value);
    }

    function updateSelection() {
        const pendingCheckboxes = checkboxes.filter((checkbox) => !checkbox.disabled);
        const count = selectedPackageIds().length;
        selectedCount.textContent = String(count);
        openButton.disabled = count === 0;
        if (selectAll) {
            selectAll.checked = pendingCheckboxes.length > 0 && count === pendingCheckboxes.length;
            selectAll.indeterminate = count > 0 && count < pendingCheckboxes.length;
            selectAll.disabled = pendingCheckboxes.length === 0;
        }
    }

    function closeModal() {
        modal.classList.remove('flex');
        modal.classList.add('hidden');
    }

    function closePickupEditModal() {
        pickupEditModal.classList.remove('flex');
        pickupEditModal.classList.add('hidden');
    }

    selectAll?.addEventListener('change', () => {
        checkboxes.forEach((checkbox) => { checkbox.checked = selectAll.checked; });
        updateSelection();
    });
    checkboxes.forEach((checkbox) => checkbox.addEventListener('change', updateSelection));

    openButton?.addEventListener('click', () => {
        const count = selectedPackageIds().length;
        if (count === 0) return;
        modalCount.textContent = String(count);
        errorBox.classList.add('hidden');
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        contactInput.focus();
    });

    document.getElementById('close-return-contact')?.addEventListener('click', closeModal);
    document.getElementById('cancel-return-contact')?.addEventListener('click', closeModal);
    document.getElementById('close-return-pickup-edit')?.addEventListener('click', closePickupEditModal);
    document.getElementById('cancel-return-pickup-edit')?.addEventListener('click', closePickupEditModal);

    document.addEventListener('click', (event) => {
        const button = event.target.closest('[data-edit-return-pickup], [data-create-return-pickup]');
        if (!button) return;

        activePickupButton = button;
        const isEditing = button.hasAttribute('data-edit-return-pickup');
        pickupEditForm.dataset.mode = isEditing ? 'edit' : 'create';
        pickupEditId.value = isEditing ? button.dataset.pickupId : '';
        pickupEditTitle.textContent = isEditing ? 'Edit pickup details' : 'Assign pickup details';
        savePickupEditButton.textContent = isEditing ? 'Save pickup details' : 'Assign agent and send OTP';
        document.getElementById('return-pickup-agent-name').value = button.dataset.agentNameValue || '';
        document.getElementById('return-pickup-agent-phone').value = button.dataset.agentPhoneValue || '';
        document.getElementById('return-pickup-agent-id').value = button.dataset.agentIdDetailsValue || '';
        pickupEditError.classList.add('hidden');
        pickupEditModal.classList.remove('hidden');
        pickupEditModal.classList.add('flex');
        document.getElementById('return-pickup-agent-name').focus();
    });

    pickupEditForm?.addEventListener('submit', async (event) => {
        event.preventDefault();
        savePickupEditButton.disabled = true;
        savePickupEditButton.textContent = 'Saving...';
        pickupEditError.classList.add('hidden');

        try {
            const isEditing = pickupEditForm.dataset.mode === 'edit';
            const endpoint = isEditing
                ? updatePickupUrlTemplate.replace('__PICKUP_ID__', encodeURIComponent(pickupEditId.value))
                : createPickupUrlTemplate.replace('__RETURNED_PACKAGE_ID__', encodeURIComponent(activePickupButton.dataset.returnedPackageId));
            const response = await fetch(endpoint, {
                method: isEditing ? 'PATCH' : 'POST',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    ...(csrfToken ? { 'X-CSRF-TOKEN': csrfToken } : {}),
                },
                body: JSON.stringify({
                    agent_name: document.getElementById('return-pickup-agent-name').value.trim(),
                    agent_phone: document.getElementById('return-pickup-agent-phone').value.trim(),
                    agent_id_details: document.getElementById('return-pickup-agent-id').value.trim(),
                }),
            });
            const result = await response.json();
            if (!response.ok) {
                const validationError = result.errors ? Object.values(result.errors).flat()[0] : null;
                throw new Error(validationError || result.message || 'Pickup details could not be updated.');
            }

            const editButton = isEditing ? activePickupButton : null;
            const pickupCell = activePickupButton?.closest('td');
            if (pickupCell) {
                if (!isEditing) {
                    pickupCell.replaceChildren();
                    const agentName = document.createElement('div');
                    agentName.className = 'font-medium text-slate-800';
                    agentName.dataset.agentName = '';
                    const agentPhone = document.createElement('div');
                    agentPhone.className = 'text-[11px] text-slate-400 font-mono';
                    agentPhone.dataset.agentPhone = '';
                    const newEditButton = document.createElement('button');
                    newEditButton.type = 'button';
                    newEditButton.className = 'mt-2 rounded-lg border border-indigo-200 bg-indigo-50 px-2.5 py-1.5 text-[10px] font-semibold text-indigo-700 hover:bg-indigo-100';
                    newEditButton.dataset.editReturnPickup = '';
                    newEditButton.dataset.pickupId = result.pickup_id;
                    pickupCell.append(agentName, agentPhone, newEditButton);
                    activePickupButton = newEditButton;
                }
                pickupCell.querySelector('[data-agent-name]').textContent = result.pickup.agent_name;
                pickupCell.querySelector('[data-agent-phone]').textContent = result.pickup.agent_phone;
                activePickupButton.dataset.agentNameValue = result.pickup.agent_name;
                activePickupButton.dataset.agentPhoneValue = result.pickup.agent_phone;
                activePickupButton.dataset.agentIdDetailsValue = result.pickup.agent_id_details;
                activePickupButton.textContent = 'Edit pickup details';
            }

            alertBox.className = 'rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800';
            alertBox.textContent = result.message;
            alertBox.classList.remove('hidden');
            closePickupEditModal();
        } catch (error) {
            pickupEditError.textContent = error.message || 'A network error prevented updating the pickup details.';
            pickupEditError.classList.remove('hidden');
        } finally {
            savePickupEditButton.disabled = false;
            savePickupEditButton.textContent = pickupEditForm.dataset.mode === 'create' ? 'Assign agent and send OTP' : 'Save pickup details';
        }
    });

    form?.addEventListener('submit', async (event) => {
        event.preventDefault();
        sendButton.disabled = true;
        sendButton.textContent = 'Sending...';
        errorBox.classList.add('hidden');

        try {
            const sentPackageIds = selectedPackageIds();
            const response = await fetch(sendUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    ...(csrfToken ? { 'X-CSRF-TOKEN': csrfToken } : {}),
                },
                body: JSON.stringify({ package_ids: sentPackageIds, contact: contactInput.value.trim() }),
            });
            const result = await response.json();
            if (!response.ok) {
                const validationError = result.errors ? Object.values(result.errors).flat()[0] : null;
                throw new Error(validationError || result.message || 'The package list could not be sent.');
            }

            alertBox.className = 'rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800';
            alertBox.textContent = result.message;
            alertBox.classList.remove('hidden');
            checkboxes.forEach((checkbox) => {
                if (!sentPackageIds.includes(checkbox.value)) return;
                checkbox.checked = false;
                checkbox.disabled = true;
                const checkboxCell = checkbox.closest('td');
                const sentLabel = document.createElement('span');
                sentLabel.className = 'block mt-1 text-[10px] font-semibold uppercase text-emerald-700';
                sentLabel.textContent = 'Sent';
                checkboxCell.appendChild(sentLabel);

                const recipientCell = checkbox.closest('tr')?.querySelector('[data-report-recipient-cell]');
                if (recipientCell) {
                    recipientCell.replaceChildren();
                    const recipient = document.createElement('div');
                    recipient.className = 'font-medium text-slate-800';
                    recipient.textContent = result.recipient;
                    const metadata = document.createElement('div');
                    metadata.className = 'text-[11px] text-slate-500';
                    metadata.textContent = `${result.channel[0].toUpperCase()}${result.channel.slice(1)} · ${result.sent_at_label}`;
                    recipientCell.append(recipient, metadata);
                }
            });
            if (selectAll) selectAll.checked = false;
            updateSelection();
            closeModal();
        } catch (error) {
            errorBox.textContent = error.message || 'A network error prevented sending the package list.';
            errorBox.classList.remove('hidden');
        } finally {
            sendButton.disabled = false;
            sendButton.textContent = 'Send Package List';
        }
    });

    updateSelection();
})();
</script>
@endsection
