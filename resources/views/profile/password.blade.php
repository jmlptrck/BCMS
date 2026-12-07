@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-lg space-y-4">
    @include('layouts.module-header', ['title' => 'Change password'])

    <form method="POST" action="{{ route('profile.password.update') }}" class="space-y-5 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        @csrf
        <div>
            <label class="mb-1 block text-sm font-medium text-slate-700">Current password</label>
            <input type="password" name="current_password" class="w-full rounded-xl border border-slate-300 px-3 py-2.5" required>
        </div>
        <div>
            <label class="mb-1 block text-sm font-medium text-slate-700">New password</label>
            <input type="password" name="password" class="w-full rounded-xl border border-slate-300 px-3 py-2.5" required>
        </div>
        <div>
            <label class="mb-1 block text-sm font-medium text-slate-700">Confirm new password</label>
            <input type="password" name="password_confirmation" class="w-full rounded-xl border border-slate-300 px-3 py-2.5" required>
        </div>

        <button type="submit" class="rounded-xl bg-[#800000] px-5 py-2.5 text-sm font-semibold text-white hover:bg-[#600000]">Update password</button>
    </form>
</div>
@endsection
