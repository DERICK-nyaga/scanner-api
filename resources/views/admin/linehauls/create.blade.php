@extends('layouts.app')

@section('content')
<div class="min-h-[80vh] flex items-center justify-center py-12 px-4 bg-gradient-to-br from-slate-900 via-zinc-900 to-indigo-950">
    <div class="w-full max-w-md bg-white/95 dark:bg-slate-900/90 backdrop-blur-xl shadow-2xl rounded-3xl p-8 border border-white/20">
        <h1 class="text-2xl font-extrabold text-slate-900 dark:text-white mb-2">🏢 Add Linehaul Company</h1>
        <p class="text-sm text-slate-500 dark:text-slate-400 mb-6">Register a new courier service provider and destination email.</p>

        <form action="{{ route('admin.linehauls.store') }}" method="POST" class="space-y-4">
            @csrf
            <div>
                <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 dark:text-slate-300 mb-1">Company Name</label>
                <input type="text" name="name" class="w-full px-4 py-3 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm text-slate-900 dark:text-white" placeholder="e.g. G4S, BeeJohns..." required>
            </div>
            <div>
                <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 dark:text-slate-300 mb-1">Dispatch Email</label>
                <input type="email" name="email" class="w-full px-4 py-3 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm text-slate-900 dark:text-white" placeholder="dispatch@company.com" required>
            </div>
            <div>
                <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 dark:text-slate-300 mb-1">Contact Phone (for SMS)</label>
                <input type="text" name="phone" class="w-full px-4 py-3 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm text-slate-900 dark:text-white" placeholder="+2547...">
            </div>
            <button type="submit" class="w-full py-3.5 bg-indigo-600 hover:bg-indigo-500 text-white font-bold rounded-xl text-sm shadow-lg transition">Save Linehaul Partner</button>
        </form>
    </div>
</div>
@endsection