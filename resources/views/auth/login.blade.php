@extends('layouts.app')

@section('title', 'PickUp Hub | Sign In')

@section('content')
<div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-gradient-to-br from-slate-900 via-hub-900 to-slate-800 overflow-y-auto">
  <div class="max-w-md w-full bg-white rounded-2xl shadow-2xl overflow-hidden border border-slate-100 my-auto">
    
    <!-- Header Banner -->
    <div class="bg-gradient-to-r from-hub-600 to-hub-800 p-6 text-white text-center">
      <div class="inline-flex items-center justify-center w-14 h-14 rounded-full bg-white/10 backdrop-blur-md mb-3 border border-white/20 shadow-inner">
        <i class="fa-solid font-bold text-2xl text-white fa-truck-fast"></i>
      </div>
      <h1 class="text-2xl font-bold tracking-tight">pickuphub.xyz</h1>
      <p class="text-hub-100 text-xs mt-1">Logistics & Linehaul Dispatch System</p>
    </div>

    <!-- Login Form Body -->
    <div class="p-6 sm:p-8">
      <div class="mb-6 text-center">
        <h2 class="text-lg font-semibold text-slate-800">Passwordless Sign In</h2>
        <p class="text-xs text-slate-500 mt-1">Enter your registered email address to access your workspace.</p>
      </div>

      <form action="{{ route('login.submit') }}" method="POST" class="space-y-4">
        @csrf
        <div>
          <label for="email-input" class="block text-xs font-medium text-slate-700 uppercase tracking-wider mb-1">Work Email</label>
          <div class="relative rounded-md shadow-sm">
            <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
              <i class="fa-regular fa-envelope text-slate-400"></i>
            </div>
            <input type="email" name="email" id="email-input" required
              class="block w-full pl-10 pr-3 py-2.5 border border-slate-300 rounded-lg focus:ring-2 focus:ring-hub-500 focus:border-hub-500 text-sm placeholder-slate-400 transition"
              placeholder="name@pickuphub.xyz">
          </div>
        </div>

        <button type="submit"
          class="w-full bg-hub-600 hover:bg-hub-700 text-white font-medium py-2.5 px-4 rounded-lg shadow-md transition flex items-center justify-center gap-2 text-sm cursor-pointer">
          <span>Sign In with Email</span>
          <i class="fa-solid fa-arrow-right text-xs"></i>
        </button>
      </form>

      <!-- Quick Test Credentials / Presets -->
      <div class="mt-8 pt-6 border-t border-slate-100">
        <p class="text-xs font-semibold text-slate-400 uppercase tracking-wider mb-3 text-center">Quick Demo Testing Presets</p>
        <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
          
          <button type="button" onclick="fillAndLogin('adminemail@gmail.com')"
            class="flex flex-col text-left p-2.5 rounded-lg border border-slate-200 hover:border-hub-500 hover:bg-hub-50 transition group cursor-pointer">
            <span class="text-xs font-semibold text-slate-700 group-hover:text-hub-700 flex items-center gap-1.5">
              <i class="fa-solid fa-user-shield text-hub-600 text-xs"></i> Admin Account
            </span>
            <span class="text-[11px] text-slate-400 truncate mt-0.5">adminemail@gmail.com</span>
          </button>

          <button type="button" onclick="fillAndLogin('naksflexcom@gmail.com')"
            class="flex flex-col text-left p-2.5 rounded-lg border border-slate-200 hover:border-hub-500 hover:bg-hub-50 transition group cursor-pointer">
            <span class="text-xs font-semibold text-slate-700 group-hover:text-hub-700 flex items-center gap-1.5">
              <i class="fa-solid fa-building-user text-amber-600 text-xs"></i> Manager Account
            </span>
            <span class="text-[11px] text-slate-400 truncate mt-0.5">naksflexcom@gmail.com</span>
          </button>

        </div>
      </div>
    </div>

    <!-- Footer Meta -->
    <div class="bg-slate-50 px-6 py-3 border-t border-slate-100 text-center">
      <p class="text-[11px] text-slate-400">KE DNC Logistics &bull; Nakuru Central Hub</p>
    </div>

  </div>
</div>

<!-- Helper script for quick preset filling -->
<script>
  function fillAndLogin(email) {
    const input = document.getElementById('email-input');
    input.value = email;
    input.form.submit();
  }
</script>
@endsection