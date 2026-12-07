@extends('layouts.app')

@section('content')
<div class="space-y-4">
    @include('layouts.module-header', [
        'title' => 'Users',
        'actionLabel' => 'Create user',
        'actionUrl' => route('users.create'),
    ])

    <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
            <thead class="bg-slate-50 text-slate-700">
                <tr>
                    <th class="px-4 py-3 font-semibold">Name</th>
                    <th class="px-4 py-3 font-semibold">Email</th>
                    <th class="px-4 py-3 font-semibold">Role</th>
                    <th class="px-4 py-3 font-semibold">Status</th>
                    <th class="px-4 py-3 font-semibold">CFA authorization</th>
                </tr>
            </thead>
            <tbody>
                @forelse($users as $user)
                    <tr class="border-b border-slate-200 last:border-0">
                        <td class="px-4 py-3 font-medium text-slate-900">{{ $user->name }}</td>
                        <td class="px-4 py-3 text-slate-700">{{ $user->email }}</td>
                        <td class="px-4 py-3 text-slate-700">{{ $user->role }}</td>
                        <td class="px-4 py-3"><span class="rounded-full bg-emerald-100 px-2 py-1 text-xs font-semibold text-emerald-700">{{ $user->status }}</span></td>
                        <td class="px-4 py-3">
                            @if(auth()->user()->hasRole('Administrator'))
                                <form method="POST" action="{{ route('users.certificate-authorization', $user) }}" data-confirm="Change CFA authorization for this user?" data-confirm-label="{{ $user->can_manage_certificates ? 'Revoke access' : 'Grant access' }}">
                                    @csrf
                                    <input type="hidden" name="can_manage_certificates" value="{{ $user->can_manage_certificates ? '0' : '1' }}">
                                    <button type="submit" class="rounded-lg border border-slate-300 px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">
                                        {{ $user->can_manage_certificates ? 'Authorized · Revoke' : 'Not authorized · Grant' }}
                                    </button>
                                </form>
                            @else
                                <span class="text-slate-600">{{ $user->can_manage_certificates ? 'Authorized' : 'Not authorized' }}</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="px-4 py-8 text-center text-slate-500">No users found.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
