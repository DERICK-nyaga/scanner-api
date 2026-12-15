@extends('layouts.app')

@section('title', 'Station Invoices')

@php($nonce = $cspNonce ?? '')
@php($nonceAttr = $nonce !== '' ? 'nonce="' . e($nonce) . '"' : '')

@push('head')
    <meta name="csrf-token" content="{{ csrf_token() }}">
@endpush

@section('content')
<div class="max-w-7xl mx-auto space-y-6 py-6 px-4 sm:px-6 lg:px-8">

    <!-- Active Station Banner -->
    <div class="bg-white rounded-xl shadow-sm border border-slate-200 px-6 py-4 flex flex-wrap items-center justify-between gap-3">
        <div>
            <span class="text-[11px] uppercase tracking-wider text-slate-400 font-semibold">Signed-In Workspace</span>
            <h1 id="stationHeaderName" class="text-lg font-semibold text-slate-800">Loading station...</h1>
        </div>
        <div class="flex items-center gap-2">
            <span id="roleBadge" class="hidden text-[11px] uppercase px-2.5 py-1 rounded-full bg-amber-50 text-amber-700 border border-amber-200 font-semibold"></span>
            <div id="stationHeaderMeta" class="text-xs px-3 py-1.5 rounded-full bg-blue-50 text-blue-700 font-medium">
                ...
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <!-- LEFT COLUMN: Upload Form -->
        <div class="lg:col-span-4 bg-white rounded-xl shadow-sm border border-slate-200 p-6 h-fit">
            <h2 class="text-base font-semibold mb-1 text-slate-800">Upload Invoice</h2>
            <p class="text-xs text-slate-500 mb-5">Submit an image/PDF or paste text invoice details for your station.</p>

            <div id="alertBox" class="hidden mb-4 rounded-lg p-3 text-xs"></div>

            <form id="invoiceForm" class="space-y-4" enctype="multipart/form-data">
                <div>
                    <label for="invoiceNumber" class="block text-xs font-medium text-slate-700 mb-1">
                        Invoice Number <span class="text-slate-400 font-normal">(auto-detected if blank)</span>
                    </label>
                    <input type="text" id="invoiceNumber" name="invoice_number" placeholder="e.g. AF-1024, BC-55, SBP-2026, SRNO"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:ring-2 focus:ring-blue-500 focus:outline-none">
                </div>

                <div>
                    <span class="block text-xs font-medium text-slate-700 mb-1.5">Format</span>
                    <div class="grid grid-cols-2 gap-2.5">
                        <label class="flex items-center gap-2 border rounded-lg p-2.5 cursor-pointer has-[:checked]:border-blue-600 has-[:checked]:bg-blue-50 transition-colors">
                            <input type="radio" name="input_type" value="image" checked class="text-blue-600 focus:ring-blue-500">
                            <span class="text-xs font-medium text-slate-700">Image / PDF</span>
                        </label>
                        <label class="flex items-center gap-2 border rounded-lg p-2.5 cursor-pointer has-[:checked]:border-blue-600 has-[:checked]:bg-blue-50 transition-colors">
                            <input type="radio" name="input_type" value="text" class="text-blue-600 focus:ring-blue-500">
                            <span class="text-xs font-medium text-slate-700">Text Invoice</span>
                        </label>
                    </div>
                </div>

                <div id="imageSection" class="space-y-2.5">
                    <label for="invoiceImage" class="block text-xs font-medium text-slate-700">
                        File (JPG, PNG, WEBP, PDF - max 10MB)
                    </label>
                    <input type="file" id="invoiceImage" name="invoice_image" accept=".jpg,.jpeg,.png,.webp,.pdf"
                        class="block w-full text-xs text-slate-600 border border-slate-300 rounded-lg bg-white cursor-pointer file:mr-3 file:py-2 file:px-3 file:rounded-l-lg file:border-0 file:text-xs file:font-medium file:bg-blue-50 file:text-blue-700 hover:file:bg-blue-100">
                    <img id="imagePreview" src="" alt="Preview" class="hidden max-h-48 rounded-lg border border-slate-200 object-contain">
                </div>

                <div id="textSection" class="hidden">
                    <label for="textContent" class="block text-xs font-medium text-slate-700 mb-1">Invoice Text Content</label>
                    <textarea id="textContent" name="text_content" rows="6"
                        placeholder="Paste County Government, Your Business, Paybill, Account, Bank/Revenue Accounts, SRNO/AF/BC/SBP, GRAND INVOICE TOTAL KES / Total cost KES / TOTAL..."
                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs text-slate-900 font-mono focus:ring-2 focus:ring-blue-500 focus:outline-none"></textarea>
                </div>

                <button type="submit" id="submitBtn"
                    class="w-full bg-blue-600 hover:bg-blue-700 disabled:opacity-50 text-white text-sm font-medium py-2.5 rounded-lg transition-colors shadow-sm cursor-pointer">
                    Save Invoice
                </button>
            </form>
        </div>

        <!-- RIGHT COLUMN: Station Invoice History & Admin Bulk Payment -->
        <div class="lg:col-span-8 bg-white rounded-xl shadow-sm border border-slate-200 p-6">
            <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                <div>
                    <h2 class="text-base font-semibold text-slate-800">Station Invoice History</h2>
                    <p class="text-xs text-slate-500">Extracted keywords, payment statuses, and confirmation receipts.</p>
                </div>
                <div class="flex items-center gap-2">
                    <button type="button" id="openMarkPaidBtn"
                        class="hidden text-xs px-3.5 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-medium shadow-sm transition-colors cursor-pointer">
                        Mark Selected as Paid (<span id="selectedCount">0</span>)
                    </button>
                    <button type="button" id="refreshBtn" class="text-xs px-3 py-1.5 rounded-lg border border-slate-300 text-slate-700 hover:bg-slate-50 transition-colors cursor-pointer">
                        Refresh
                    </button>
                </div>
            </div>

            <!-- Filters -->
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5 mb-4">
                <select id="filterPayment" class="rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs text-slate-900 bg-white focus:ring-2 focus:ring-blue-500 focus:outline-none">
                    <option value="">All Payment States</option>
                    <option value="pending">Pending</option>
                    <option value="paid">Paid</option>
                </select>
                <select id="filterType" class="rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs text-slate-900 bg-white focus:ring-2 focus:ring-blue-500 focus:outline-none">
                    <option value="">All Formats</option>
                    <option value="image">Image / PDF</option>
                    <option value="text">Text</option>
                </select>
                <input type="text" id="filterSearch" placeholder="Search AF/BC/SBP/SRNO #, Paybill, Bank, County..."
                    class="rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs text-slate-900 focus:ring-2 focus:ring-blue-500 focus:outline-none">
            </div>

            <!-- Table -->
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="border-b border-slate-200 text-[11px] uppercase text-slate-500">
                            <th id="selectAllHeader" class="hidden py-2 pr-2 w-8">
                                <input type="checkbox" id="selectAllCheckbox" class="rounded border-slate-300 text-emerald-600 focus:ring-emerald-500 cursor-pointer" title="Select all pending invoices">
                            </th>
                            <th class="py-2 pr-3 font-medium">Invoice &amp; Keywords</th>
                            <th class="py-2 pr-3 font-medium">Format / OCR</th>
                            <th class="py-2 pr-3 font-medium">Payment</th>
                            <th class="py-2 text-right font-medium">Action</th>
                        </tr>
                    </thead>
                    <tbody id="invoiceTableBody" class="divide-y divide-slate-100 text-xs">
                        <tr><td colspan="5" class="py-6 text-center text-slate-400">Loading invoices...</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Scrollable Side-by-Side Detail Modal -->
<div id="detailModal" class="hidden fixed inset-0 bg-slate-900/50 backdrop-blur-sm z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-xl max-w-5xl w-full max-h-[90vh] flex flex-col shadow-xl overflow-hidden">
        <div class="px-5 py-3.5 border-b border-slate-200 flex items-center justify-between shrink-0">
            <h3 id="modalTitle" class="font-semibold text-sm text-slate-800">Invoice Details</h3>
            <button type="button" id="closeModal" class="text-slate-400 hover:text-slate-700 text-xl leading-none transition-colors cursor-pointer">&times;</button>
        </div>
        <div id="modalBody" class="p-5 min-h-0 flex-1 overflow-y-auto space-y-4 text-xs"></div>
    </div>
</div>

<!-- Admin Mark-As-Paid Modal -->
<div id="markPaidModal" class="hidden fixed inset-0 bg-slate-900/50 backdrop-blur-sm z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-xl max-w-lg w-full shadow-xl overflow-hidden">
        <div class="px-5 py-3.5 border-b border-slate-200 flex items-center justify-between">
            <h3 class="font-semibold text-sm text-slate-800">Confirm Payment &amp; Attach Receipt Message</h3>
            <button type="button" id="closeMarkPaidModal" class="text-slate-400 hover:text-slate-700 text-xl leading-none cursor-pointer">&times;</button>
        </div>
        <form id="markPaidForm" class="p-5 space-y-4 text-xs">
            <div id="markPaidAlert" class="hidden rounded-lg p-2.5 bg-red-50 text-red-700 border border-red-200"></div>

            <div class="bg-slate-50 border border-slate-200 rounded-lg p-3">
                <div class="text-slate-500 mb-1">Selected Invoices:</div>
                <div id="markPaidSummary" class="font-medium text-slate-800"></div>
            </div>

            <div>
                <label for="paymentMessageInput" class="block font-medium text-slate-700 mb-1">
                    Payment Confirmation Message <span class="text-red-500">*</span>
                </label>
                <textarea id="paymentMessageInput" rows="5" required
                    placeholder="Paste M-Pesa confirmation SMS, Paybill transaction code, EFT reference, or payment confirmation note..."
                    class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs text-slate-900 font-mono focus:ring-2 focus:ring-emerald-500 focus:outline-none"></textarea>
            </div>

            <div class="flex items-center justify-end gap-2 pt-1">
                <button type="button" id="cancelMarkPaidBtn" class="px-3.5 py-2 rounded-lg border border-slate-300 text-slate-700 hover:bg-slate-50 cursor-pointer">
                    Cancel
                </button>
                <button type="submit" id="confirmMarkPaidBtn" class="px-4 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 text-white font-medium cursor-pointer">
                    Confirm &amp; Mark Paid
                </button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script {!! $nonceAttr !!}>
const API_BASE = '/api';
const getHeaders = (extra = {}) => ({
    'Accept': 'application/json',
    'X-Requested-With': 'XMLHttpRequest',
    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
    ...extra
});

const apiFetch = (url, options = {}) => fetch(url, {
    credentials: 'same-origin',
    ...options,
    headers: getHeaders(options.headers || {})
});

const stationHeaderName = document.getElementById('stationHeaderName');
const stationHeaderMeta = document.getElementById('stationHeaderMeta');
const roleBadge = document.getElementById('roleBadge');
const filterPayment = document.getElementById('filterPayment');
const filterType = document.getElementById('filterType');
const filterSearch = document.getElementById('filterSearch');
const invoiceTableBody = document.getElementById('invoiceTableBody');
const selectAllHeader = document.getElementById('selectAllHeader');
const selectAllCheckbox = document.getElementById('selectAllCheckbox');
const openMarkPaidBtn = document.getElementById('openMarkPaidBtn');
const selectedCountSpan = document.getElementById('selectedCount');

const form = document.getElementById('invoiceForm');
const imageSection = document.getElementById('imageSection');
const textSection = document.getElementById('textSection');
const invoiceImage = document.getElementById('invoiceImage');
const imagePreview = document.getElementById('imagePreview');
const alertBox = document.getElementById('alertBox');
const submitBtn = document.getElementById('submitBtn');

const detailModal = document.getElementById('detailModal');
const modalTitle = document.getElementById('modalTitle');
const modalBody = document.getElementById('modalBody');

const markPaidModal = document.getElementById('markPaidModal');
const markPaidForm = document.getElementById('markPaidForm');
const markPaidAlert = document.getElementById('markPaidAlert');
const markPaidSummary = document.getElementById('markPaidSummary');
const paymentMessageInput = document.getElementById('paymentMessageInput');
const confirmMarkPaidBtn = document.getElementById('confirmMarkPaidBtn');

let loadedInvoices = [];
let selectedInvoiceIds = new Set();
let isPrivilegedUser = ['admin', 'superadmin'].includes(window.LaravelUser?.role);
let activeBlobUrl = null;

const KEYWORD_LABELS = {
    county_government: 'County Gov',
    your_business: 'Your Business',
    invoice_number: 'Invoice #',
    paybill: 'Paybill',
    account_number: 'Account',
    bank_revenue_ac: 'Bank / Revenue A/C',
    total: 'Total',
};

const KENYAN_BANK_REGEX_PART = 'KCB|Kenya\\s+Commercial\\s+Bank|Equity|Euity|Co-?op(?:erative)?|Cooperative|Absa|Barclays|NCBA|Standard\\s*Chartered|Stanbic|I&M|DTB|Diamond\\s*Trust|Family\\s*Bank|Gulf\\s*African|Prime\\s*Bank|Sidian|Spire\\s*Bank|Kingdom\\s*Bank|Premier\\s*Bank|Housing\\s*Finance|HF\\s*Bank|Victoria\\s*Commercial|Guardian\\s*Bank|Mayfair\\s*Bank|Credit\\s*Bank|Consolidated\\s*Bank|Development\\s*Bank|Middle\\s*East\\s*Bank|Paramount\\s*Bank|Habib\\s*Bank|Bank\\s*of\\s*Africa|BOA|Bank\\s*of\\s*Baroda|Bank\\s*of\\s*India|Citibank|Citi|Ecobank|Access\\s*Bank|UBA|DIB\\s*Bank|Dubai\\s*Islamic|SBM\\s*Bank|ABC\\s*Bank|African\\s*Banking';

function showAlert(type, message) {
    alertBox.className = 'mb-4 rounded-lg p-3 text-xs ' + (
        type === 'success'
            ? 'bg-emerald-50 text-emerald-800 border border-emerald-200'
            : 'bg-red-50 text-red-800 border border-red-200'
    );
    alertBox.textContent = message;
    alertBox.classList.remove('hidden');
}

function escapeHtml(str) {
    return String(str ?? '').replace(/[&<>"']/g, m => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
    }[m]));
}

function escapeRegExp(str) {
    return String(str).replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
}

function highlightKeywordText(rawText, keywords = {}) {
    let html = escapeHtml(rawText ?? '');
    if (!html.trim()) return html;

    const highlights = [];

    if (keywords && typeof keywords === 'object') {
        if (keywords.invoice_number) {
            highlights.push({
                pattern: new RegExp(escapeRegExp(escapeHtml(keywords.invoice_number)), 'gi'),
                cls: 'bg-sky-200 text-sky-950 font-semibold px-1 rounded'
            });
        }
        if (keywords.total) {
            highlights.push({
                pattern: new RegExp(escapeRegExp(escapeHtml(keywords.total)), 'gi'),
                cls: 'bg-emerald-200 text-emerald-950 font-semibold px-1 rounded'
            });
        }
        if (keywords.paybill) {
            highlights.push({
                pattern: new RegExp(escapeRegExp(escapeHtml(keywords.paybill)), 'gi'),
                cls: 'bg-amber-200 text-amber-950 font-semibold px-1 rounded'
            });
        }
        if (keywords.account_number) {
            highlights.push({
                pattern: new RegExp(escapeRegExp(escapeHtml(keywords.account_number)), 'gi'),
                cls: 'bg-amber-200 text-amber-950 font-semibold px-1 rounded'
            });
        }
        if (keywords.bank_revenue_ac) {
            String(keywords.bank_revenue_ac).split('|').forEach(entry => {
                const trimmed = entry.trim();
                const numMatch = trimmed.match(/([A-Z0-9-]{4,25})$/i);
                const target = numMatch ? numMatch[1] : trimmed;
                if (target) {
                    highlights.push({
                        pattern: new RegExp(escapeRegExp(escapeHtml(target)), 'gi'),
                        cls: 'bg-amber-200 text-amber-950 font-semibold px-1 rounded'
                    });
                }
            });
        }
        if (keywords.your_business) {
            highlights.push({
                pattern: new RegExp(escapeRegExp(escapeHtml(keywords.your_business)), 'gi'),
                cls: 'bg-indigo-200 text-indigo-950 font-semibold px-1 rounded'
            });
        }
        if (keywords.county_government) {
            highlights.push({
                pattern: new RegExp(escapeRegExp(escapeHtml(keywords.county_government)), 'gi'),
                cls: 'bg-purple-200 text-purple-950 font-semibold px-1 rounded'
            });
        }
    }

    const labelPatterns = [
        { pattern: /\b(County\s+Government)\b/gi, cls: 'bg-purple-100 text-purple-900 font-semibold px-1 rounded' },
        { pattern: /\b(Your\s+Business)\b/gi, cls: 'bg-indigo-100 text-indigo-900 font-semibold px-1 rounded' },
        { pattern: /\b(GRAND\s+INVOICE\s+TOTAL(?:\s+KES)?|TOTAL\s+COST(?:\s+KES)?|(?:Grand\s+|Sub)?Total(?:\s+Amount|\s+Due|\s+Payable|\s+Cost)?)\b/gi, cls: 'bg-emerald-100 text-emerald-900 font-semibold px-1 rounded' },
        { pattern: new RegExp(`\\b(${KENYAN_BANK_REGEX_PART}|Pay\\s*bill|Revenue\\s*Accounts?|Bank\\s*Revenue\\s*(?:A\\/C|Account|Acc)|Account\\s*(?:No|Number)?|SRNO\\.?)\\b`, 'gi'), cls: 'bg-amber-100 text-amber-900 font-semibold px-1 rounded' },
        { pattern: /\b((?:AF|BC|SBP)[-\/\s]?[A-Z0-9-]+)\b/gi, cls: 'bg-sky-200 text-sky-950 font-semibold px-1 rounded' },
    ];

    for (const item of [...highlights, ...labelPatterns]) {
        html = html.replace(/(<mark\b[^>]*>.*?<\/mark>)|([^<]+)/gs, (match, markTag, textChunk) => {
            if (markTag) return markTag;
            return textChunk.replace(item.pattern, m => `<mark class="${item.cls}">${m}</mark>`);
        });
    }

    return html;
}

/**
 * Right-side summary panel containing ONLY Invoice Number, Amount (Total), and Bank Accounts / Paybill.
 */
function renderRightSideKeySummary(inv) {
    const kw = (inv.extracted_keywords && typeof inv.extracted_keywords === 'object') ? inv.extracted_keywords : {};
    const invoiceNo = inv.invoice_number || kw.invoice_number || 'Not detected';
    const amount = kw.total ? `KES ${kw.total}` : 'Not detected';

    const bankParts = [];
    if (kw.paybill) {
        bankParts.push(`<div><span class="text-slate-400">Paybill:</span> <span class="font-semibold text-slate-900">${escapeHtml(kw.paybill)}</span></div>`);
    }
    if (kw.account_number) {
        bankParts.push(`<div><span class="text-slate-400">Account:</span> <span class="font-semibold text-slate-900">${escapeHtml(kw.account_number)}</span></div>`);
    }
    if (kw.bank_revenue_ac) {
        String(kw.bank_revenue_ac).split('|').forEach(line => {
            const cleanLine = line.trim();
            if (cleanLine) {
                bankParts.push(`<div class="font-semibold text-slate-900 break-words">${escapeHtml(cleanLine)}</div>`);
            }
        });
    }

    const bankHtml = bankParts.length
        ? `<div class="space-y-1.5">${bankParts.join('')}</div>`
        : `<span class="text-slate-400 italic">Not detected</span>`;

    return `
        <div class="bg-slate-50 border border-slate-200 rounded-xl p-4 space-y-3.5 h-fit sticky top-0">
            <div class="border-b border-slate-200 pb-2">
                <h4 class="text-[11px] font-bold uppercase tracking-wider text-slate-600">Extracted Payment Details</h4>
            </div>

            <div class="bg-white border border-sky-200 rounded-lg p-3">
                <div class="text-[10px] uppercase font-semibold text-sky-700 mb-0.5">Invoice Number</div>
                <div class="text-sm font-bold text-slate-900 font-mono break-all">${escapeHtml(invoiceNo)}</div>
            </div>

            <div class="bg-white border border-emerald-200 rounded-lg p-3">
                <div class="text-[10px] uppercase font-semibold text-emerald-700 mb-0.5">Amount (Total)</div>
                <div class="text-sm font-bold text-emerald-900 font-mono">${escapeHtml(amount)}</div>
            </div>

            <div class="bg-white border border-amber-200 rounded-lg p-3">
                <div class="text-[10px] uppercase font-semibold text-amber-700 mb-1">Bank Accounts / Paybill</div>
                <div class="text-xs font-mono">${bankHtml}</div>
            </div>
        </div>
    `;
}

function renderCompactTableBadges(keywords) {
    if (!keywords || typeof keywords !== 'object') return '';
    const entries = Object.entries(keywords).filter(([, val]) => val !== null && String(val).trim() !== '');
    if (!entries.length) return '';

    return `<div class="flex flex-wrap gap-1 mt-1.5">` + entries.map(([k, v]) => {
        const label = KEYWORD_LABELS[k] || k;
        return `<span class="inline-flex items-center px-1.5 py-0.5 rounded bg-slate-100 text-slate-700 border border-slate-200 text-[10px]">
            <span class="text-slate-400 mr-1">${escapeHtml(label)}:</span><strong class="font-medium">${escapeHtml(v)}</strong>
        </span>`;
    }).join('') + `</div>`;
}

function updateSelectionUI() {
    if (!isPrivilegedUser) {
        selectAllHeader.classList.add('hidden');
        openMarkPaidBtn.classList.add('hidden');
        return;
    }

    selectAllHeader.classList.remove('hidden');
    selectedCountSpan.textContent = String(selectedInvoiceIds.size);
    openMarkPaidBtn.classList.toggle('hidden', selectedInvoiceIds.size === 0);

    const selectableRows = loadedInvoices.filter(i => i.payment_status !== 'paid');
    selectAllCheckbox.checked = selectableRows.length > 0 && selectableRows.every(i => selectedInvoiceIds.has(i.id));
}

function closeDetailModal() {
    detailModal.classList.add('hidden');
    if (activeBlobUrl) {
        URL.revokeObjectURL(activeBlobUrl);
        activeBlobUrl = null;
    }
}

async function loadCurrentStation() {
    try {
        const res = await apiFetch(`${API_BASE}/user-context`);
        if (!res.ok) throw new Error();
        const ctx = await res.json();

        isPrivilegedUser = ['admin', 'superadmin'].includes(ctx.role);
        stationHeaderName.textContent = ctx.name || 'Active Station';
        stationHeaderMeta.textContent = ctx.station_id
            ? `Station ID #${ctx.station_id}`
            : 'No Active Station';

        if (ctx.role) {
            roleBadge.textContent = ctx.role;
            roleBadge.classList.remove('hidden');
        }

        updateSelectionUI();

        if (!ctx.station_id) {
            showAlert('error', 'No active station is assigned to your current workspace session.');
        }
    } catch {
        stationHeaderName.textContent = 'Unauthenticated Session';
        stationHeaderMeta.textContent = 'Session expired';
        showAlert('error', 'Unable to verify signed-in workspace session. Please refresh or log in again.');
    }
}

async function loadInvoices() {
    const params = new URLSearchParams();
    if (filterPayment.value) params.set('payment_status', filterPayment.value);
    if (filterType.value) params.set('input_type', filterType.value);
    if (filterSearch.value.trim()) params.set('search', filterSearch.value.trim());

    try {
        const res = await apiFetch(`${API_BASE}/invoices?${params.toString()}`);
        if (!res.ok) throw new Error();
        const payload = await res.json();
        loadedInvoices = payload.data ?? [];

        const validPendingIds = new Set(loadedInvoices.filter(i => i.payment_status !== 'paid').map(i => i.id));
        selectedInvoiceIds = new Set([...selectedInvoiceIds].filter(id => validPendingIds.has(id)));
        updateSelectionUI();

        const colSpan = isPrivilegedUser ? 5 : 4;
        if (!loadedInvoices.length) {
            invoiceTableBody.innerHTML = `<tr><td colspan="${colSpan}" class="py-6 text-center text-slate-400">No invoices recorded yet.</td></tr>`;
            return;
        }

        invoiceTableBody.innerHTML = loadedInvoices.map(inv => {
            const isPaid = inv.payment_status === 'paid';
            const typeBadge = inv.input_type === 'text'
                ? '<span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700">Text</span>'
                : `<span class="px-2 py-0.5 rounded bg-blue-50 text-blue-700">File</span>
                   <div class="mt-0.5 text-[10px] text-slate-500">OCR: ${escapeHtml(inv.ocr_status)}</div>`;

            const paymentBadge = isPaid
                ? `<span class="inline-flex items-center px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 font-semibold text-[11px]">Paid</span>
                   ${inv.payment_message ? '<div class="text-[10px] text-emerald-600 mt-0.5">Receipt attached</div>' : ''}`
                : `<span class="inline-flex items-center px-2 py-0.5 rounded-full bg-amber-50 text-amber-700 border border-amber-200 font-semibold text-[11px]">Pending</span>`;

            const checkboxCell = isPrivilegedUser
                ? `<td class="py-3 pr-2 align-top">
                    ${isPaid
                        ? '<span class="text-emerald-600 text-xs" title="Already paid">&#10003;</span>'
                        : `<input type="checkbox" data-select-invoice="${inv.id}" ${selectedInvoiceIds.has(inv.id) ? 'checked' : ''}
                            class="rounded border-slate-300 text-emerald-600 focus:ring-emerald-500 cursor-pointer">`
                    }
                   </td>`
                : '';

            const stationTag = isPrivilegedUser && inv.station?.name
                ? `<span class="ml-1.5 text-[10px] px-1.5 py-0.5 rounded bg-indigo-50 text-indigo-700">${escapeHtml(inv.station.name)}</span>`
                : '';

            return `
                <tr class="hover:bg-slate-50 transition-colors">
                    ${checkboxCell}
                    <td class="py-3 pr-3 align-top">
                        <div class="font-medium text-slate-800">
                            ${escapeHtml(inv.invoice_number || `Invoice #${inv.id}`)}${stationTag}
                        </div>
                        <div class="text-[11px] text-slate-400">${new Date(inv.created_at).toLocaleString()}</div>
                        ${renderCompactTableBadges(inv.extracted_keywords)}
                    </td>
                    <td class="py-3 pr-3 align-top">${typeBadge}</td>
                    <td class="py-3 pr-3 align-top">${paymentBadge}</td>
                    <td class="py-3 text-right align-top">
                        <button type="button" data-view-invoice="${inv.id}"
                            class="text-blue-600 hover:underline font-medium focus:outline-none cursor-pointer">
                            ${isPaid ? 'View & Receipt' : 'View'}
                        </button>
                    </td>
                </tr>
            `;
        }).join('');
    } catch {
        const colSpan = isPrivilegedUser ? 5 : 4;
        invoiceTableBody.innerHTML = `<tr><td colspan="${colSpan}" class="py-6 text-center text-red-500">Failed to load invoices.</td></tr>`;
    }
}

async function openInvoice(id) {
    const inv = loadedInvoices.find(i => i.id === Number(id));
    if (!inv) return;

    if (activeBlobUrl) {
        URL.revokeObjectURL(activeBlobUrl);
        activeBlobUrl = null;
    }

    const isPaid = inv.payment_status === 'paid';
    modalTitle.textContent = inv.invoice_number || `Invoice #${inv.id}`;
    modalBody.innerHTML = '<p class="text-slate-400">Loading content...</p>';
    detailModal.classList.remove('hidden');

    let html = `
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2 bg-slate-50 p-3 rounded-lg border border-slate-200">
            <div><span class="text-slate-400">Station:</span> <span class="font-medium text-slate-800">${escapeHtml(inv.station?.name ?? '-')}</span></div>
            <div><span class="text-slate-400">OCR Status:</span> <span class="font-medium text-slate-800">${escapeHtml(inv.ocr_status)}</span></div>
            <div>
                <span class="text-slate-400">Payment:</span>
                ${isPaid
                    ? '<span class="font-semibold text-emerald-700">Paid</span>'
                    : '<span class="font-semibold text-amber-700">Pending</span>'}
            </div>
        </div>
    `;

    if (isPaid) {
        html += `
            <div class="bg-emerald-50 border border-emerald-200 rounded-lg p-3.5 space-y-1.5">
                <div class="flex items-center justify-between">
                    <span class="text-[11px] font-semibold uppercase tracking-wider text-emerald-800">Payment Confirmation Message</span>
                    ${inv.paid_at ? `<span class="text-[11px] text-emerald-700">${new Date(inv.paid_at).toLocaleString()}</span>` : ''}
                </div>
                <pre class="whitespace-pre-wrap bg-white border border-emerald-200 text-slate-800 p-2.5 rounded font-mono text-xs max-h-40 overflow-y-auto">${escapeHtml(inv.payment_message || 'Marked as paid by administrator.')}</pre>
            </div>
        `;
    }

    const rawDisplayText = inv.input_type === 'text' ? (inv.text_content || '') : (inv.ocr_text || '');
    const highlightedHtml = highlightKeywordText(rawDisplayText, inv.extracted_keywords);
    const leftHeading = inv.input_type === 'text' ? 'Full Text Content (Keywords Highlighted)' : 'Full Extracted OCR Text (Keywords Highlighted)';

    html += `
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 items-start">
            <div class="lg:col-span-7 space-y-1.5">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="font-medium text-slate-700">${leftHeading}</span>
                    <div class="flex items-center gap-1.5 text-[10px]">
                        <span class="px-1.5 py-0.5 rounded bg-sky-200 text-sky-950 font-medium">Invoice #</span>
                        <span class="px-1.5 py-0.5 rounded bg-emerald-200 text-emerald-950 font-medium">Total</span>
                        <span class="px-1.5 py-0.5 rounded bg-amber-200 text-amber-950 font-medium">Paybill / Bank</span>
                    </div>
                </div>
                ${rawDisplayText
                    ? `<pre class="whitespace-pre-wrap bg-slate-50 border border-slate-200 text-slate-800 p-3 rounded-lg font-mono text-xs max-h-64 overflow-y-auto leading-relaxed">${highlightedHtml}</pre>`
                    : `<div class="bg-slate-50 border border-slate-200 rounded-lg p-3 text-slate-400 italic">No extracted text available yet.</div>`
                }
            </div>

            <div class="lg:col-span-5">
                ${renderRightSideKeySummary(inv)}
            </div>
        </div>
    `;

    if (inv.input_type !== 'text' && inv.file_url) {
        try {
            const fileRes = await apiFetch(inv.file_url);
            if (!fileRes.ok) throw new Error();
            const blob = await fileRes.blob();
            activeBlobUrl = URL.createObjectURL(blob);

            html += `
                <div class="space-y-2 pt-2 border-t border-slate-200">
                    <div class="flex items-center justify-between">
                        <span class="font-medium text-slate-700">Original Document</span>
                        <a href="${activeBlobUrl}" target="_blank" rel="noopener"
                           class="text-blue-600 hover:underline text-[11px] font-medium">
                            Open in new tab
                        </a>
                    </div>
            `;

            if (inv.mime_type === 'application/pdf') {
                html += `<iframe src="${activeBlobUrl}" class="w-full h-[55vh] rounded-lg border border-slate-200"></iframe>`;
            } else {
                html += `
                    <div class="max-h-[55vh] overflow-auto rounded-lg border border-slate-200 bg-slate-50 p-2">
                        <img src="${activeBlobUrl}" alt="Invoice" class="w-full h-auto mx-auto rounded">
                    </div>
                `;
            }

            html += `</div>`;
        } catch {
            html += `<p class="text-red-500">Unable to load protected file preview.</p>`;
        }
    }

    modalBody.innerHTML = html;
}

// Table Click & Checkbox Delegation
invoiceTableBody.addEventListener('click', e => {
    const viewBtn = e.target.closest('[data-view-invoice]');
    if (viewBtn) {
        openInvoice(viewBtn.dataset.viewInvoice);
    }
});

invoiceTableBody.addEventListener('change', e => {
    const checkbox = e.target.closest('[data-select-invoice]');
    if (!checkbox) return;
    const id = Number(checkbox.dataset.selectInvoice);
    if (checkbox.checked) {
        selectedInvoiceIds.add(id);
    } else {
        selectedInvoiceIds.delete(id);
    }
    updateSelectionUI();
});

selectAllCheckbox.addEventListener('change', () => {
    const pendingInvoices = loadedInvoices.filter(i => i.payment_status !== 'paid');
    if (selectAllCheckbox.checked) {
        pendingInvoices.forEach(i => selectedInvoiceIds.add(i.id));
    } else {
        pendingInvoices.forEach(i => selectedInvoiceIds.delete(i.id));
    }
    loadInvoices();
});

// Admin Mark-As-Paid Modal Logic
openMarkPaidBtn.addEventListener('click', () => {
    if (!selectedInvoiceIds.size) return;
    const selectedList = loadedInvoices
        .filter(i => selectedInvoiceIds.has(i.id))
        .map(i => i.invoice_number || `Invoice #${i.id}`);

    markPaidSummary.textContent = `${selectedList.length} invoice(s): ${selectedList.join(', ')}`;
    markPaidAlert.classList.add('hidden');
    paymentMessageInput.value = '';
    markPaidModal.classList.remove('hidden');
});

function closeMarkPaidModal() {
    markPaidModal.classList.add('hidden');
}

document.getElementById('closeMarkPaidModal').addEventListener('click', closeMarkPaidModal);
document.getElementById('cancelMarkPaidBtn').addEventListener('click', closeMarkPaidModal);

markPaidForm.addEventListener('submit', async e => {
    e.preventDefault();
    markPaidAlert.classList.add('hidden');
    confirmMarkPaidBtn.disabled = true;
    confirmMarkPaidBtn.textContent = 'Saving...';

    try {
        const res = await apiFetch(`${API_BASE}/invoices/mark-paid`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                invoice_ids: [...selectedInvoiceIds],
                payment_message: paymentMessageInput.value,
            }),
        });
        const data = await res.json();

        if (!res.ok) {
            const msg = data.errors ? Object.values(data.errors).flat()[0] : (data.message || 'Failed to mark invoices as paid.');
            markPaidAlert.textContent = msg;
            markPaidAlert.classList.remove('hidden');
            return;
        }

        selectedInvoiceIds.clear();
        closeMarkPaidModal();
        showAlert('success', data.message || 'Selected invoices marked as paid.');
        loadInvoices();
    } catch {
        markPaidAlert.textContent = 'Network error while updating payment status.';
        markPaidAlert.classList.remove('hidden');
    } finally {
        confirmMarkPaidBtn.disabled = false;
        confirmMarkPaidBtn.textContent = 'Confirm & Mark Paid';
    }
});

// Form Toggles & Submission
document.querySelectorAll('input[name="input_type"]').forEach(r => {
    r.addEventListener('change', e => {
        const isImage = e.target.value === 'image';
        imageSection.classList.toggle('hidden', !isImage);
        textSection.classList.toggle('hidden', isImage);
    });
});

invoiceImage.addEventListener('change', () => {
    const file = invoiceImage.files[0];
    if (file && file.type.startsWith('image/')) {
        imagePreview.src = URL.createObjectURL(file);
        imagePreview.classList.remove('hidden');
    } else {
        imagePreview.classList.add('hidden');
    }
});

form.addEventListener('submit', async e => {
    e.preventDefault();
    alertBox.classList.add('hidden');
    submitBtn.disabled = true;
    submitBtn.textContent = 'Saving...';

    const formData = new FormData(form);
    if (formData.get('input_type') === 'image') {
        formData.delete('text_content');
    } else {
        formData.delete('invoice_image');
    }

    try {
        const res = await apiFetch(`${API_BASE}/invoices`, {
            method: 'POST',
            body: formData
        });
        const data = await res.json();

        if (!res.ok) {
            const msg = data.errors ? Object.values(data.errors).flat()[0] : (data.message || 'Upload failed.');
            showAlert('error', msg);
            return;
        }

        showAlert('success', 'Invoice saved for your station.');
        document.getElementById('invoiceNumber').value = '';
        document.getElementById('textContent').value = '';
        invoiceImage.value = '';
        imagePreview.classList.add('hidden');
        loadInvoices();
    } catch {
        showAlert('error', 'Network error while saving invoice.');
    } finally {
        submitBtn.disabled = false;
        submitBtn.textContent = 'Save Invoice';
    }
});

let searchTimer;
filterSearch.addEventListener('input', () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(loadInvoices, 300);
});
filterPayment.addEventListener('change', loadInvoices);
filterType.addEventListener('change', loadInvoices);
document.getElementById('refreshBtn').addEventListener('click', loadInvoices);
document.getElementById('closeModal').addEventListener('click', closeDetailModal);
detailModal.addEventListener('click', e => {
    if (e.target === detailModal) closeDetailModal();
});
document.addEventListener('keydown', e => {
    if (e.key === 'Escape') {
        if (!detailModal.classList.contains('hidden')) closeDetailModal();
        if (!markPaidModal.classList.contains('hidden')) closeMarkPaidModal();
    }
});

loadCurrentStation();
loadInvoices();
</script>
@endpush