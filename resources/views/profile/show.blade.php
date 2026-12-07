@extends('layouts.app')

@section('content')
<div class="space-y-4">
    @include('layouts.module-header', [
        'title' => 'My profile',
        'actionLabel' => 'Change password',
        'actionUrl' => route('profile.password'),
    ])

    <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        <form method="POST" action="{{ route('profile.update') }}" class="grid gap-6 md:grid-cols-2">
            @csrf
            <div>
                <label class="mb-1 block text-sm font-medium text-slate-700">Full name</label>
                <input name="name" value="{{ old('name', $user->name) }}" class="w-full rounded-xl border border-slate-300 px-3 py-2.5" required>
            </div>
            <div>
                <label class="mb-1 block text-sm font-medium text-slate-700">Email</label>
                <input name="email" type="email" value="{{ old('email', $user->email) }}" class="w-full rounded-xl border border-slate-300 px-3 py-2.5" required>
            </div>
            <div>
                <label class="mb-1 block text-sm font-medium text-slate-700">Phone</label>
                <input name="phone" value="{{ old('phone', $user->phone) }}" class="w-full rounded-xl border border-slate-300 px-3 py-2.5">
            </div>
            <div>
                <label class="mb-1 block text-sm font-medium text-slate-700">Role</label>
                <input value="{{ $user->role }}" class="w-full rounded-xl border border-slate-300 bg-slate-100 px-3 py-2.5" disabled>
            </div>
            <div class="md:col-span-2">
                <button type="submit" class="rounded-xl bg-[#800000] px-5 py-2.5 text-sm font-semibold text-white hover:bg-[#600000]">Save changes</button>
            </div>
        </form>
    </div>
</div>
@endsection
