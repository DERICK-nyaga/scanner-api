@extends('layouts.app')

@section('content')
<div class="min-h-[80vh] py-12 px-4 bg-gradient-to-br from-slate-900 via-zinc-900 to-indigo-950 text-white">
    <div class="max-w-4xl mx-auto">
        <div class="flex justify-between items-center mb-6">
            <h1 class="text-2xl font-extrabold">🏢 Registered Linehaul Companies</h1>
            <a href="{{ route('admin.linehauls.create') }}" class="px-4 py-2 bg-indigo-600 hover:bg-indigo-500 rounded-xl text-sm font-semibold transition">+ Add Partner</a>
        </div>

        <div class="bg-slate-900 border border-slate-800 rounded-2xl overflow-hidden shadow-xl">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-slate-800/50 text-slate-400 text-xs uppercase tracking-wider border-b border-slate-800">
                        <th class="p-4">Company Name</th>
                        <th class="p-4">Dispatch Email</th>
                        <th class="p-4">Contact Phone</th>
                        <th class="p-4">Registered Date</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-800 text-sm">
                    @forelse($companies ?? [] as $company)
                        <tr>
                            <td class="p-4 font-bold text-white">{{ $company->name }}</td>
                            <td class="p-4 text-indigo-400">{{ $company->email }}</td>
                            <td class="p-4 text-slate-300">{{ $company->phone ?? 'N/A' }}</td>
                            <td class="p-4 text-slate-500 text-xs">{{ $company->created_at->format('Y-m-d H:i') }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="p-8 text-center text-slate-500">No linehaul companies registered yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection