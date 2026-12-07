@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-md rounded-2xl border border-slate-200 bg-white p-8 shadow-lg shadow-slate-200/60">
    <h1 class="text-2xl font-bold text-slate-900">Create a new password</h1>

    <form method="POST" action="{{ route('password.update') }}" class="mt-6 space-y-5">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">

        <div>
            <label for="email" class="mb-1 block text-sm font-medium text-slate-700">Email</label>
            <input id="email" name="email" type="email" class="w-full rounded-xl border border-slate-300 px-3 py-2.5 text-sm focus:border-[#800000] focus:outline-none focus:ring-2 focus:ring-[#800000]/20" required>
        </div>

        <div>
            <label for="password" class="mb-1 block text-sm font-medium text-slate-700">New password</label>
            <input id="password" name="password" type="password" class="w-full rounded-xl border border-slate-300 px-3 py-2.5 text-sm focus:border-[#800000] focus:outline-none focus:ring-2 focus:ring-[#800000]/20" required>
        </div>

        <div>
            <label for="password_confirmation" class="mb-1 block text-sm font-medium text-slate-700">Confirm password</label>
            <input id="password_confirmation" name="password_confirmation" type="password" class="w-full rounded-xl border border-slate-300 px-3 py-2.5 text-sm focus:border-[#800000] focus:outline-none focus:ring-2 focus:ring-[#800000]/20" required>
        </div>

        <button type="submit" class="w-full rounded-xl bg-[#800000] px-4 py-3 text-sm font-semibold text-white hover:bg-[#600000]">Update password</button>
    </form>
</div>
@endsection
