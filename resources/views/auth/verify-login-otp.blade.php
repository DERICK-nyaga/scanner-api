@extends('layouts.app')

@section('title', 'PickUp Hub | Verify Login Code')

@section('content')
<div class="fixed inset-0 z-50 flex items-center justify-center overflow-y-auto bg-gradient-to-br from-slate-900 via-hub-900 to-slate-800 p-4">
    <div class="my-auto w-full max-w-md overflow-hidden rounded-2xl border border-slate-100 bg-white shadow-2xl">
        <div class="bg-gradient-to-r from-hub-600 to-hub-800 p-6 text-center text-white">
            <h1 class="text-2xl font-bold tracking-tight">Verify your login</h1>
            <p class="mt-2 text-xs text-hub-100">Enter the six-digit code sent to your registered email address.</p>
        </div>

        <div class="space-y-4 p-6 sm:p-8">
            @if (session('status'))
                <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-800">{{ session('status') }}</div>
            @endif
            @if ($errors->any())
                <div class="rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-800">{{ $errors->first() }}</div>
            @endif
            @if (!empty($loginError))
                <div class="rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-800">{{ $loginError }}</div>
            @endif

            <form action="{{ route('login.verify.submit') }}" method="POST" class="space-y-4">
                @csrf
                <div>
                    <label for="otp-input" class="mb-1 block text-xs font-medium uppercase tracking-wider text-slate-700">One-time code</label>
                    <input id="otp-input" name="otp" type="text" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" minlength="6" maxlength="6" required autofocus
                           class="block w-full rounded-lg border border-slate-300 px-4 py-3 text-center font-mono text-2xl tracking-[0.4em] transition focus:border-hub-500 focus:ring-2 focus:ring-hub-500"
                           placeholder="000000">
                </div>

                <button type="submit" class="flex w-full items-center justify-center gap-2 rounded-lg bg-hub-600 px-4 py-2.5 text-sm font-medium text-white shadow-md transition hover:bg-hub-700">
                    <span>Complete sign in</span>
                    <i class="fa-solid fa-arrow-right text-xs"></i>
                </button>
            </form>

            @if (session('pending_login_email'))
                <form action="{{ route('login.submit') }}" method="POST" class="border-t border-slate-100 pt-4">
                    @csrf
                    <input type="hidden" name="email" value="{{ session('pending_login_email') }}">
                    <button type="submit" class="w-full text-sm font-medium text-hub-700 hover:text-hub-900">Request a new code</button>
                </form>
            @endif

            <p class="text-center text-xs text-slate-500">The code expires after 15 minutes. Your session lasts five hours.</p>
        </div>
    </div>
</div>
@endsection
