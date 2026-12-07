@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-2xl space-y-4">
    @include('layouts.module-header', ['title' => 'Create user'])
    <form method="POST" action="{{ route('users.store') }}" class="space-y-5 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        @csrf
        <div>
            <label class="mb-1 block text-sm font-medium text-slate-700">Full name</label>
            <input name="name" value="{{ old('name') }}" class="w-full rounded-xl border border-slate-300 px-3 py-2.5" required>
        </div>
        <div>
            <label class="mb-1 block text-sm font-medium text-slate-700">Email</label>
            <input type="email" name="email" value="{{ old('email') }}" class="w-full rounded-xl border border-slate-300 px-3 py-2.5" required>
        </div>
        <div>
            <label for="user-role" class="mb-1 block text-sm font-medium text-slate-700">Role</label>
            <select id="user-role" name="role" aria-describedby="user-role-help" class="w-full rounded-xl border border-slate-300 px-3 py-2.5" required>
                @foreach($assignableRoles as $role)
                    <option value="{{ $role }}" {{ old('role') == $role ? 'selected' : '' }}>{{ $role }}</option>
                @endforeach
            </select>
            <p id="user-role-help" class="mt-2 text-sm text-slate-600">
                The Barangay Secretary enters complaints and case updates.
                @if(in_array('Barangay Captain', $assignableRoles, true))
                    The Barangay Captain reviews and authenticates those records.
                @endif
            </p>
        </div>
        <div>
            <label class="mb-1 block text-sm font-medium text-slate-700">Phone</label>
            <input name="phone" value="{{ old('phone') }}" class="w-full rounded-xl border border-slate-300 px-3 py-2.5">
        </div>
        <div>
            <label class="mb-1 block text-sm font-medium text-slate-700">Password</label>
            <input type="password" name="password" class="w-full rounded-xl border border-slate-300 px-3 py-2.5" required>
        </div>
        <div>
            <label class="mb-1 block text-sm font-medium text-slate-700">Confirm password</label>
            <input type="password" name="password_confirmation" class="w-full rounded-xl border border-slate-300 px-3 py-2.5" required>
        </div>
        @if(auth()->user()->hasRole('Administrator'))
            <label class="flex items-start gap-3 rounded-xl border border-slate-200 p-4 text-sm text-slate-700">
                <input type="checkbox" name="can_manage_certificates" value="1" @checked(old('can_manage_certificates')) class="mt-1 rounded border-slate-300">
                <span>Authorize this account to verify CFA eligibility and prepare, approve, or issue certificates. Assign only after barangay authorization is confirmed.</span>
            </label>
        @endif
        <button type="submit" class="rounded-xl bg-[#800000] px-5 py-2.5 text-sm font-semibold text-white hover:bg-[#600000]">Save user</button>
    </form>
</div>
@endsection
