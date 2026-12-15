@extends('layouts.app')

@section('title', 'JumiaPayPost Package & Aging Tracker')

@section('content')
<script src="https://cdn.sheetjs.com/xlsx-0.20.2/package/dist/xlsx.full.min.js"></script>

<style>
  .tag { display: inline-flex; align-items: center; padding: 2px 8px; border-radius: 9999px; font-size: 0.7rem; font-weight: 600; border: 1px solid transparent; white-space: nowrap; }
  .tag-kw { background: #dcfce7; color: #166534; border-color: #bbf7d0; }
  .tag-id { background: #dbeafe; color: #1e40af; border-color: #bfdbfe; }
  .tag-age { background: #fee2e2; color: #991b1b; border-color: #fecaca; }
  .tag-jpp { background: #ffedd5; color: #c2410c; border-color: #fed7aa; }
  .tag-sent { background: #f3f4f6; color: #374151; border-color: #e5e7eb; }

  .tab-btn.active { background-color: #f68b1e !important; color: #ffffff !important; box-shadow: 0 1px 2px rgba(0,0,0,0.05); }
  #tableBody tr:not(:only-child):hover { background-color: #f8fafc; }

  @media print {
    body * { visibility: hidden; }
    body.printing-modal #reportModal,
    body.printing-modal #reportModal .print-area,
    body.printing-modal #reportModal .print-area * {
      visibility: visible;
    }
    body.printing-modal #reportModal {
      position: absolute;
      inset: 0;
      background: #fff !important;
      padding: 0 !important;
      display: block !important;
    }
    body.printing-modal #reportModal .modal-card {
      box-shadow: none !important;
      max-width: 100% !important;
      width: 100% !important;
      padding: 0 !important;
      max-height: none !important;
      overflow: visible !important;
    }
    body.printing-modal #reportModal .print-area {
      overflow: visible !important;
      border: none !important;
    }
    body:not(.printing-modal) #mainTableContainer,
    body:not(.printing-modal) #mainTableContainer * {
      visibility: visible;
    }
    body:not(.printing-modal) #mainTableContainer {
      position: absolute;
      left: 0;
      top: 0;
      width: 100%;
      box-shadow: none !important;
      border: none !important;
    }
    .no-print { display: none !important; }
    table { font-size: 10px !important; width: 100% !important; }
  }
</style>

<div class="max-w-7xl mx-auto py-6 px-4 sm:px-6 lg:px-8">

  {{-- Header --}}
  <header class="flex flex-col md:flex-row md:justify-between md:items-center bg-white p-6 rounded-2xl shadow-sm border border-gray-200 mb-6 gap-4">
    <div>
      <h1 class="m-0 text-2xl font-extrabold flex items-center gap-3 text-gray-900 tracking-tight">
        <span style="background-color: #f68b1e; color: #ffffff;" class="px-3 py-1.5 rounded-lg text-sm font-bold shadow-sm inline-block whitespace-nowrap">
          JumiaPayPost
        </span>
        Package &amp; Aging Checker
      </h1>
      <p class="text-gray-500 text-sm mt-2">Upload your masterlist (.csv, .xlsx, .xls) to detect picked, paid, ID/Passport, and 7+ day aging packages.</p>
    </div>
    <div class="flex items-center gap-3 flex-wrap">
      <input type="file" id="fileInput" accept=".csv,.xlsx,.xls,.tsv,.txt"
        class="block w-full md:w-auto text-sm text-gray-500 file:mr-4 file:py-2.5 file:px-4 file:rounded-lg file:border-0 file:text-sm file:font-semibold file:bg-orange-50 file:text-orange-700 hover:file:bg-orange-100 cursor-pointer border border-gray-200 rounded-lg bg-gray-50 transition-colors" />
      <button type="button" onclick="toggleMapper()"
        class="px-4 py-2.5 rounded-lg font-semibold text-sm bg-white border border-gray-300 text-gray-700 hover:bg-gray-100 shadow-sm transition-all">
        Column Mapping
      </button>
      <button type="button" onclick="clearLocalCache()"
        class="px-4 py-2.5 rounded-lg font-semibold text-sm bg-white border border-gray-300 text-gray-700 hover:bg-gray-100 shadow-sm transition-all">
        Clear Cache
      </button>
    </div>
  </header>

  {{-- Upload Status Feedback Banner --}}
  <div id="statusBanner" class="hidden mb-6 p-4 rounded-xl border text-sm font-medium"></div>

  {{-- Custom Column Header Mapping --}}
  <div id="mapperPanel" class="hidden bg-white p-6 rounded-2xl mb-6 shadow-sm border border-gray-200">
    <strong class="text-gray-900 text-lg block mb-4">Masterlist Column Mapping <span class="text-sm font-normal text-gray-500">(Pre-matched to your exact sheet headers)</span></strong>
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6 gap-4">
      <div>
        <label class="block text-xs font-bold text-gray-700 mb-1.5 uppercase tracking-wide">Tracking #</label>
        <input type="text" id="mapTracking" value="tracking #,tracking,airway bill number,order number"
          class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm text-gray-900" />
      </div>
      <div>
        <label class="block text-xs font-bold text-gray-700 mb-1.5 uppercase tracking-wide">Client First Name</label>
        <input type="text" id="mapCustomer" value="client name,customer,recipient"
          class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm text-gray-900" />
      </div>
      <div>
        <label class="block text-xs font-bold text-gray-700 mb-1.5 uppercase tracking-wide">Client Last Name</label>
        <input type="text" id="mapLastName" value="client last name,last name,surname"
          class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm text-gray-900" />
      </div>
      <div>
        <label class="block text-xs font-bold text-gray-700 mb-1.5 uppercase tracking-wide">Payment Method</label>
        <input type="text" id="mapPayment" value="payment method,payment,service code description,service code"
          class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm text-gray-900" />
      </div>
      <div>
        <label class="block text-xs font-bold text-gray-700 mb-1.5 uppercase tracking-wide">Receive Date</label>
        <input type="text" id="mapDate" value="receive date,package date #,order date,schedule date"
          class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm text-gray-900" />
      </div>
      <div>
        <label class="block text-xs font-bold text-gray-700 mb-1.5 uppercase tracking-wide">Notes</label>
        <input type="text" id="mapNotes" value="notes,remark,comment"
          class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm text-gray-900" />
      </div>
    </div>
  </div>

  {{-- Summary Cards --}}
  <div class="grid grid-cols-1 md:grid-cols-3 gap-5 mb-6">
    <div class="bg-white p-6 rounded-2xl shadow-sm border border-gray-200" style="border-left: 4px solid #f97316;">
      <h3 class="m-0 mb-2 text-xs font-bold text-gray-600 uppercase tracking-wider">Total Stored Packages</h3>
      <div class="text-4xl font-black text-gray-900" id="statTotal">0</div>
    </div>
    <div class="bg-white p-6 rounded-2xl shadow-sm border border-gray-200" style="border-left: 4px solid #22c55e;">
      <h3 class="m-0 mb-2 text-xs font-bold text-gray-600 uppercase tracking-wider">Picked / Paid / ID Matched</h3>
      <div class="text-4xl font-black text-gray-900" id="statMatched">0</div>
    </div>
    <div class="bg-white p-6 rounded-2xl shadow-sm border border-gray-200" style="border-left: 4px solid #ef4444;">
      <h3 class="m-0 mb-2 text-xs font-bold text-gray-600 uppercase tracking-wider">Aging (7+ Days)</h3>
      <div class="text-4xl font-black text-gray-900" id="statAging">0</div>
    </div>
  </div>

  {{-- Filter Tabs, JumiaPayPost Check Toggle & Actions --}}
  <div class="controls bg-white p-4 rounded-2xl shadow-sm border border-gray-200 mb-6 flex flex-col xl:flex-row xl:justify-between xl:items-center gap-4">
    <div class="flex gap-2 flex-wrap items-center">
      <button type="button" class="tab-btn active px-4 py-2.5 rounded-lg font-bold text-sm text-gray-600 hover:bg-gray-100 transition-colors"
        onclick="setFilter('matched', this)">Matched Notes (PKD / Paid / ID)</button>
      <button type="button" class="tab-btn px-4 py-2.5 rounded-lg font-bold text-sm text-gray-600 hover:bg-gray-100 transition-colors"
        onclick="setFilter('aging', this)">7+ Days Aging</button>
      <button type="button" class="tab-btn px-4 py-2.5 rounded-lg font-bold text-sm text-gray-600 hover:bg-gray-100 transition-colors"
        onclick="setFilter('all', this)">All Packages</button>

      {{-- JumiaPayPost Check Toggle Button --}}
      <div class="border-l border-gray-200 pl-3 ml-1">
        <label class="inline-flex items-center gap-2.5 px-3.5 py-2 rounded-lg border border-orange-200 bg-orange-50/70 cursor-pointer select-none hover:bg-orange-100/70 transition-colors">
          <input type="checkbox" id="jppOnlyToggle" onchange="toggleJumiaPayPostOnly()"
            class="w-4 h-4 rounded text-orange-600 border-gray-300 focus:ring-orange-500 cursor-pointer accent-orange-500" />
          <span class="text-sm font-bold text-orange-900">JumiaPayPost Only</span>
          <span id="jppCountBadge" class="text-xs font-extrabold px-2 py-0.5 rounded-full bg-orange-500 text-white">0</span>
        </label>
      </div>
    </div>

    <div class="flex flex-wrap items-center gap-2">
      <div class="flex gap-2 border-r border-gray-200 pr-2 mr-1">
        <button type="button" onclick="exportCSV('matched')"
          class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg font-semibold text-xs bg-white border border-gray-300 text-gray-700 hover:bg-gray-50 shadow-sm">
          CSV (Matched)
        </button>
        <button type="button" onclick="exportCSV('aging')"
          class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg font-semibold text-xs bg-white border border-gray-300 text-gray-700 hover:bg-gray-50 shadow-sm">
          CSV (7+ Days)
        </button>
      </div>

      <div class="flex gap-2">
        <button type="button" onclick="openReportModal('matched')"
          class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg font-bold text-xs shadow-sm" style="background-color: #f68b1e; color: #ffffff;">
          Report (Matched)
        </button>
        <button type="button" onclick="openReportModal('aging')"
          class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg font-bold text-xs shadow-sm" style="background-color: #1f2937; color: #ffffff;">
          Report (7+ Days)
        </button>
        <button type="button" onclick="printMainTable()"
          class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg font-semibold text-xs bg-white border border-gray-300 text-gray-700 hover:bg-gray-50 shadow-sm">
          Print
        </button>
      </div>
    </div>
  </div>

  {{-- Search Bar --}}
  <div class="relative mb-6">
    <input type="text" id="searchInput"
      class="block w-full px-4 py-3 border border-gray-300 rounded-xl bg-white placeholder-gray-400 text-gray-900 focus:outline-none focus:ring-2 focus:ring-orange-500 sm:text-sm shadow-sm"
      placeholder="Search by Tracking #, Client Name, Payment Method, Hub, Notes, or ID..." onkeyup="renderTable()" />
  </div>

  {{-- Main Data Table --}}
  <div id="mainTableContainer" class="bg-white rounded-2xl shadow-sm border border-gray-200 overflow-hidden">
    <div class="overflow-x-auto">
      <table class="w-full border-collapse text-left text-sm whitespace-nowrap">
        <thead class="bg-gray-50 border-b border-gray-200">
          <tr>
            <th class="px-5 py-4 font-bold text-gray-600 text-xs uppercase tracking-wider">Tracking #</th>
            <th class="px-5 py-4 font-bold text-gray-600 text-xs uppercase tracking-wider">Client</th>
            <th class="px-5 py-4 font-bold text-gray-600 text-xs uppercase tracking-wider">Payment Method</th>
            <th class="px-5 py-4 font-bold text-gray-600 text-xs uppercase tracking-wider">Hub / Status</th>
            <th class="px-5 py-4 font-bold text-gray-600 text-xs uppercase tracking-wider">Receive Date</th>
            <th class="px-5 py-4 font-bold text-gray-600 text-xs uppercase tracking-wider">Age</th>
            <th class="px-5 py-4 font-bold text-gray-600 text-xs uppercase tracking-wider">Notes</th>
            <th class="px-5 py-4 font-bold text-gray-600 text-xs uppercase tracking-wider">Detected Flags</th>
          </tr>
        </thead>
        <tbody id="tableBody" class="divide-y divide-gray-200">
          <tr>
            <td colspan="8" class="text-center py-16 px-5 text-gray-500">
              Upload your JumiaPayPost Masterlist (.csv, .xlsx, .xls) to begin.
            </td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>
</div>

{{-- Unified Table-View Report Modal (Strictly Contained Inside Card) --}}
<div class="hidden fixed inset-0 bg-gray-900/60 backdrop-blur-sm items-center justify-center p-4 z-50" id="reportModal">
  <div class="modal-card bg-white w-full max-w-6xl rounded-2xl p-6 shadow-2xl max-h-[92vh] flex flex-col overflow-hidden">

    {{-- Modal Header --}}
    <div class="flex justify-between items-start mb-3 no-print shrink-0">
      <div>
        <h2 class="m-0 text-xl font-bold text-gray-900" id="modalTitle">Package Report</h2>
        <p class="text-xs text-gray-500 mt-0.5" id="modalSubtitle">Fetched from active filter selection</p>
      </div>
      <button type="button" onclick="closeModal()" class="text-gray-400 hover:text-gray-600 font-bold text-2xl leading-none">&times;</button>
    </div>

    {{-- Live Scope Toggle + Recipient Email Bar --}}
    <div class="flex flex-wrap items-center justify-between gap-3 bg-gray-50 border border-gray-200 rounded-xl p-3 mb-4 no-print shrink-0">
      <div class="flex items-center gap-3 flex-wrap">
        <label class="inline-flex items-center gap-2 cursor-pointer select-none">
          <input type="checkbox" id="modalJppToggle" onchange="syncModalJppToggle()"
            class="w-4 h-4 rounded text-orange-600 border-gray-300 accent-orange-500" />
          <span class="text-xs font-bold text-gray-800">JumiaPayPost Only</span>
        </label>
        <span id="modalCountBadge" class="text-xs font-bold px-2.5 py-1 rounded-full bg-orange-100 text-orange-800">0 packages</span>
      </div>

      <div class="flex flex-wrap items-center gap-2 flex-1 sm:max-w-xl">
        <input type="email" id="recipientEmail" placeholder="To: ops@company.co.ke"
          class="flex-1 min-w-[180px] px-3 py-2 border border-gray-300 rounded-lg text-xs text-gray-900 bg-white" />
        <input type="text" id="ccEmails" placeholder="CC (optional, comma-separated)"
          class="flex-1 min-w-[160px] px-3 py-2 border border-gray-300 rounded-lg text-xs text-gray-900 bg-white" />
        <button type="button" id="sendEmailBtn" onclick="sendEmailViaLaravel()"
          class="px-4 py-2 rounded-lg font-bold text-xs whitespace-nowrap shadow-sm transition-opacity" style="background-color: #f68b1e; color: #ffffff;">
          Send Email
        </button>
      </div>
    </div>

    {{-- Printable Table Preview (Fits Inside Card Width & Scrolls Cleanly) --}}
    <div class="print-area border border-gray-200 rounded-xl flex-1 mb-4 flex flex-col min-h-0 overflow-hidden">
      <div class="p-4 border-b border-gray-200 bg-gray-50 flex justify-between items-center shrink-0">
        <div>
          <strong class="text-sm text-gray-900" id="printHeaderTitle">JumiaPayPost Report</strong>
          <div class="text-xs text-gray-500" id="printHeaderMeta">Generated on {{ now()->format('Y-m-d') }}</div>
        </div>
        <span class="text-xs font-bold text-gray-700" id="printHeaderCount">0 Packages</span>
      </div>

      <div class="overflow-x-auto overflow-y-auto flex-1">
        <table class="w-full border-collapse text-left text-xs">
          <thead class="bg-gray-100 border-b border-gray-200 sticky top-0 z-10">
            <tr>
              <th class="px-3 py-2.5 font-bold text-gray-600 uppercase w-8">#</th>
              <th class="px-3 py-2.5 font-bold text-gray-600 uppercase whitespace-nowrap">Tracking #</th>
              <th class="px-3 py-2.5 font-bold text-gray-600 uppercase">Client</th>
              <th class="px-3 py-2.5 font-bold text-gray-600 uppercase whitespace-nowrap">Payment</th>
              <th class="px-3 py-2.5 font-bold text-gray-600 uppercase">Hub / Status</th>
              <th class="px-3 py-2.5 font-bold text-gray-600 uppercase whitespace-nowrap">Received</th>
              <th class="px-3 py-2.5 font-bold text-gray-600 uppercase whitespace-nowrap">Age</th>
              <th class="px-3 py-2.5 font-bold text-gray-600 uppercase">Notes</th>
              <th class="px-3 py-2.5 font-bold text-gray-600 uppercase">Flags</th>
            </tr>
          </thead>
          <tbody id="modalTableBody" class="divide-y divide-gray-200 bg-white">
            <tr>
              <td colspan="9" class="text-center py-10 text-gray-500">Loading report rows...</td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    {{-- Hidden Textarea Holding Plain-Text Format for WhatsApp / Copy --}}
    <textarea id="reportText" class="hidden"></textarea>

    {{-- Modal Footer Actions --}}
    <div class="flex justify-end gap-2.5 flex-wrap no-print shrink-0">
      <button type="button" onclick="closeModal()" class="px-4 py-2 rounded-lg font-semibold text-sm bg-white border border-gray-300 text-gray-700 hover:bg-gray-50">Close</button>
      <button type="button" onclick="printModalReport()" class="px-4 py-2 rounded-lg font-semibold text-sm bg-gray-900 text-white hover:bg-gray-800">Print Report</button>
      <button type="button" onclick="exportCSV(activeReportType)" class="px-4 py-2 rounded-lg font-semibold text-sm bg-white border border-gray-300 text-gray-700 hover:bg-gray-50">Download CSV</button>
      <button type="button" onclick="copyReport()" class="px-4 py-2 rounded-lg font-semibold text-sm bg-gray-100 text-gray-700 hover:bg-gray-200">Copy Text</button>
      <a id="whatsappLink" href="#" target="_blank" class="px-4 py-2 rounded-lg font-bold text-sm" style="background-color: #16a34a; color: #ffffff;">WhatsApp</a>
    </div>
  </div>
</div>

<script>
  const STORAGE_KEY = 'jumiapaypost_masterlist_v3';
  const CSRF_TOKEN = document.querySelector('meta[name="csrf-token"]')?.content || '{{ csrf_token() }}';

  const KEYWORD_REGEX = /(?:^|[^a-z])(pkd|picked|paid|pd)(?:[^a-z]|$)/i;
  const ID_PASSPORT_REGEX = /\b([A-Z]{1,2}\d{6,9}|\d{7,9})\b/i;
  const JPP_REGEX = /jumia\s*pay\s*post|jumiapay/i;

  let masterData = [];
  let currentFilter = 'matched';
  let jppOnly = false;
  let activeReportType = 'matched';
  let activeReportList = [];

  document.addEventListener('DOMContentLoaded', () => {
    const cached = localStorage.getItem(STORAGE_KEY);
    if (cached) {
      try {
        masterData = JSON.parse(cached);
        updateStats();
        renderTable();
      } catch (e) {}
    }
    fetchFromDatabase();

    const fileInput = document.getElementById('fileInput');
    if (fileInput) {
      fileInput.addEventListener('change', handleFileUpload);
    }
  });

  function showStatus(msg, type = 'info') {
    const banner = document.getElementById('statusBanner');
    banner.classList.remove('hidden', 'bg-green-50', 'text-green-800', 'border-green-200', 'bg-red-50', 'text-red-800', 'border-red-200', 'bg-blue-50', 'text-blue-800', 'border-blue-200');
    if (type === 'success') banner.classList.add('bg-green-50', 'text-green-800', 'border-green-200');
    else if (type === 'error') banner.classList.add('bg-red-50', 'text-red-800', 'border-red-200');
    else banner.classList.add('bg-blue-50', 'text-blue-800', 'border-blue-200');
    banner.textContent = msg;
  }

  function toggleMapper() {
    document.getElementById('mapperPanel').classList.toggle('hidden');
  }

  function toggleJumiaPayPostOnly() {
    jppOnly = document.getElementById('jppOnlyToggle').checked;
    updateStats();
    renderTable();
  }

  function clearLocalCache() {
    localStorage.removeItem(STORAGE_KEY);
    masterData = [];
    updateStats();
    renderTable();
    showStatus('Local browser cache cleared.', 'info');
  }

  function printMainTable() {
    document.body.classList.remove('printing-modal');
    window.print();
  }

  function printModalReport() {
    document.body.classList.add('printing-modal');
    window.print();
    setTimeout(() => document.body.classList.remove('printing-modal'), 500);
  }

  async function fetchFromDatabase() {
    try {
      const res = await fetch('/jumiapaypost/packages');
      if (!res.ok) return;
      const data = await res.json();
      if (data.packages && data.packages.length > 0) {
        masterData = data.packages.map(normalizeDbRecord);
        saveToLocalStorage();
        updateStats();
        renderTable();
      }
    } catch (e) {
      console.warn('DB fetch skipped:', e);
    }
  }

  function normalizeDbRecord(pkg) {
    const flags = [];
    if (pkg.is_jumiapaypost) flags.push({ type: 'jpp', label: 'JumiaPayPost' });
    if (pkg.detected_keyword) flags.push({ type: 'kw', label: `Status: ${pkg.detected_keyword}` });
    if (pkg.detected_id_number) flags.push({ type: 'id', label: `ID/Passport: ${pkg.detected_id_number}` });
    if (pkg.is_aging) flags.push({ type: 'age', label: `${pkg.age_days} Days Old` });
    if (pkg.report_sent) flags.push({ type: 'sent', label: 'Reported' });

    return {
      tracking: pkg.tracking_number,
      customer: pkg.customer_name || 'N/A',
      paymentMethod: pkg.payment_method || '',
      hubStatus: pkg.hub_status || '',
      date: pkg.received_date || 'Unknown',
      ageDays: pkg.age_days ?? 0,
      notes: pkg.notes || '',
      flags,
      isMatched: Boolean(pkg.is_matched),
      isAging: Boolean(pkg.is_aging),
      isJumiaPayPost: Boolean(pkg.is_jumiapaypost)
    };
  }

  function handleFileUpload(e) {
    const file = e.target.files[0];
    if (!file) return;

    showStatus(`Reading "${file.name}"...`, 'info');
    const lowerName = file.name.toLowerCase();

    if (lowerName.endsWith('.csv') || lowerName.endsWith('.tsv') || lowerName.endsWith('.txt')) {
      const reader = new FileReader();
      reader.onload = async function(evt) {
        const rows = parseDelimitedText(evt.target.result);
        if (!rows.length) {
          showStatus('No data rows detected in CSV. Please check the file contents.', 'error');
          return;
        }
        await processAndSyncRows(rows, file.name);
      };
      reader.readAsText(file);
    } else {
      if (typeof XLSX === 'undefined') {
        showStatus('Excel parser library failed to load. Save your Excel sheet as .CSV and upload again.', 'error');
        return;
      }
      const reader = new FileReader();
      reader.onload = async function(evt) {
        const data = new Uint8Array(evt.target.result);
        const workbook = XLSX.read(data, { type: 'array', cellDates: true });
        const firstSheet = workbook.Sheets[workbook.SheetNames[0]];
        const rows = XLSX.utils.sheet_to_json(firstSheet, { defval: "" });
        await processAndSyncRows(rows, file.name);
      };
      reader.readAsArrayBuffer(file);
    }
  }

  function parseDelimitedText(text) {
    const lines = text.split(/\r?\n/).filter(l => l.trim() !== '');
    if (lines.length < 2) return [];

    const first = lines[0];
    const tabCount = (first.match(/\t/g) || []).length;
    const semiCount = (first.match(/;/g) || []).length;
    const commaCount = (first.match(/,/g) || []).length;

    let delimiter = ',';
    if (tabCount > commaCount && tabCount > semiCount) delimiter = '\t';
    else if (semiCount > commaCount) delimiter = ';';

    const splitLine = (line) => {
      const result = [];
      let cur = '', inQuotes = false;
      for (let i = 0; i < line.length; i++) {
        const ch = line[i];
        if (ch === '"') {
          inQuotes = !inQuotes;
        } else if (ch === delimiter && !inQuotes) {
          result.push(cur.trim());
          cur = '';
        } else {
          cur += ch;
        }
      }
      result.push(cur.trim());
      return result;
    };

    let headerIdx = 0;
    for (let i = 0; i < Math.min(lines.length, 10); i++) {
      if (splitLine(lines[i]).filter(Boolean).length >= 3) {
        headerIdx = i;
        break;
      }
    }

    const headers = splitLine(lines[headerIdx]);
    const rows = [];

    for (let i = headerIdx + 1; i < lines.length; i++) {
      const values = splitLine(lines[i]);
      if (values.every(v => v === '')) continue;
      const obj = {};
      headers.forEach((h, idx) => {
        if (h) obj[h] = values[idx] ?? '';
      });
      rows.push(obj);
    }
    return rows;
  }

  function getCandidates(inputId) {
    return document.getElementById(inputId).value.split(',').map(s => s.trim().toLowerCase()).filter(Boolean);
  }

  function getField(row, candidates) {
    const keys = Object.keys(row);
    for (const c of candidates) {
      const exact = keys.find(k => k.toLowerCase().trim() === c);
      if (exact && row[exact] !== "") return row[exact];
    }
    for (const c of candidates) {
      const partial = keys.find(k => k.toLowerCase().trim().includes(c));
      if (partial && row[partial] !== "") return row[partial];
    }
    return "";
  }

  function calculateAgeDays(dateVal, explicitAgingVal) {
    if (explicitAgingVal !== "" && explicitAgingVal !== null && !isNaN(Number(explicitAgingVal))) {
      return Math.max(0, Math.floor(Number(explicitAgingVal)));
    }
    if (!dateVal) return 0;
    const parsed = new Date(dateVal);
    if (isNaN(parsed.getTime())) return 0;
    return Math.max(0, Math.floor((Date.now() - parsed.getTime()) / 86400000));
  }

  async function processAndSyncRows(rows, fileName) {
    const trackingKeys = getCandidates('mapTracking');
    const customerKeys = getCandidates('mapCustomer');
    const lastNameKeys = getCandidates('mapLastName');
    const paymentKeys  = getCandidates('mapPayment');
    const dateKeys     = getCandidates('mapDate');
    const notesKeys    = getCandidates('mapNotes');

    const payload = [];

    masterData = rows.map((row, idx) => {
      const tracking      = String(getField(row, trackingKeys) || `PKG-${idx + 1}`).trim();
      const firstName     = String(getField(row, customerKeys) || '').trim();
      const lastName      = String(getField(row, lastNameKeys) || '').trim();
      const customer      = `${firstName} ${lastName}`.trim() || 'N/A';

      const paymentMethod = String(getField(row, paymentKeys) || '').trim();
      const serviceDesc   = String(getField(row, ['service code description', 'service code']) || '').trim();
      const company       = String(getField(row, ['company']) || '').trim();
      const rawDate       = getField(row, dateKeys);
      const rawAging      = getField(row, ['aging']);
      const notes         = String(getField(row, notesKeys) || '').trim();
      const hub           = String(getField(row, ['hub']) || '').trim();
      const pkgStatus     = String(getField(row, ['package status']) || '').trim();
      const hubStatus     = [hub, pkgStatus].filter(Boolean).join(' • ');

      const ageDays = calculateAgeDays(rawDate, rawAging);
      const formattedDate = rawDate instanceof Date
        ? rawDate.toISOString().split('T')[0]
        : String(rawDate || '');

      const kwMatch = notes.match(KEYWORD_REGEX);
      const idMatch = notes.match(ID_PASSPORT_REGEX);

      const jppHaystack = `${paymentMethod} ${serviceDesc} ${company} ${notes}`;
      const isJumiaPayPost = JPP_REGEX.test(jppHaystack);

      const flags = [];
      if (isJumiaPayPost) flags.push({ type: 'jpp', label: 'JumiaPayPost' });
      if (kwMatch) flags.push({ type: 'kw', label: `Status: ${kwMatch[1].toUpperCase()}` });
      if (idMatch) flags.push({ type: 'id', label: `ID/Passport: ${idMatch[0].toUpperCase()}` });
      if (ageDays >= 7) flags.push({ type: 'age', label: `${ageDays} Days Old` });

      const explicitAgingInt = (rawAging !== "" && !isNaN(Number(rawAging))) ? Math.max(0, Math.floor(Number(rawAging))) : null;

      payload.push({
        tracking_number: tracking,
        customer_name: customer,
        payment_method: paymentMethod,
        hub_status: hubStatus,
        received_date: formattedDate || null,
        explicit_aging: explicitAgingInt,
        notes,
        is_jumiapaypost: isJumiaPayPost
      });

      return {
        tracking,
        customer,
        paymentMethod,
        hubStatus,
        date: formattedDate || 'Unknown',
        ageDays,
        notes,
        flags,
        isMatched: Boolean(kwMatch || idMatch),
        isAging: ageDays >= 7,
        isJumiaPayPost
      };
    });

    saveToLocalStorage();
    updateStats();

    const matchedCount = masterData.filter(d => d.isMatched).length;
    if (matchedCount === 0 && masterData.length > 0) {
      const allBtn = document.querySelectorAll('.tab-btn')[2];
      setFilter('all', allBtn);
    } else {
      renderTable();
    }

    const jppCount = masterData.filter(d => d.isJumiaPayPost).length;
    showStatus(`Loaded ${masterData.length} packages from "${fileName}" (${jppCount} JumiaPayPost, ${matchedCount} matched notes, ${masterData.filter(d => d.isAging).length} aging 7+ days).`, 'success');

    try {
      const res = await fetch('/jumiapaypost/upload', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-TOKEN': CSRF_TOKEN,
          'Accept': 'application/json'
        },
        body: JSON.stringify({ packages: payload })
      });
      if (res.ok) {
        const result = await res.json();
        if (Array.isArray(result.packages) && result.packages.length > 0) {
          masterData = result.packages.map(normalizeDbRecord);
          saveToLocalStorage();
          updateStats();
          renderTable();
        }
      }
    } catch (e) {
      console.warn('Saved in browser localStorage; DB sync skipped:', e);
    }
  }

  function saveToLocalStorage() {
    localStorage.setItem(STORAGE_KEY, JSON.stringify(masterData));
  }

  function getScopedBase(overrideJppOnly = jppOnly) {
    return overrideJppOnly ? masterData.filter(d => d.isJumiaPayPost) : masterData;
  }

  function updateStats() {
    const scoped = getScopedBase();
    document.getElementById('statTotal').textContent = scoped.length;
    document.getElementById('statMatched').textContent = scoped.filter(d => d.isMatched).length;
    document.getElementById('statAging').textContent = scoped.filter(d => d.isAging).length;
    document.getElementById('jppCountBadge').textContent = masterData.filter(d => d.isJumiaPayPost).length;
  }

  function setFilter(filter, btn) {
    currentFilter = filter;
    document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
    if (btn) btn.classList.add('active');
    renderTable();
  }

  function getFilteredData(type = currentFilter) {
    const q = document.getElementById('searchInput').value.toLowerCase().trim();
    return getScopedBase().filter(item => {
      if (type === 'matched' && !item.isMatched) return false;
      if (type === 'aging' && !item.isAging) return false;
      if (!q) return true;
      return (
        item.tracking.toLowerCase().includes(q) ||
        item.customer.toLowerCase().includes(q) ||
        (item.paymentMethod || '').toLowerCase().includes(q) ||
        (item.hubStatus || '').toLowerCase().includes(q) ||
        item.notes.toLowerCase().includes(q)
      );
    });
  }

  function renderTable() {
    const tbody = document.getElementById('tableBody');
    const list = getFilteredData();

    if (!list.length) {
      tbody.innerHTML = `
        <tr>
          <td colspan="8" class="text-center py-16 px-5 text-gray-500">
            No packages found in this view${jppOnly ? ' with <strong>JumiaPayPost Only</strong> enabled' : ''}.
          </td>
        </tr>`;
      return;
    }

    tbody.innerHTML = list.map(item => `
      <tr class="hover:bg-gray-50 transition-colors">
        <td class="px-5 py-4 border-b border-gray-200"><strong class="text-gray-900 font-semibold">${escapeHtml(item.tracking)}</strong></td>
        <td class="px-5 py-4 border-b border-gray-200 text-gray-700 font-medium">${escapeHtml(item.customer)}</td>
        <td class="px-5 py-4 border-b border-gray-200 text-gray-700">
          ${item.paymentMethod ? `<span class="inline-flex items-center px-2.5 py-0.5 rounded-md text-xs font-semibold bg-gray-100 text-gray-800">${escapeHtml(item.paymentMethod)}</span>` : '—'}
        </td>
        <td class="px-5 py-4 border-b border-gray-200 text-gray-500 text-xs">${escapeHtml(item.hubStatus || '—')}</td>
        <td class="px-5 py-4 border-b border-gray-200 text-gray-500">${escapeHtml(item.date)}</td>
        <td class="px-5 py-4 border-b border-gray-200">
          <span class="inline-flex items-center px-2 py-1 rounded-md text-xs font-bold ${item.ageDays >= 7 ? 'bg-red-100 text-red-700' : 'bg-gray-100 text-gray-600'}">
            ${item.ageDays}d
          </span>
        </td>
        <td class="px-5 py-4 border-b border-gray-200 text-gray-600 truncate max-w-[220px]" title="${escapeHtml(item.notes)}">${escapeHtml(item.notes || '—')}</td>
        <td class="px-5 py-4 border-b border-gray-200">
          ${item.flags.length
            ? item.flags.map(f => `<span class="tag tag-${f.type}">${escapeHtml(f.label)}</span>`).join('')
            : '<span class="text-gray-400">—</span>'}
        </td>
      </tr>
    `).join('');
  }

  function getReportSubset(type, useJpp = jppOnly) {
    const scoped = getScopedBase(useJpp);
    if (type === 'aging') {
      return scoped.filter(item => item.isAging);
    }
    if (useJpp && currentFilter !== 'matched') {
      return scoped;
    }
    return scoped.filter(item => item.isMatched);
  }

  function exportCSV(type) {
    const list = getReportSubset(type, jppOnly);
    if (!list.length) return alert('No packages in this category to export.');

    const suffix = jppOnly ? '_JumiaPayPostOnly' : '';
    const headers = ['Tracking #', 'Client', 'Payment Method', 'Hub / Status', 'Receive Date', 'Age (Days)', 'Notes', 'Detected Flags'];
    const csvRows = [
      headers.join(','),
      ...list.map(r => [
        `"${r.tracking.replace(/"/g, '""')}"`,
        `"${r.customer.replace(/"/g, '""')}"`,
        `"${(r.paymentMethod || '').replace(/"/g, '""')}"`,
        `"${(r.hubStatus || '').replace(/"/g, '""')}"`,
        `"${r.date}"`,
        r.ageDays,
        `"${r.notes.replace(/"/g, '""')}"`,
        `"${r.flags.map(f => f.label).join(' | ')}"`
      ].join(','))
    ];

    const blob = new Blob([csvRows.join('\n')], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `JumiaPayPost_${type}${suffix}_report_${new Date().toISOString().slice(0,10)}.csv`;
    a.click();
    URL.revokeObjectURL(url);
  }

  async function openReportModal(type) {
    activeReportType = type;

    const modalToggle = document.getElementById('modalJppToggle');
    modalToggle.checked = jppOnly;

    const modal = document.getElementById('reportModal');
    modal.classList.remove('hidden');
    modal.classList.add('flex');

    await buildModalReport(type, jppOnly);
  }

  async function syncModalJppToggle() {
    const useJpp = document.getElementById('modalJppToggle').checked;
    document.getElementById('jppOnlyToggle').checked = useJpp;
    jppOnly = useJpp;
    updateStats();
    renderTable();

    await buildModalReport(activeReportType, useJpp);
  }

  async function buildModalReport(type, useJpp) {
    const modalTbody = document.getElementById('modalTableBody');
    modalTbody.innerHTML = `<tr><td colspan="9" class="text-center py-8 text-gray-500">Fetching matching packages...</td></tr>`;

    let list = [];
    let sourceLabel = 'Database';
    const notesOnlyFlag = (useJpp && currentFilter === 'matched') ? 1 : 0;

    try {
      const res = await fetch(`/jumiapaypost/report-data?type=${encodeURIComponent(type)}&jpp_only=${useJpp ? 1 : 0}&notes_only=${notesOnlyFlag}`, {
        headers: { 'Accept': 'application/json' }
      });
      if (res.ok) {
        const data = await res.json();
        if (Array.isArray(data.packages) && data.packages.length > 0) {
          list = data.packages.map(normalizeDbRecord);
        }
      }
    } catch (e) {
      sourceLabel = 'Local Cache';
    }

    if (list.length === 0) {
      sourceLabel = 'Local Session';
      list = getReportSubset(type, useJpp);
    }

    activeReportList = list;

    const scopeLabel = useJpp
      ? (currentFilter === 'matched' ? 'JumiaPayPost Only (Matched Notes)' : 'All JumiaPayPost Packages')
      : 'All Packages (Matched Notes)';

    const title = type === 'matched'
      ? (useJpp && currentFilter !== 'matched'
          ? `JumiaPayPost Packages Report (${list.length} Packages)`
          : `JumiaPayPost Picked / Paid / ID Matched Report (${list.length} Packages)`)
      : `JumiaPayPost 7+ Days Aging Report (${list.length} Packages)`;

    document.getElementById('modalTitle').textContent = title;
    document.getElementById('modalSubtitle').textContent = `Filter: ${scopeLabel} • Source: ${sourceLabel}`;
    document.getElementById('modalCountBadge').textContent = `${list.length} package${list.length === 1 ? '' : 's'}`;
    document.getElementById('printHeaderTitle').textContent = title;
    document.getElementById('printHeaderMeta').textContent = `Scope: ${scopeLabel} • Generated: ${new Date().toLocaleString()}`;
    document.getElementById('printHeaderCount').textContent = `${list.length} Packages`;

    if (list.length === 0) {
      modalTbody.innerHTML = `<tr><td colspan="9" class="text-center py-10 text-gray-500">No packages found for "${scopeLabel}".</td></tr>`;
      document.getElementById('reportText').value = '';
      document.getElementById('whatsappLink').href = '#';
      return;
    }

    modalTbody.innerHTML = list.map((item, idx) => {
      const shortDate = item.date && item.date.length > 10 ? item.date.slice(0, 10) : (item.date || '—');
      return `
      <tr class="hover:bg-gray-50">
        <td class="px-3 py-2.5 border-b border-gray-200 text-gray-500">${idx + 1}</td>
        <td class="px-3 py-2.5 border-b border-gray-200 font-semibold text-gray-900 whitespace-nowrap">${escapeHtml(item.tracking)}</td>
        <td class="px-3 py-2.5 border-b border-gray-200 text-gray-700 max-w-[130px] break-words">${escapeHtml(item.customer)}</td>
        <td class="px-3 py-2.5 border-b border-gray-200 text-gray-700 whitespace-nowrap">${escapeHtml(item.paymentMethod || '—')}</td>
        <td class="px-3 py-2.5 border-b border-gray-200 text-gray-500 max-w-[170px] break-words">${escapeHtml(item.hubStatus || '—')}</td>
        <td class="px-3 py-2.5 border-b border-gray-200 text-gray-500 whitespace-nowrap" title="${escapeHtml(item.date)}">${escapeHtml(shortDate)}</td>
        <td class="px-3 py-2.5 border-b border-gray-200 font-bold whitespace-nowrap ${item.ageDays >= 7 ? 'text-red-700' : 'text-gray-700'}">${item.ageDays}d</td>
        <td class="px-3 py-2.5 border-b border-gray-200 text-gray-600 max-w-[140px] break-words">${escapeHtml(item.notes || '—')}</td>
        <td class="px-3 py-2.5 border-b border-gray-200">
          <div class="flex flex-wrap gap-1">
            ${item.flags.length
              ? item.flags.map(f => `<span class="tag tag-${f.type}">${escapeHtml(f.label)}</span>`).join('')
              : '<span class="text-gray-400">—</span>'}
          </div>
        </td>
      </tr>
    `}).join('');

    const lines = list.map((item, i) => {
      const flagSummary = item.flags.map(f => f.label).join(', ');
      return `${i + 1}. ${item.tracking} | ${item.customer} | Pay: ${item.paymentMethod || 'N/A'} | Hub: ${item.hubStatus || 'N/A'} | Age: ${item.ageDays}d | Notes: ${item.notes || 'N/A'}${flagSummary ? ` [${flagSummary}]` : ''}`;
    });

    const bodyText = `*${title}*\nScope: ${scopeLabel}\nDate: ${new Date().toLocaleDateString()}\n----------------------------------------\n${lines.join('\n')}`;

    document.getElementById('reportText').value = bodyText;
    document.getElementById('whatsappLink').href = `https://wa.me/?text=${encodeURIComponent(bodyText)}`;
  }

  async function sendEmailViaLaravel() {
    const email = document.getElementById('recipientEmail').value.trim();
    const ccEmails = document.getElementById('ccEmails')?.value.trim() || '';
    const reportBody = document.getElementById('reportText').value;
    const btn = document.getElementById('sendEmailBtn');

    if (!email) return alert('Please enter a recipient email address.');
    if (!activeReportList.length) return alert('There are no packages in this report to send.');

    const trackingIds = activeReportList.map(i => i.tracking);
    const originalLabel = btn.textContent;
    btn.disabled = true;
    btn.textContent = 'Sending...';
    btn.classList.add('opacity-70', 'cursor-not-allowed');

    try {
      const res = await fetch('/jumiapaypost/send-report', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-TOKEN': CSRF_TOKEN,
          'Accept': 'application/json'
        },
        body: JSON.stringify({
          recipient_email: email,
          cc_emails: ccEmails,
          type: activeReportType,
          jpp_only: jppOnly,
          notes_only: (jppOnly && currentFilter === 'matched'),
          report_body: reportBody,
          tracking_ids: trackingIds,
          packages: activeReportList
        })
      });

      const data = await res.json();
      if (!res.ok) {
        throw new Error(data.message || 'Server error while sending email.');
      }

      showStatus(data.message || `Report emailed to ${email}.`, 'success');
      closeModal();
      fetchFromDatabase();
    } catch (e) {
      alert(e.message || 'Failed to send email. Check your mail configuration.');
    } finally {
      btn.disabled = false;
      btn.textContent = originalLabel;
      btn.classList.remove('opacity-70', 'cursor-not-allowed');
    }
  }

  function closeModal() {
    const modal = document.getElementById('reportModal');
    modal.classList.add('hidden');
    modal.classList.remove('flex');
    document.body.classList.remove('printing-modal');
  }

  function copyReport() {
    const text = document.getElementById('reportText').value;
    if (!text) return alert('No report content to copy.');
    navigator.clipboard.writeText(text);
    alert('Report copied to clipboard!');
  }

  function escapeHtml(str) {
    return String(str)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;')
      .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  }
</script>
@endsection