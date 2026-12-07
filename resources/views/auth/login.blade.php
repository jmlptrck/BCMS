@extends('layouts.app')

@section('content')
<div class="flex min-h-[80vh] items-center justify-center py-8">
    <div class="grid w-full max-w-4xl overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xl md:grid-cols-2">
    <div class="login-identity flex min-h-48 flex-col justify-center p-8 text-white sm:p-10">
        <div class="relative z-10">
            <div class="mb-6 grid h-14 w-14 place-items-center rounded-2xl border border-white/25 bg-white/10 text-sm font-bold text-amber-100">BCMS</div>
            <p class="text-xs font-semibold uppercase tracking-[0.2em] text-amber-200">Barangay Colorado</p>
            <h2 class="mt-3 text-3xl font-bold leading-tight">{{ config('app.display_name') }}</h2>
            <p class="mt-4 max-w-sm text-sm leading-6 text-rose-100">A shared workspace for managing case records, hearings, and barangay justice services.</p>
        </div>
    </div>
    <div class="p-8 sm:p-10">
        <div class="mb-8 text-center">
            <div class="mx-auto mb-4 flex h-14 w-14 items-center justify-center rounded-full bg-[#800000] text-sm font-bold text-white">BCMS</div>
            <h1 class="text-2xl font-bold text-slate-900">Welcome back</h1>
            <p class="mt-2 text-sm text-slate-500">Sign in to continue.</p>
        </div>

        <form method="POST" action="{{ route('login') }}" class="space-y-5">
            @csrf

            <div>
                <label for="email" class="mb-1 block text-sm font-medium text-slate-700">Email address</label>
                <input id="email" name="email" type="email" value="{{ old('email') }}" class="w-full rounded-xl border border-slate-300 px-3 py-2.5 text-sm focus:border-[#800000] focus:outline-none focus:ring-2 focus:ring-[#800000]/20" required>
            </div>

            <div>
                <label for="password" class="mb-1 block text-sm font-medium text-slate-700">Password</label>
                <input id="password" name="password" type="password" class="w-full rounded-xl border border-slate-300 px-3 py-2.5 text-sm focus:border-[#800000] focus:outline-none focus:ring-2 focus:ring-[#800000]/20" required>
            </div>

            <div class="flex items-center justify-between text-sm">
                <label class="inline-flex items-center gap-2 text-slate-600">
                    <input type="checkbox" name="remember" class="rounded border-slate-300 text-[#800000] focus:ring-[#800000]">
                    Remember me
                </label>
                <a href="{{ route('password.request') }}" class="text-[#800000] hover:underline">Forgot password?</a>
            </div>

            <button type="submit" class="primary-action w-full rounded-xl px-4 py-3 text-sm font-semibold text-white">
                Sign in
            </button>
        </form>
    </div>
    </div>
</div>
@endsection
