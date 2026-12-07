@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-md rounded-2xl border border-slate-200 bg-white p-8 shadow-lg shadow-slate-200/60">
    <h1 class="text-2xl font-bold text-slate-900">Reset your password</h1>
    <p class="mt-2 text-sm text-slate-500">Enter the email address associated with your account.</p>

    <form method="POST" action="{{ route('password.email') }}" class="mt-6 space-y-5">
        @csrf
        <div>
            <label for="email" class="mb-1 block text-sm font-medium text-slate-700">Email</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" class="w-full rounded-xl border border-slate-300 px-3 py-2.5 text-sm focus:border-[#800000] focus:outline-none focus:ring-2 focus:ring-[#800000]/20" required>
        </div>

        <button type="submit" class="w-full rounded-xl bg-[#800000] px-4 py-3 text-sm font-semibold text-white hover:bg-[#600000]">Send reset link</button>
    </form>
</div>
@endsection
