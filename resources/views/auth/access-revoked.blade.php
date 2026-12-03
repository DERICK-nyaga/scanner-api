@extends('layouts.app')

@section('title', 'Access Restricted — Station Portal')

@section('content')
    <div class="flex min-h-svh w-full items-center justify-center px-4 py-8 sm:px-6">
        <div class="w-full max-w-md rounded-3xl border border-slate-200/90 bg-white p-6 text-center shadow-sm sm:p-8">
            <div class="flex flex-col gap-5">
                <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-rose-50 text-rose-600 ring-1 ring-inset ring-rose-600/20">
                    <svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 1 0-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 0 0 2.25-2.25v-6.75a2.25 2.25 0 0 0-2.25-2.25H6.75a2.25 2.25 0 0 0-2.25 2.25v6.75a2.25 2.25 0 0 0 2.25 2.25Z" />
                    </svg>
                </div>

                <div class="flex flex-col gap-2">
                    <h1 class="text-xl font-bold tracking-tight text-slate-900">Access Unavailable</h1>
                    <p class="text-sm leading-relaxed text-slate-600">
                        {{ $reason ?? 'Your session has ended, your access has been deactivated, or a valid internal referral link is required.' }}
                    </p>
                </div>

                <div class="rounded-2xl border border-slate-200/80 bg-slate-50 p-3.5 text-xs text-slate-500">
                    Internal station tools and SMS dispatch workflows are restricted to approved operators. Contact your hub administrator if you need a new invite or reactivation.
                </div>

                @if(($deviceBlocked ?? false) || ($emailBlocked ?? false))
                    <div class="flex flex-col gap-2">
                        <button type="button" disabled class="inline-flex w-full cursor-not-allowed items-center justify-center rounded-xl bg-slate-400 px-4 py-2.5 text-sm font-semibold text-white opacity-80">
                            Login Disabled
                        </button>
                        <p class="text-xs text-rose-700">{{ ($deviceBlocked ?? false) ? 'This device is blocked.' : 'This email is blocked.' }} An administrator must revoke the security block before access can resume.</p>
                    </div>
                @elseif(($cooldownRemainingSeconds ?? 0) > 0)
                    <div class="flex flex-col gap-2">
                        <button id="return-to-login" type="button" disabled class="inline-flex w-full cursor-not-allowed items-center justify-center rounded-xl bg-slate-400 px-4 py-2.5 text-sm font-semibold text-white opacity-80">
                            Return to Login
                        </button>
                        <p class="text-xs text-rose-700">Login is paused for this browser while the security cooldown is active.</p>
                    </div>
                @else
                    <a href="{{ route('login') }}" class="inline-flex w-full items-center justify-center rounded-xl bg-slate-900 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-slate-800">
                        Return to Login
                    </a>
                @endif
            </div>
        </div>
    </div>

    @if(!($deviceBlocked ?? false) && !($emailBlocked ?? false) && ($cooldownRemainingSeconds ?? 0) > 0)
        <script>
            (() => {
                const button = document.getElementById('return-to-login');
                const loginUrl = @json(route('login'));
                let remaining = {{ (int) $cooldownRemainingSeconds }};

                const renderCountdown = () => {
                    if (remaining <= 0) {
                        button.disabled = false;
                        button.classList.remove('cursor-not-allowed', 'bg-slate-400', 'opacity-80');
                        button.classList.add('cursor-pointer', 'bg-slate-900', 'hover:bg-slate-800');
                        button.textContent = 'Return to Login';
                        return false;
                    }

                    const minutes = Math.floor(remaining / 60).toString().padStart(2, '0');
                    const seconds = (remaining % 60).toString().padStart(2, '0');
                    button.textContent = `Return to Login in ${minutes}:${seconds}`;
                    remaining -= 1;

                    return true;
                };

                button.addEventListener('click', () => {
                    if (!button.disabled) window.location.assign(loginUrl);
                });
                renderCountdown();
                const timer = window.setInterval(() => {
                    if (!renderCountdown()) window.clearInterval(timer);
                }, 1000);
            })();
        </script>
    @endif
@endsection
