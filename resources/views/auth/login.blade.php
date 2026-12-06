@extends('layouts.app')

@section('title', 'PickUp Hub | Sign In')

@section('content')
<div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-gradient-to-br from-slate-900 via-sky-950 to-slate-800 overflow-y-auto">
  <div class="max-w-md w-full bg-white rounded-2xl shadow-2xl overflow-hidden border border-slate-100 my-auto">

    <!-- Header Banner -->
    <div class="bg-gradient-to-r from-sky-700 to-sky-900 p-6 text-white text-center">
      <div class="inline-flex items-center justify-center w-14 h-14 rounded-full bg-white/10 backdrop-blur-md mb-3 border border-white/20 shadow-inner">
        <i class="fa-solid font-bold text-2xl text-white fa-truck-fast"></i>
      </div>
      <h1 class="text-2xl font-bold tracking-tight">pickuphub.xyz</h1>
      <p class="text-sky-100 text-xs mt-1">Logistics &amp; Linehaul Dispatch System</p>
    </div>

    <!-- Login Form Body -->
    <div class="p-6 sm:p-8">
      <div class="mb-6 text-center">
        <h2 class="text-lg font-semibold text-slate-800">Sign in to your account</h2>
        <p class="text-xs text-slate-500 mt-1">Enter your station email. We will send a six-digit code to complete sign in.</p>
      </div>

      @if (session('status') || session('success'))
        <div class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-800">{{ session('status') ?? session('success') }}</div>
      @endif
      @if ($errors->any())
        <div class="mb-4 rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-800">{{ $errors->first() }}</div>
      @endif
      @if (!empty($loginError))
        <div class="mb-4 rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-800">{{ $loginError }}</div>
      @endif

      <form action="{{ route('login.submit') }}" method="POST" class="space-y-4">
        @csrf
        <div>
          <label for="email-input" class="block text-xs font-medium text-slate-700 uppercase tracking-wider mb-1">Work Email</label>
          <div class="relative rounded-md shadow-sm">
            <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
              <i class="fa-regular fa-envelope text-slate-400"></i>
            </div>
            <input type="email" name="email" id="email-input" required autocomplete="email"
              class="block w-full pl-10 pr-3 py-2.5 border border-slate-300 rounded-lg focus:ring-2 focus:ring-sky-500 focus:border-sky-500 text-sm placeholder-slate-400 transition"
              placeholder="name@pickuphub.xyz" value="{{ old('email') }}">
          </div>
        </div>

        <button type="submit"
          class="w-full bg-sky-700 hover:bg-sky-800 text-white font-medium py-2.5 px-4 rounded-lg shadow-md transition flex items-center justify-center gap-2 text-sm cursor-pointer">
          <span>Continue</span>
          <i class="fa-solid fa-arrow-right text-xs"></i>
        </button>
      </form>

    </div>

    <!-- Footer Meta -->
    <div class="bg-slate-50 px-6 py-3 border-t border-slate-100 text-center">
      <p class="text-[11px] text-slate-400">KE DNC Logistics &bull; Nakuru Central Hub</p>
    </div>

  </div>
</div>
@endsection