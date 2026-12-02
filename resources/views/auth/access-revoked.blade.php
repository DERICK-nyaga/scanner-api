@extends('layouts.app')

@section('title', 'Access Restricted — Station Portal')

@section('content')
    <div class="max-w-md w-full mx-auto bg-white border border-slate-200/90 rounded-3xl shadow-sm p-6 sm:p-8 text-center space-y-5">
        <div class="mx-auto w-12 h-12 rounded-2xl bg-rose-50 text-rose-600 flex items-center justify-center ring-1 ring-inset ring-rose-600/20">
            <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 1 0-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 0 0 2.25-2.25v-6.75a2.25 2.25 0 0 0-2.25-2.25H6.75a2.25 2.25 0 0 0-2.25 2.25v6.75a2.25 2.25 0 0 0 2.25 2.25Z" />
            </svg>
        </div>

        <div class="space-y-2">
            <h1 class="text-xl font-bold tracking-tight text-slate-900">Access Unavailable</h1>
            <p class="text-sm text-slate-600 leading-relaxed">
                {{ $reason ?? 'Your session has ended, your access has been deactivated, or a valid internal referral link is required.' }}
            </p>
        </div>

        <div class="rounded-2xl bg-slate-50 border border-slate-200/80 p-3.5 text-xs text-slate-500">
            Internal station tools and SMS dispatch workflows are restricted to approved operators. Contact your hub administrator if you need a new invite or reactivation.
        </div>

        <div class="pt-1">
            <a href="{{ url('/') }}" class="inline-flex items-center justify-center w-full px-4 py-2.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-sm font-semibold transition">
                Return to Home
            </a>
        </div>
    </div>
@endsection