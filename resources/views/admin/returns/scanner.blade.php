@extends('layouts.app') {{-- Optional: if you use a master layout template --}}

@section('content')
<div class="h-full bg-slate-50 pb-20" x-data="returnScanner()">
    <div class="max-w-md mx-auto p-4 space-y-4">

        <!-- Header Stats -->
        <div class="flex items-center justify-between bg-slate-900 text-white p-4 rounded-xl shadow-md">
            <div>
                <h2 class="text-xs uppercase tracking-wider text-slate-400 font-semibold">WH Return Scanner</h2>
                <p class="text-2xl font-bold"><span x-text="scannedPackages.length">0</span> <span class="text-sm font-normal text-slate-300">Items Scanned</span></p>
            </div>
            <button 
                @click="if(scannedPackages.length > 0) { showModal = true } else { alert('Please scan at least one package first.') }"
                class="px-4 py-2.5 bg-indigo-600 hover:bg-indigo-500 text-white font-semibold text-sm rounded-lg shadow disabled:opacity-50"
                :disabled="scannedPackages.length === 0">
                Proceed to Handover &rarr;
            </button>
        </div>

        <!-- Rapid Scanner Input -->
        <div class="bg-white p-4 rounded-xl shadow-sm border border-slate-200">
            <form @submit.prevent="addPackage" class="space-y-2">
                <label class="block text-xs font-bold text-slate-600 uppercase">Scan Package Barcode</label>
                <div class="relative">
                    <input 
                        type="text" 
                        x-model="currentBarcode" 
                        placeholder="Scan or type package ID..." 
                        autofocus 
                        autocomplete="off"
                        class="w-full pl-10 pr-12 py-3 bg-slate-50 border border-slate-300 rounded-lg font-mono text-base focus:ring-2 focus:ring-indigo-500 focus:bg-white focus:outline-none"
                    />
                    <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
                    </div>
                    <button type="submit" class="absolute inset-y-1 right-1 px-3 bg-slate-900 text-white rounded-md text-xs font-bold">ADD</button>
                </div>
            </form>
        </div>

        <!-- Scanned Packages Queue -->
        <div class="bg-white rounded-xl shadow-sm border border-slate-200 overflow-hidden">
            <div class="px-4 py-3 bg-slate-50 border-b border-slate-200 flex justify-between items-center">
                <span class="text-xs font-bold text-slate-600 uppercase">Scanned Queue</span>
                <span class="text-xs text-slate-400">Tap icon to remove</span>
            </div>
            <ul class="divide-y divide-slate-100 max-h-80 overflow-y-auto">
                <template x-for="(code, index) in scannedPackages" :key="index">
                    <li class="px-4 py-3 flex items-center justify-between hover:bg-slate-50">
                        <div class="flex items-center space-x-3">
                            <span class="w-6 h-6 rounded-full bg-indigo-50 text-indigo-600 text-xs font-bold flex items-center justify-center" x-text="scannedPackages.length - index"></span>
                            <span class="font-mono text-sm text-slate-800 font-semibold" x-text="code"></span>
                        </div>
                        <button @click="removePackage(index)" class="text-slate-400 hover:text-red-500 p-1">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                        </button>
                    </li>
                </template>
                <div x-show="scannedPackages.length === 0" class="p-8 text-center text-slate-400 text-sm">
                    No packages scanned yet. Use barcode reader or type manually.
                </div>
            </ul>
        </div>

        <!-- Handover Details Modal -->
        <div x-show="showModal" class="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm flex items-end sm:items-center justify-center p-0 sm:p-4" x-cloak>
            <div class="bg-white w-full sm:max-w-lg rounded-t-2xl sm:rounded-2xl p-6 space-y-4 shadow-xl" @click.outside="showModal = false">
                <div class="flex justify-between items-center border-b pb-3">
                    <h3 class="text-base font-bold text-slate-900">Linehaul Handover Details</h3>
                    <button @click="showModal = false" class="text-slate-400 hover:text-slate-600">&times;</button>
                </div>

                <form @submit.prevent="submitHandover" class="space-y-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Linehaul Company</label>
                        <select x-model="linehaulCompany" @change="updateEmail" class="w-full py-2.5 px-3 bg-slate-50 border border-slate-300 rounded-lg text-sm text-slate-800">
                            <option value="">-- Select Courier Carrier --</option>
                            <option value="Fargo Courier">Fargo Courier</option>
                            <option value="G4S Logistics">G4S Logistics</option>
                            <option value="Wells Fargo Courier">Wells Fargo Courier</option>
                            <option value="Speedball Courier">Speedball Courier</option>
                            <option value="Custom / Other">Custom / Other</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Linehaul Email (Dispatch Summary)</label>
                        <input type="email" x-model="linehaulEmail" placeholder="courier@company.com" class="w-full py-2.5 px-3 bg-slate-50 border border-slate-300 rounded-lg text-sm text-slate-800" required />
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Handed Over To (Driver / Agent Name)</label>
                        <input type="text" x-model="handoverName" placeholder="e.g. John Doe" class="w-full py-2.5 px-3 bg-slate-50 border border-slate-300 rounded-lg text-sm text-slate-800" required />
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Driver Phone Number (For OTP Dispatch)</label>
                        <input type="tel" x-model="handoverPhone" placeholder="e.g. 0712345678" class="w-full py-2.5 px-3 bg-slate-50 border border-slate-300 rounded-lg text-sm text-slate-800" required />
                    </div>

                    <div class="pt-2 flex space-x-3">
                        <button type="button" @click="showModal = false" class="w-1/2 py-3 bg-slate-100 text-slate-700 font-bold rounded-lg text-sm">Cancel</button>
                        <button type="submit" class="w-1/2 py-3 bg-indigo-600 text-white font-bold rounded-lg text-sm shadow hover:bg-indigo-500">Save & Dispatch OTP</button>
                    </div>
                </form>
            </div>
        </div>

    </div>
</div>

<script>
    function returnScanner() {
        return {
            scannedPackages: [],
            currentBarcode: '',
            showModal: false,
            linehaulCompany: '',
            linehaulEmail: '',
            handoverName: '',
            handoverPhone: '',
            partners: {
                'Fargo Courier': 'dispatch@fargocourier.co.ke',
                'G4S Logistics': 'linehaul@ke.g4s.com',
                'Wells Fargo Courier': 'ops@wellsfargo.co.ke',
                'Speedball Courier': 'returns@speedballcourier.com'
            },
            updateEmail() {
                if (this.partners[this.linehaulCompany]) {
                    this.linehaulEmail = this.partners[this.linehaulCompany];
                } else {
                    this.linehaulEmail = '';
                }
            },
            addPackage() {
                let code = this.currentBarcode.trim();
                if (!code) return;
                if (this.scannedPackages.includes(code)) {
                    alert('Package already scanned.');
                    this.currentBarcode = '';
                    return;
                }
                this.scannedPackages.unshift(code);
                this.currentBarcode = '';
            },
            removePackage(index) {
                this.scannedPackages.splice(index, 1);
            },
            submitHandover() {
                fetch('/api/linehaul/dispatches', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                    },
                    body: JSON.stringify({
                        scannedPackages: this.scannedPackages,
                        linehaulCompany: this.linehaulCompany,
                        linehaulEmail: this.linehaulEmail,
                        handoverName: this.handoverName,
                        handoverPhone: this.handoverPhone
                    })
                })
                .then(res => res.json())
                .then(data => {
                    alert(data.message);
                    this.scannedPackages = [];
                    this.showModal = false;
                    this.linehaulCompany = '';
                    this.linehaulEmail = '';
                    this.handoverName = '';
                    this.handoverPhone = '';
                })
                .catch(err => alert('Error saving handover. Please try again.'));
            }
        }
    }
</script>
@endsection