@extends('layouts.app')

@section('title', 'Station Payment Breakdowns')

@php($nonce = $cspNonce ?? '')
@php($nonceAttr = $nonce !== '' ? 'nonce="' . e($nonce) . '"' : '')

@push('head')
    <meta name="csrf-token" content="{{ csrf_token() }}">
@endpush

@section('content')
<div class="max-w-7xl mx-auto space-y-6 py-6 px-4 sm:px-6 lg:px-8">

    <!-- Header & Monthly Totals -->
    <div class="bg-white rounded-xl shadow-sm border border-slate-200 px-6 py-4 flex flex-wrap items-center justify-between gap-4">
        <div>
            <div class="flex items-center gap-2 mb-1">
                <a href="{{ url('/admin/dashboard') }}"
                    class="inline-flex items-center gap-1.5 text-xs font-medium text-slate-600 hover:text-slate-900 bg-slate-100 hover:bg-slate-200 px-2.5 py-1 rounded-md transition-colors">
                    <i class="fa-solid fa-arrow-left text-[10px]"></i>
                    <span>Back to Dashboard</span>
                </a>
                <span class="text-[11px] uppercase tracking-wider text-slate-400 font-semibold">Monthly Station Payment Ledger</span>
            </div>
            <h1 class="text-lg font-semibold text-slate-800">Station Payment Details &amp; Breakdowns</h1>
            <p class="text-xs text-slate-500">Upload breakdown files or manage the permanent station contact directory. New lists automatically match and populate saved station phone numbers.</p>
        </div>
        <div class="flex flex-wrap items-center gap-4">
            <button type="button" id="openCreateStationModalBtn"
                class="bg-slate-900 hover:bg-slate-800 text-white text-xs font-semibold px-3.5 py-2 rounded-lg shadow-xs cursor-pointer">
                + Create Station
            </button>
            <button type="button" id="toggleContactsDirectoryBtn"
                class="border border-slate-300 hover:bg-slate-50 text-slate-700 text-xs font-medium px-3.5 py-2 rounded-lg cursor-pointer">
                Contacts Directory (<span id="contactsCountBadge">0</span>)
            </button>
            <div class="text-right pl-2 border-l border-slate-200">
                <div class="text-[11px] uppercase text-amber-600 font-semibold">Pending Total</div>
                <div id="pendingTotalDisplay" class="text-base font-bold font-mono text-amber-700">0.00</div>
            </div>
            <div class="text-right">
                <div class="text-[11px] uppercase text-emerald-600 font-semibold">Paid Total</div>
                <div id="paidTotalDisplay" class="text-base font-bold font-mono text-emerald-700">0.00</div>
            </div>
        </div>
    </div>

    <!-- Upload Cards (Breakdown Upload + Separate Contacts Upload) -->
    <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-6 space-y-4">
        <div id="paymentAlert" class="hidden rounded-lg p-3 text-xs"></div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <!-- Breakdown Upload -->
            <form id="paymentImportForm" class="space-y-2.5" enctype="multipart/form-data">
                <label for="breakdownFile" class="block text-xs font-semibold text-slate-800">
                    1. Upload Station Payment Breakdown (.XLSX, .XLS, .CSV, .PDF, Image)
                </label>
                <div class="flex flex-col sm:flex-row gap-2.5">
                    <input type="file" id="breakdownFile" name="file" accept=".xlsx,.xls,.csv,.txt,.pdf,.jpg,.jpeg,.png,.webp" required
                        class="block w-full text-xs text-slate-600 border border-slate-300 rounded-lg bg-white cursor-pointer file:mr-3 file:py-2 file:px-3 file:rounded-l-lg file:border-0 file:text-xs file:font-medium file:bg-sky-50 file:text-sky-700 hover:file:bg-sky-100">
                    <button type="submit" id="importSubmitBtn"
                        class="bg-sky-600 hover:bg-sky-700 disabled:opacity-50 text-white text-xs font-semibold px-4 py-2 rounded-lg shadow-xs transition-colors cursor-pointer shrink-0">
                        Upload Breakdown
                    </button>
                </div>
                <p class="text-[11px] text-slate-500">Automatically fetches matching phone numbers from the permanent contacts directory upon upload.</p>
            </form>

            <!-- Separate Permanent Contacts Upload -->
            <form id="contactsImportForm" class="space-y-2.5 lg:border-l lg:border-slate-200 lg:pl-6" enctype="multipart/form-data">
                <label for="contactsFile" class="block text-xs font-semibold text-slate-800">
                    2. Upload Station Contacts Permanently (.XLSX, .XLS, .CSV)
                </label>
                <div class="flex flex-col sm:flex-row gap-2.5">
                    <input type="file" id="contactsFile" name="file" accept=".xlsx,.xls,.csv,.txt" required
                        class="block w-full text-xs text-slate-600 border border-slate-300 rounded-lg bg-white cursor-pointer file:mr-3 file:py-2 file:px-3 file:rounded-l-lg file:border-0 file:text-xs file:font-medium file:bg-emerald-50 file:text-emerald-700 hover:file:bg-emerald-100">
                    <button type="submit" id="contactsImportSubmitBtn"
                        class="bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 text-white text-xs font-semibold px-4 py-2 rounded-lg shadow-xs transition-colors cursor-pointer shrink-0">
                        Save Contacts
                    </button>
                </div>
                <p class="text-[11px] text-slate-500">Columns: <span class="font-mono">Node_Name, Phone_Number, Contact_Person, Payment_Method, Account_Ref, Region</span>.</p>
            </form>
        </div>

        <!-- Collapsible Permanent Contacts Directory -->
        <div id="contactsDirectoryPanel" class="hidden border-t border-slate-200 pt-4 space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h3 class="text-xs font-semibold text-slate-800">Saved Permanent Station Contacts</h3>
                    <p class="text-[11px] text-slate-500">Used automatically whenever any payment list is uploaded.</p>
                </div>
                <input type="text" id="contactDirectorySearch" placeholder="Search saved contacts..."
                    class="rounded-lg border border-slate-300 px-3 py-1.5 text-xs text-slate-900">
            </div>
            <div class="overflow-x-auto max-h-64 border border-slate-200 rounded-lg">
                <table class="w-full text-left border-collapse text-[11px]">
                    <thead class="bg-slate-100 text-slate-600 uppercase sticky top-0">
                        <tr>
                            <th class="py-2 px-3">Node_Name</th>
                            <th class="py-2 px-3">Phone Number</th>
                            <th class="py-2 px-3">Contact Person</th>
                            <th class="py-2 px-3">Method &amp; Ref</th>
                            <th class="py-2 px-3">Region</th>
                            <th class="py-2 px-3 text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody id="contactsDirectoryTbody" class="divide-y divide-slate-100">
                        <tr><td colspan="6" class="py-4 text-center text-slate-400">Loading contacts...</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Monthly List Selector & Column Manager -->
    <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-6 space-y-5">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-4">
            <div class="flex flex-wrap items-center gap-3">
                <div>
                    <label for="monthFilter" class="block text-[11px] uppercase font-semibold text-slate-400 mb-1">Month</label>
                    <input type="month" id="monthFilter" class="rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs text-slate-900 bg-white">
                </div>
                <div>
                    <label for="listSelect" class="block text-[11px] uppercase font-semibold text-slate-400 mb-1">Uploaded List</label>
                    <select id="listSelect" class="rounded-lg border border-slate-300 px-3 py-1.5 text-xs font-medium text-slate-900 bg-white min-w-[280px]">
                        <option value="">Loading lists...</option>
                    </select>
                </div>
                <div id="activeListMeta" class="text-xs text-slate-500 pt-4"></div>
            </div>

            <div class="flex items-center gap-2 pt-4">
                <button type="button" id="toggleColumnsBtn"
                    class="text-xs px-3 py-1.5 rounded-lg border border-slate-300 text-slate-700 hover:bg-slate-50 cursor-pointer">
                    Manage / Remove Columns
                </button>
                <button type="button" id="deleteListBtn"
                    class="text-xs px-3 py-1.5 rounded-lg border border-red-200 text-red-700 hover:bg-red-50 cursor-pointer">
                    Delete List
                </button>
            </div>
        </div>

        <!-- Column Visibility / Removal Drawer -->
        <div id="columnManagerPanel" class="hidden bg-slate-50 border border-slate-200 rounded-lg p-4 space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h3 class="text-xs font-semibold text-slate-800">Uncheck or Remove Unwanted Columns</h3>
                    <p class="text-[11px] text-slate-500">Removed/hidden columns are excluded from this list view. Optionally zero out their values in the database.</p>
                </div>
                <label class="inline-flex items-center gap-1.5 text-xs text-slate-700 cursor-pointer">
                    <input type="checkbox" id="zeroOutHiddenChk" class="rounded border-slate-300">
                    Also set removed columns to 0.00 in saved rows
                </label>
            </div>

            <div id="columnCheckboxes" class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-5 gap-2 text-xs"></div>

            <div class="flex justify-end gap-2 pt-1">
                <button type="button" id="saveColumnsBtn"
                    class="bg-slate-800 hover:bg-slate-900 text-white text-xs font-semibold px-4 py-1.5 rounded-lg cursor-pointer">
                    Apply Column Changes
                </button>
            </div>
        </div>

        <!-- Bulk Payment Action Bar & Filters -->
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-2">
                <input type="text" id="paidByInput" placeholder="Paid by (optional name/ref)..."
                    class="rounded-lg border border-slate-300 px-3 py-1.5 text-xs text-slate-900 w-48">
                <button type="button" id="markSelectedPaidBtn" disabled
                    class="bg-emerald-600 hover:bg-emerald-700 disabled:opacity-40 text-white text-xs font-semibold px-4 py-1.5 rounded-lg cursor-pointer">
                    Mark Selected as Paid (<span id="selectedCountBadge">0</span>)
                </button>
                <button type="button" id="markSelectedPendingBtn" disabled
                    class="bg-amber-100 hover:bg-amber-200 disabled:opacity-40 text-amber-900 text-xs font-semibold px-3 py-1.5 rounded-lg cursor-pointer">
                    Set Pending
                </button>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <select id="statusFilter" class="rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs text-slate-900 bg-white">
                    <option value="">All Statuses</option>
                    <option value="pending">Pending</option>
                    <option value="paid">Paid</option>
                </select>
                <input type="text" id="nodeSearch" placeholder="Search Node_Name or Phone..."
                    class="rounded-lg border border-slate-300 px-3 py-1.5 text-xs text-slate-900">
            </div>
        </div>

        <!-- Editable & Selectable Ledger Table -->
        <div class="overflow-x-auto">
            <table id="breakdownsTable" class="w-full text-left border-collapse text-[11px]">
                <thead>
                    <tr class="bg-slate-100 text-slate-600 uppercase border-b border-slate-200">
                        <th rowspan="2" class="py-2 px-2 border-r border-slate-200 text-center align-bottom">
                            <input type="checkbox" id="selectAllRows" class="rounded border-slate-300 cursor-pointer">
                        </th>
                        <th rowspan="2" class="py-2 px-2.5 border-r border-slate-200 align-bottom">Node_Name</th>
                        <th rowspan="2" class="py-2 px-2.5 border-r border-slate-200 align-bottom">Phone Number</th>
                        <th colspan="3" data-group="reverse" class="py-1.5 px-2 text-center border-r border-slate-200 bg-amber-50 text-amber-900">Reverse</th>
                        <th colspan="3" data-group="postpayment" class="py-1.5 px-2 text-center border-r border-slate-200 bg-sky-50 text-sky-900">Postpayment Forward</th>
                        <th colspan="3" data-group="prepayment" class="py-1.5 px-2 text-center border-r border-slate-200 bg-indigo-50 text-indigo-900">Prepayment Forward</th>
                        <th rowspan="2" data-col="grand_total" class="py-2 px-2.5 text-right border-r border-slate-200 align-bottom bg-emerald-50 text-emerald-900">Grand Total</th>
                        <th rowspan="2" class="py-2 px-2 text-center border-r border-slate-200 align-bottom">Payment State</th>
                        <th rowspan="2" class="py-2 px-2 text-center align-bottom">Actions</th>
                    </tr>
                    <tr class="bg-slate-50 text-slate-500 uppercase border-b border-slate-200 font-semibold">
                        <th data-col="reverse_large" class="py-1.5 px-2 text-right bg-amber-50/50">Large</th>
                        <th data-col="reverse_medium" class="py-1.5 px-2 text-right bg-amber-50/50">Medium</th>
                        <th data-col="reverse_small" class="py-1.5 px-2 text-right border-r border-slate-200 bg-amber-50/50">Small</th>

                        <th data-col="postpayment_forward_large" class="py-1.5 px-2 text-right bg-sky-50/50">Large</th>
                        <th data-col="postpayment_forward_medium" class="py-1.5 px-2 text-right bg-sky-50/50">Medium</th>
                        <th data-col="postpayment_forward_small" class="py-1.5 px-2 text-right border-r border-slate-200 bg-sky-50/50">Small</th>

                        <th data-col="prepayment_forward_large" class="py-1.5 px-2 text-right bg-indigo-50/50">Large</th>
                        <th data-col="prepayment_forward_medium" class="py-1.5 px-2 text-right bg-indigo-50/50">Medium</th>
                        <th data-col="prepayment_forward_small" class="py-1.5 px-2 text-right border-r border-slate-200 bg-indigo-50/50">Small</th>
                    </tr>
                </thead>
                <tbody id="breakdownsTbody" class="divide-y divide-slate-100 font-mono">
                    <tr><td colspan="15" class="py-6 text-center text-slate-400 font-sans">Loading...</td></tr>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Scrollable & Adaptive Create Station Modal -->
    <div id="createStationModal" class="hidden fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-3 sm:p-6 overflow-y-auto">
        <div class="bg-white rounded-xl shadow-xl border border-slate-200 w-full max-w-2xl max-h-[90vh] flex flex-col overflow-hidden my-auto">
            <div class="px-5 py-3.5 border-b border-slate-200 flex items-center justify-between shrink-0 bg-white">
                <div>
                    <h3 class="text-sm sm:text-base font-semibold text-slate-800">Create Station &amp; Save Contact</h3>
                    <p class="text-[11px] text-slate-500">Stores the station permanently for future uploads and optionally adds it to the current list.</p>
                </div>
                <button type="button" id="closeCreateStationModalBtn" aria-label="Close modal"
                    class="text-slate-400 hover:text-slate-700 text-xl leading-none px-1.5 py-0.5 rounded hover:bg-slate-100 cursor-pointer">
                    &times;
                </button>
            </div>

            <form id="createStationForm" class="min-h-0 flex-1 overflow-y-auto p-5 space-y-4 text-xs">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label for="csNodeName" class="block font-medium text-slate-700 mb-1">Station / Node_Name <span class="text-red-500">*</span></label>
                        <input type="text" id="csNodeName" required placeholder="e.g. KE-Nakuru Free Area -Station"
                            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs text-slate-900">
                    </div>
                    <div>
                        <label for="csPhoneNumber" class="block font-medium text-slate-700 mb-1">Phone Number <span class="text-red-500">*</span></label>
                        <input type="text" id="csPhoneNumber" required placeholder="e.g. 0712345678"
                            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs font-mono text-slate-900">
                    </div>
                    <div>
                        <label for="csContactPerson" class="block font-medium text-slate-700 mb-1">Contact Person / Manager <span class="text-red-500">*</span></label>
                        <input type="text" id="csContactPerson" required placeholder="e.g. Jane Doe"
                            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs text-slate-900">
                    </div>
                    <div>
                        <label for="csRegion" class="block font-medium text-slate-700 mb-1">Region / Town <span class="text-red-500">*</span></label>
                        <input type="text" id="csRegion" required placeholder="e.g. Nakuru"
                            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs text-slate-900">
                    </div>
                    <div>
                        <label for="csPaymentMethod" class="block font-medium text-slate-700 mb-1">Payment Method <span class="text-red-500">*</span></label>
                        <select id="csPaymentMethod" required class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs text-slate-900 bg-white">
                            <option value="M-PESA">M-PESA (Send Money)</option>
                            <option value="M-PESA Till">M-PESA Buy Goods (Till)</option>
                            <option value="M-PESA Paybill">M-PESA Paybill</option>
                            <option value="Bank Transfer">Bank Transfer</option>
                        </select>
                    </div>
                    <div>
                        <label for="csAccountRef" class="block font-medium text-slate-700 mb-1">Till / Paybill / Account Reference</label>
                        <input type="text" id="csAccountRef" placeholder="Optional till or account no."
                            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs font-mono text-slate-900">
                    </div>
                </div>

                <div>
                    <label for="csNotes" class="block font-medium text-slate-700 mb-1">Notes</label>
                    <input type="text" id="csNotes" placeholder="Optional station notes..."
                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs text-slate-900">
                </div>

                <div class="border-t border-slate-200 pt-3 space-y-3">
                    <label class="inline-flex items-center gap-2 font-medium text-slate-800 cursor-pointer">
                        <input type="checkbox" id="csAddToActiveList" class="rounded border-slate-300">
                        Also add a payment row for this station to the currently selected list
                    </label>

                    <div id="csAmountsWrapper" class="hidden space-y-3 bg-slate-50 border border-slate-200 rounded-lg p-3">
                        <div class="grid grid-cols-3 gap-2">
                            <div><label class="block text-[11px] text-slate-600 mb-1">Rev Large</label><input type="number" step="0.01" id="cs_reverse_large" value="0" class="w-full rounded border border-slate-300 px-2 py-1 font-mono bg-white"></div>
                            <div><label class="block text-[11px] text-slate-600 mb-1">Rev Medium</label><input type="number" step="0.01" id="cs_reverse_medium" value="0" class="w-full rounded border border-slate-300 px-2 py-1 font-mono bg-white"></div>
                            <div><label class="block text-[11px] text-slate-600 mb-1">Rev Small</label><input type="number" step="0.01" id="cs_reverse_small" value="0" class="w-full rounded border border-slate-300 px-2 py-1 font-mono bg-white"></div>

                            <div><label class="block text-[11px] text-slate-600 mb-1">Post Large</label><input type="number" step="0.01" id="cs_postpayment_forward_large" value="0" class="w-full rounded border border-slate-300 px-2 py-1 font-mono bg-white"></div>
                            <div><label class="block text-[11px] text-slate-600 mb-1">Post Medium</label><input type="number" step="0.01" id="cs_postpayment_forward_medium" value="0" class="w-full rounded border border-slate-300 px-2 py-1 font-mono bg-white"></div>
                            <div><label class="block text-[11px] text-slate-600 mb-1">Post Small</label><input type="number" step="0.01" id="cs_postpayment_forward_small" value="0" class="w-full rounded border border-slate-300 px-2 py-1 font-mono bg-white"></div>

                            <div><label class="block text-[11px] text-slate-600 mb-1">Pre Large</label><input type="number" step="0.01" id="cs_prepayment_forward_large" value="0" class="w-full rounded border border-slate-300 px-2 py-1 font-mono bg-white"></div>
                            <div><label class="block text-[11px] text-slate-600 mb-1">Pre Medium</label><input type="number" step="0.01" id="cs_prepayment_forward_medium" value="0" class="w-full rounded border border-slate-300 px-2 py-1 font-mono bg-white"></div>
                            <div><label class="block text-[11px] text-slate-600 mb-1">Pre Small</label><input type="number" step="0.01" id="cs_prepayment_forward_small" value="0" class="w-full rounded border border-slate-300 px-2 py-1 font-mono bg-white"></div>
                        </div>
                        <div>
                            <label class="block text-[11px] font-medium text-slate-700 mb-1">Grand Total (leave blank to auto-sum)</label>
                            <input type="number" step="0.01" id="cs_grand_total" placeholder="Auto-calculated" class="w-full rounded border border-slate-300 px-2.5 py-1.5 font-mono bg-white">
                        </div>
                    </div>
                </div>
            </form>

            <div class="px-5 py-3.5 border-t border-slate-200 bg-slate-50 flex items-center justify-end gap-2.5 shrink-0">
                <button type="button" id="cancelCreateStationModalBtn"
                    class="px-4 py-2 rounded-lg border border-slate-300 bg-white text-slate-700 hover:bg-slate-100 text-xs font-medium cursor-pointer">
                    Close
                </button>
                <button type="submit" form="createStationForm" id="saveCreateStationBtn"
                    class="px-4 py-2 rounded-lg bg-slate-900 hover:bg-slate-800 text-white text-xs font-semibold shadow-xs cursor-pointer">
                    Save Station
                </button>
            </div>
        </div>
    </div>

    <!-- Scrollable & Adaptive Edit Row Modal -->
    <div id="editRowModal" class="hidden fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-3 sm:p-6 overflow-y-auto">
        <div class="bg-white rounded-xl shadow-xl border border-slate-200 w-full max-w-2xl max-h-[90vh] flex flex-col overflow-hidden my-auto">
            <div class="px-5 py-3.5 border-b border-slate-200 flex items-center justify-between shrink-0 bg-white">
                <div>
                    <h3 class="text-sm sm:text-base font-semibold text-slate-800">Edit Station Payment Row</h3>
                    <p class="text-[11px] text-slate-500">Update station details, phone number, amounts, or total.</p>
                </div>
                <button type="button" id="closeEditModalBtn" aria-label="Close modal"
                    class="text-slate-400 hover:text-slate-700 text-xl leading-none px-1.5 py-0.5 rounded hover:bg-slate-100 cursor-pointer">
                    &times;
                </button>
            </div>

            <form id="editRowForm" class="min-h-0 flex-1 overflow-y-auto p-5 space-y-4 text-xs">
                <input type="hidden" id="editRowId">

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label for="editNodeName" class="block font-medium text-slate-700 mb-1">Node_Name</label>
                        <input type="text" id="editNodeName" required
                            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs text-slate-900 focus:ring-2 focus:ring-sky-500 focus:outline-none">
                    </div>
                    <div>
                        <label for="editPhoneNumber" class="block font-medium text-slate-700 mb-1">Phone Number</label>
                        <input type="text" id="editPhoneNumber" placeholder="e.g. 0712345678"
                            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs font-mono text-slate-900 focus:ring-2 focus:ring-sky-500 focus:outline-none">
                    </div>
                </div>

                <div class="space-y-2">
                    <div class="text-[11px] font-semibold uppercase tracking-wider text-amber-800">Reverse</div>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                        <div>
                            <label for="edit_reverse_large" class="block text-slate-600 mb-1">Large</label>
                            <input type="number" step="0.01" id="edit_reverse_large" class="w-full rounded-lg border border-slate-300 px-2.5 py-1.5 font-mono">
                        </div>
                        <div>
                            <label for="edit_reverse_medium" class="block text-slate-600 mb-1">Medium</label>
                            <input type="number" step="0.01" id="edit_reverse_medium" class="w-full rounded-lg border border-slate-300 px-2.5 py-1.5 font-mono">
                        </div>
                        <div>
                            <label for="edit_reverse_small" class="block text-slate-600 mb-1">Small</label>
                            <input type="number" step="0.01" id="edit_reverse_small" class="w-full rounded-lg border border-slate-300 px-2.5 py-1.5 font-mono">
                        </div>
                    </div>
                </div>

                <div class="space-y-2">
                    <div class="text-[11px] font-semibold uppercase tracking-wider text-sky-800">Postpayment Forward</div>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                        <div>
                            <label for="edit_postpayment_forward_large" class="block text-slate-600 mb-1">Large</label>
                            <input type="number" step="0.01" id="edit_postpayment_forward_large" class="w-full rounded-lg border border-slate-300 px-2.5 py-1.5 font-mono">
                        </div>
                        <div>
                            <label for="edit_postpayment_forward_medium" class="block text-slate-600 mb-1">Medium</label>
                            <input type="number" step="0.01" id="edit_postpayment_forward_medium" class="w-full rounded-lg border border-slate-300 px-2.5 py-1.5 font-mono">
                        </div>
                        <div>
                            <label for="edit_postpayment_forward_small" class="block text-slate-600 mb-1">Small</label>
                            <input type="number" step="0.01" id="edit_postpayment_forward_small" class="w-full rounded-lg border border-slate-300 px-2.5 py-1.5 font-mono">
                        </div>
                    </div>
                </div>

                <div class="space-y-2">
                    <div class="text-[11px] font-semibold uppercase tracking-wider text-indigo-800">Prepayment Forward</div>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                        <div>
                            <label for="edit_prepayment_forward_large" class="block text-slate-600 mb-1">Large</label>
                            <input type="number" step="0.01" id="edit_prepayment_forward_large" class="w-full rounded-lg border border-slate-300 px-2.5 py-1.5 font-mono">
                        </div>
                        <div>
                            <label for="edit_prepayment_forward_medium" class="block text-slate-600 mb-1">Medium</label>
                            <input type="number" step="0.01" id="edit_prepayment_forward_medium" class="w-full rounded-lg border border-slate-300 px-2.5 py-1.5 font-mono">
                        </div>
                        <div>
                            <label for="edit_prepayment_forward_small" class="block text-slate-600 mb-1">Small</label>
                            <input type="number" step="0.01" id="edit_prepayment_forward_small" class="w-full rounded-lg border border-slate-300 px-2.5 py-1.5 font-mono">
                        </div>
                    </div>
                </div>

                <div>
                    <label for="edit_grand_total" class="block font-medium text-slate-700 mb-1">Grand Total</label>
                    <input type="number" step="0.01" id="edit_grand_total" required
                        class="w-full rounded-lg border border-slate-300 px-3 py-2 font-mono text-xs text-slate-900 focus:ring-2 focus:ring-sky-500 focus:outline-none">
                </div>
            </form>

            <div class="px-5 py-3.5 border-t border-slate-200 bg-slate-50 flex items-center justify-end gap-2.5 shrink-0">
                <button type="button" id="cancelEditModalBtn"
                    class="px-4 py-2 rounded-lg border border-slate-300 bg-white text-slate-700 hover:bg-slate-100 text-xs font-medium cursor-pointer">
                    Close
                </button>
                <button type="submit" form="editRowForm" id="saveEditRowBtn"
                    class="px-4 py-2 rounded-lg bg-sky-600 hover:bg-sky-700 text-white text-xs font-semibold shadow-xs cursor-pointer">
                    Save
                </button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script {!! $nonceAttr !!}>
const API_BASE = '/api/station-payments';
const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';

const COLUMNS = [
    { key: 'reverse_large', label: 'Reverse Large', group: 'reverse' },
    { key: 'reverse_medium', label: 'Reverse Medium', group: 'reverse' },
    { key: 'reverse_small', label: 'Reverse Small', group: 'reverse' },
    { key: 'postpayment_forward_large', label: 'Postpay Large', group: 'postpayment' },
    { key: 'postpayment_forward_medium', label: 'Postpay Medium', group: 'postpayment' },
    { key: 'postpayment_forward_small', label: 'Postpay Small', group: 'postpayment' },
    { key: 'prepayment_forward_large', label: 'Prepay Large', group: 'prepayment' },
    { key: 'prepayment_forward_medium', label: 'Prepay Medium', group: 'prepayment' },
    { key: 'prepayment_forward_small', label: 'Prepay Small', group: 'prepayment' },
    { key: 'grand_total', label: 'Grand Total', group: null },
];

let currentRows = [];
let activeList = null;
let selectedRowIds = new Set();

const paymentAlert = document.getElementById('paymentAlert');
const importForm = document.getElementById('paymentImportForm');
const breakdownFile = document.getElementById('breakdownFile');
const importSubmitBtn = document.getElementById('importSubmitBtn');
const contactsImportForm = document.getElementById('contactsImportForm');
const contactsFile = document.getElementById('contactsFile');
const contactsImportSubmitBtn = document.getElementById('contactsImportSubmitBtn');
const contactsCountBadge = document.getElementById('contactsCountBadge');
const contactsDirectoryPanel = document.getElementById('contactsDirectoryPanel');
const contactsDirectoryTbody = document.getElementById('contactsDirectoryTbody');
const contactDirectorySearch = document.getElementById('contactDirectorySearch');
const monthFilter = document.getElementById('monthFilter');
const listSelect = document.getElementById('listSelect');
const activeListMeta = document.getElementById('activeListMeta');
const breakdownsTbody = document.getElementById('breakdownsTbody');
const selectAllRows = document.getElementById('selectAllRows');
const markSelectedPaidBtn = document.getElementById('markSelectedPaidBtn');
const markSelectedPendingBtn = document.getElementById('markSelectedPendingBtn');
const selectedCountBadge = document.getElementById('selectedCountBadge');
const pendingTotalDisplay = document.getElementById('pendingTotalDisplay');
const paidTotalDisplay = document.getElementById('paidTotalDisplay');
const statusFilter = document.getElementById('statusFilter');
const nodeSearch = document.getElementById('nodeSearch');
const paidByInput = document.getElementById('paidByInput');
const columnManagerPanel = document.getElementById('columnManagerPanel');
const columnCheckboxes = document.getElementById('columnCheckboxes');
const zeroOutHiddenChk = document.getElementById('zeroOutHiddenChk');
const editRowModal = document.getElementById('editRowModal');
const editRowForm = document.getElementById('editRowForm');
const createStationModal = document.getElementById('createStationModal');
const createStationForm = document.getElementById('createStationForm');
const csAddToActiveList = document.getElementById('csAddToActiveList');
const csAmountsWrapper = document.getElementById('csAmountsWrapper');

function escapeHtml(v) {
    return String(v ?? '').replace(/[&<>"']/g, m => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
    }[m]));
}

function fmtNum(v) {
    const n = Number(v ?? 0);
    return Number.isFinite(n) ? n.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }) : '0.00';
}

function showAlert(type, msg) {
    paymentAlert.className = 'rounded-lg p-3 text-xs ' + (
        type === 'success'
            ? 'bg-emerald-50 text-emerald-800 border border-emerald-200'
            : 'bg-red-50 text-red-800 border border-red-200'
    );
    paymentAlert.textContent = msg;
    paymentAlert.classList.remove('hidden');
}

function closeEditModal() {
    editRowModal.classList.add('hidden');
}

function closeCreateStationModal() {
    createStationModal.classList.add('hidden');
}

function syncSelectionButtons() {
    const count = selectedRowIds.size;
    selectedCountBadge.textContent = String(count);
    markSelectedPaidBtn.disabled = count === 0;
    markSelectedPendingBtn.disabled = count === 0;
    selectAllRows.checked = currentRows.length > 0 && currentRows.every(r => selectedRowIds.has(r.id));
}

function getHiddenColumns() {
    return Array.isArray(activeList?.hidden_columns) ? activeList.hidden_columns : [];
}

function renderColumnManager() {
    const hidden = new Set(getHiddenColumns());
    columnCheckboxes.innerHTML = COLUMNS.map(c => `
        <label class="inline-flex items-center gap-1.5 bg-white border border-slate-200 rounded px-2.5 py-1.5 cursor-pointer">
            <input type="checkbox" class="col-vis-chk rounded border-slate-300" value="${c.key}" ${!hidden.has(c.key) ? 'checked' : ''}>
            <span class="text-slate-700">${escapeHtml(c.label)}</span>
        </label>
    `).join('');
}

function applyColumnVisibility() {
    const hidden = new Set(getHiddenColumns());
    document.querySelectorAll('#breakdownsTable [data-col]').forEach(el => {
        const col = el.getAttribute('data-col');
        el.classList.toggle('hidden', hidden.has(col));
    });

    ['reverse', 'postpayment', 'prepayment'].forEach(group => {
        const groupCols = COLUMNS.filter(c => c.group === group);
        const visibleCount = groupCols.filter(c => !hidden.has(c.key)).length;
        const th = document.querySelector(`#breakdownsTable th[data-group="${group}"]`);
        if (th) {
            th.classList.toggle('hidden', visibleCount === 0);
            th.colSpan = Math.max(1, visibleCount);
        }
    });
}

function renderRows() {
    const hidden = new Set(getHiddenColumns());
    if (!currentRows.length) {
        breakdownsTbody.innerHTML = '<tr><td colspan="15" class="py-6 text-center text-slate-400 font-sans">No station payment rows in this list.</td></tr>';
        syncSelectionButtons();
        return;
    }

    breakdownsTbody.innerHTML = currentRows.map(r => {
        const isPaid = r.payment_status === 'paid';
        const checked = selectedRowIds.has(r.id) ? 'checked' : '';
        const badge = isPaid
            ? `<span class="px-2 py-0.5 rounded-full text-[10px] font-sans font-semibold bg-emerald-100 text-emerald-800">paid</span>`
            : `<span class="px-2 py-0.5 rounded-full text-[10px] font-sans font-semibold bg-amber-100 text-amber-800">pending</span>`;

        const colCells = COLUMNS.filter(c => c.key !== 'grand_total').map(c => {
            const cls = hidden.has(c.key) ? 'hidden' : '';
            const border = c.key.endsWith('_small') ? 'border-r border-slate-100' : '';
            return `<td data-col="${c.key}" class="py-2 px-2 text-right ${border} ${cls}">${fmtNum(r[c.key])}</td>`;
        }).join('');

        return `
            <tr class="hover:bg-slate-50 ${isPaid ? 'bg-emerald-50/20' : ''}">
                <td class="py-2 px-2 border-r border-slate-100 text-center">
                    <input type="checkbox" class="row-select-chk rounded border-slate-300 cursor-pointer" data-id="${r.id}" ${checked}>
                </td>
                <td class="py-2 px-2.5 font-sans font-medium text-slate-800 border-r border-slate-100 whitespace-nowrap">${escapeHtml(r.node_name)}</td>
                <td class="py-2 px-2.5 text-slate-600 border-r border-slate-100 whitespace-nowrap">${escapeHtml(r.phone_number || '—')}</td>
                ${colCells}
                <td data-col="grand_total" class="py-2 px-2.5 text-right font-semibold text-emerald-700 bg-emerald-50/30 border-r border-slate-100 ${hidden.has('grand_total') ? 'hidden' : ''}">${fmtNum(r.grand_total)}</td>
                <td class="py-2 px-2 text-center border-r border-slate-100 whitespace-nowrap">
                    ${badge}
                    ${r.paid_by ? `<div class="text-[9px] font-sans text-slate-400 mt-0.5">${escapeHtml(r.paid_by)}</div>` : ''}
                </td>
                <td class="py-2 px-2 text-center font-sans whitespace-nowrap">
                    <button type="button" class="edit-row-btn text-[11px] text-sky-700 hover:underline mr-2 cursor-pointer" data-id="${r.id}">Edit</button>
                    <button type="button" class="del-row-btn text-[11px] text-red-600 hover:underline cursor-pointer" data-id="${r.id}">Delete</button>
                </td>
            </tr>
        `;
    }).join('');

    applyColumnVisibility();
    syncSelectionButtons();
}

async function loadContactsDirectory() {
    const params = new URLSearchParams();
    if (contactDirectorySearch.value.trim()) {
        params.set('search', contactDirectorySearch.value.trim());
    }

    const res = await fetch(`${API_BASE}/contacts?${params.toString()}`, {
        credentials: 'same-origin',
        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
    });
    if (!res.ok) return;
    const data = await res.json();
    const contacts = data.contacts ?? [];
    contactsCountBadge.textContent = String(contacts.length);

    if (!contacts.length) {
        contactsDirectoryTbody.innerHTML = '<tr><td colspan="6" class="py-4 text-center text-slate-400">No saved contacts yet.</td></tr>';
        return;
    }

    contactsDirectoryTbody.innerHTML = contacts.map(c => `
        <tr class="hover:bg-slate-50">
            <td class="py-2 px-3 font-medium text-slate-800">${escapeHtml(c.node_name)}</td>
            <td class="py-2 px-3 font-mono text-slate-700">${escapeHtml(c.phone_number)}</td>
            <td class="py-2 px-3 text-slate-600">${escapeHtml(c.contact_person || '—')}</td>
            <td class="py-2 px-3 text-slate-600">${escapeHtml(c.payment_method || 'M-PESA')}${c.account_reference ? ` (${escapeHtml(c.account_reference)})` : ''}</td>
            <td class="py-2 px-3 text-slate-600">${escapeHtml(c.region || '—')}</td>
            <td class="py-2 px-3 text-right">
                <button type="button" class="del-contact-btn text-red-600 hover:underline cursor-pointer" data-id="${c.id}">Remove</button>
            </td>
        </tr>
    `).join('');
}

async function loadState(preferredListId = null) {
    const params = new URLSearchParams();
    if (monthFilter.value) params.set('month', monthFilter.value);
    const targetListId = preferredListId ?? listSelect.value;
    if (targetListId) params.set('list_id', targetListId);
    if (statusFilter.value) params.set('status', statusFilter.value);
    if (nodeSearch.value.trim()) params.set('search', nodeSearch.value.trim());

    try {
        const res = await fetch(`${API_BASE}?${params.toString()}`, {
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
        });
        if (!res.ok) throw new Error();
        const data = await res.json();

        const lists = data.lists ?? [];
        activeList = data.active_list ?? null;
        currentRows = data.rows ?? [];

        pendingTotalDisplay.textContent = fmtNum(data.pending_total ?? 0);
        paidTotalDisplay.textContent = fmtNum(data.paid_total ?? 0);
        contactsCountBadge.textContent = String(data.contacts_count ?? 0);

        if (!lists.length) {
            listSelect.innerHTML = '<option value="">No uploaded lists yet</option>';
            activeListMeta.textContent = '';
            currentRows = [];
            renderRows();
            return;
        }

        listSelect.innerHTML = lists.map(l => {
            const selected = activeList && Number(activeList.id) === Number(l.id) ? 'selected' : '';
            return `<option value="${l.id}" ${selected}>${escapeHtml(l.title)} — [${escapeHtml(l.status)}] (${escapeHtml(l.upload_date)})</option>`;
        }).join('');

        if (activeList) {
            const ts = activeList.uploaded_at ? new Date(activeList.uploaded_at).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }) : '';
            activeListMeta.innerHTML = `Uploaded: <strong class="text-slate-700">${escapeHtml(activeList.upload_date)}</strong> ${escapeHtml(ts)} &bull; Status: <strong class="uppercase text-slate-700">${escapeHtml(activeList.status)}</strong>`;
            renderColumnManager();
        }

        const validIds = new Set(currentRows.map(r => r.id));
        selectedRowIds = new Set([...selectedRowIds].filter(id => validIds.has(id)));
        renderRows();
    } catch {
        breakdownsTbody.innerHTML = '<tr><td colspan="15" class="py-6 text-center text-red-500 font-sans">Failed to load station payment lists.</td></tr>';
    }
}

// 1. Upload Payment Breakdown (auto-fetches saved contacts silently on backend)
importForm.addEventListener('submit', async e => {
    e.preventDefault();
    if (!breakdownFile.files.length) return;

    importSubmitBtn.disabled = true;
    importSubmitBtn.textContent = 'Extracting...';

    const fd = new FormData();
    fd.append('file', breakdownFile.files[0]);

    try {
        const res = await fetch(`${API_BASE}/import`, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrfToken },
            body: fd,
        });
        const data = await res.json();
        if (!res.ok) {
            showAlert('error', data.message || 'Upload failed.');
            return;
        }
        showAlert('success', data.message);
        breakdownFile.value = '';
        await loadState(data.list_id);
    } catch {
        showAlert('error', 'Network error while uploading file.');
    } finally {
        importSubmitBtn.disabled = false;
        importSubmitBtn.textContent = 'Upload Breakdown';
    }
});

// 2. Upload Separate Contacts Permanently
contactsImportForm.addEventListener('submit', async e => {
    e.preventDefault();
    if (!contactsFile.files.length) return;

    contactsImportSubmitBtn.disabled = true;
    contactsImportSubmitBtn.textContent = 'Saving...';

    const fd = new FormData();
    fd.append('file', contactsFile.files[0]);

    try {
        const res = await fetch(`${API_BASE}/contacts/import`, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrfToken },
            body: fd,
        });
        const data = await res.json();
        if (!res.ok) {
            showAlert('error', data.message || 'Failed to upload contacts.');
            return;
        }
        showAlert('success', data.message);
        contactsFile.value = '';
        await loadState(activeList?.id);
        if (!contactsDirectoryPanel.classList.contains('hidden')) {
            await loadContactsDirectory();
        }
    } catch {
        showAlert('error', 'Network error while uploading contacts.');
    } finally {
        contactsImportSubmitBtn.disabled = false;
        contactsImportSubmitBtn.textContent = 'Save Contacts';
    }
});

// Create Station Modal Handlers
document.getElementById('openCreateStationModalBtn').addEventListener('click', () => {
    createStationForm.reset();
    csAmountsWrapper.classList.add('hidden');
    createStationModal.classList.remove('hidden');
});
document.getElementById('closeCreateStationModalBtn').addEventListener('click', closeCreateStationModal);
document.getElementById('cancelCreateStationModalBtn').addEventListener('click', closeCreateStationModal);
createStationModal.addEventListener('click', e => {
    if (e.target === createStationModal) closeCreateStationModal();
});

csAddToActiveList.addEventListener('change', () => {
    csAmountsWrapper.classList.toggle('hidden', !csAddToActiveList.checked);
});

createStationForm.addEventListener('submit', async e => {
    e.preventDefault();
    const payload = {
        node_name: document.getElementById('csNodeName').value.trim(),
        phone_number: document.getElementById('csPhoneNumber').value.trim(),
        contact_person: document.getElementById('csContactPerson').value.trim(),
        region: document.getElementById('csRegion').value.trim(),
        payment_method: document.getElementById('csPaymentMethod').value,
        account_reference: document.getElementById('csAccountRef').value.trim() || null,
        notes: document.getElementById('csNotes').value.trim() || null,
        add_to_active_list: csAddToActiveList.checked && Boolean(activeList?.id),
        list_id: activeList?.id || null,
    };

    if (payload.add_to_active_list) {
        COLUMNS.forEach(c => {
            const inp = document.getElementById(`cs_${c.key}`);
            if (inp && inp.value !== '') {
                payload[c.key] = Number(inp.value);
            }
        });
    }

    const res = await fetch(`${API_BASE}/contacts`, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': csrfToken,
        },
        body: JSON.stringify(payload),
    });
    const data = await res.json();
    if (res.ok) {
        closeCreateStationModal();
        showAlert('success', data.message);
        await loadState(activeList?.id);
        if (!contactsDirectoryPanel.classList.contains('hidden')) {
            await loadContactsDirectory();
        }
    } else {
        showAlert('error', data.message || 'Could not save station.');
    }
});

// Contacts Directory Toggle & Delete
document.getElementById('toggleContactsDirectoryBtn').addEventListener('click', async () => {
    contactsDirectoryPanel.classList.toggle('hidden');
    if (!contactsDirectoryPanel.classList.contains('hidden')) {
        await loadContactsDirectory();
    }
});

contactsDirectoryTbody.addEventListener('click', async e => {
    const btn = e.target.closest('.del-contact-btn');
    if (!btn) return;
    if (!confirm('Remove this contact from the permanent directory?')) return;
    const res = await fetch(`${API_BASE}/contacts/${btn.dataset.id}`, {
        method: 'DELETE',
        credentials: 'same-origin',
        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrfToken },
    });
    if (res.ok) {
        await loadContactsDirectory();
        await loadState(activeList?.id);
    }
});

let contactSearchTimer;
contactDirectorySearch.addEventListener('input', () => {
    clearTimeout(contactSearchTimer);
    contactSearchTimer = setTimeout(loadContactsDirectory, 250);
});

breakdownsTbody.addEventListener('change', e => {
    const chk = e.target.closest('.row-select-chk');
    if (!chk) return;
    const id = Number(chk.dataset.id);
    if (chk.checked) selectedRowIds.add(id);
    else selectedRowIds.delete(id);
    syncSelectionButtons();
});

selectAllRows.addEventListener('change', () => {
    selectedRowIds.clear();
    if (selectAllRows.checked) {
        currentRows.forEach(r => selectedRowIds.add(r.id));
    }
    document.querySelectorAll('.row-select-chk').forEach(c => { c.checked = selectAllRows.checked; });
    syncSelectionButtons();
});

async function bulkStatusUpdate(status) {
    if (!selectedRowIds.size) return;
    const res = await fetch(`${API_BASE}/mark-paid`, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': csrfToken,
        },
        body: JSON.stringify({
            ids: [...selectedRowIds],
            status,
            paid_by_name: paidByInput.value.trim() || null,
        }),
    });
    const data = await res.json().catch(() => ({}));
    if (res.ok) {
        selectedRowIds.clear();
        showAlert('success', data.message || `Updated status to ${status}.`);
        await loadState(activeList?.id);
    } else {
        showAlert('error', data.message || `Could not update status (HTTP ${res.status}).`);
    }
}

markSelectedPaidBtn.addEventListener('click', () => bulkStatusUpdate('paid'));
markSelectedPendingBtn.addEventListener('click', () => bulkStatusUpdate('pending'));

breakdownsTbody.addEventListener('click', async e => {
    const editBtn = e.target.closest('.edit-row-btn');
    if (editBtn) {
        const row = currentRows.find(r => Number(r.id) === Number(editBtn.dataset.id));
        if (!row) return;
        document.getElementById('editRowId').value = row.id;
        document.getElementById('editNodeName').value = row.node_name;
        document.getElementById('editPhoneNumber').value = row.phone_number ?? '';
        COLUMNS.forEach(c => {
            const inp = document.getElementById(`edit_${c.key}`);
            if (inp) inp.value = row[c.key] ?? 0;
        });
        editRowModal.classList.remove('hidden');
        return;
    }

    const delBtn = e.target.closest('.del-row-btn');
    if (delBtn) {
        if (!confirm('Delete this station row?')) return;
        const res = await fetch(`${API_BASE}/rows/${delBtn.dataset.id}`, {
            method: 'DELETE',
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrfToken },
        });
        if (res.ok) {
            await loadState(activeList?.id);
        }
    }
});

editRowForm.addEventListener('submit', async e => {
    e.preventDefault();
    const rowId = document.getElementById('editRowId').value;
    const payload = {
        node_name: document.getElementById('editNodeName').value.trim(),
        phone_number: document.getElementById('editPhoneNumber').value.trim() || null,
    };
    COLUMNS.forEach(c => {
        const inp = document.getElementById(`edit_${c.key}`);
        if (inp) payload[c.key] = Number(inp.value || 0);
    });

    const res = await fetch(`${API_BASE}/rows/${rowId}`, {
        method: 'PATCH',
        credentials: 'same-origin',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': csrfToken,
        },
        body: JSON.stringify(payload),
    });
    const data = await res.json();
    if (res.ok) {
        closeEditModal();
        showAlert('success', data.message || 'Row updated.');
        await loadState(activeList?.id);
    } else {
        showAlert('error', data.message || 'Failed to update row.');
    }
});

document.getElementById('closeEditModalBtn').addEventListener('click', closeEditModal);
document.getElementById('cancelEditModalBtn').addEventListener('click', closeEditModal);
editRowModal.addEventListener('click', e => {
    if (e.target === editRowModal) closeEditModal();
});
document.addEventListener('keydown', e => {
    if (e.key === 'Escape') {
        if (!editRowModal.classList.contains('hidden')) closeEditModal();
        if (!createStationModal.classList.contains('hidden')) closeCreateStationModal();
    }
});

document.getElementById('toggleColumnsBtn').addEventListener('click', () => {
    columnManagerPanel.classList.toggle('hidden');
});

document.getElementById('saveColumnsBtn').addEventListener('click', async () => {
    if (!activeList) return;
    const hiddenCols = [...document.querySelectorAll('.col-vis-chk')]
        .filter(chk => !chk.checked)
        .map(chk => chk.value);

    const res = await fetch(`${API_BASE}/lists/${activeList.id}/columns`, {
        method: 'PATCH',
        credentials: 'same-origin',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': csrfToken,
        },
        body: JSON.stringify({
            hidden_columns: hiddenCols,
            zero_out_hidden: zeroOutHiddenChk.checked,
        }),
    });
    const data = await res.json();
    if (res.ok) {
        showAlert('success', data.message || 'Columns updated.');
        columnManagerPanel.classList.add('hidden');
        await loadState(activeList.id);
    }
});

document.getElementById('deleteListBtn').addEventListener('click', async () => {
    if (!activeList) return;
    if (!confirm(`Delete "${activeList.title}" and all its rows?`)) return;
    const res = await fetch(`${API_BASE}/lists/${activeList.id}`, {
        method: 'DELETE',
        credentials: 'same-origin',
        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrfToken },
    });
    if (res.ok) {
        showAlert('success', 'List deleted.');
        await loadState();
    }
});

monthFilter.addEventListener('change', () => loadState());
listSelect.addEventListener('change', () => loadState(listSelect.value));
statusFilter.addEventListener('change', () => loadState(activeList?.id));

let searchTimer;
nodeSearch.addEventListener('input', () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => loadState(activeList?.id), 250);
});

loadState();
</script>
@endpush