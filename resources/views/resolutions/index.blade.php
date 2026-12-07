@extends('layouts.app')

@section('content')
<div class="space-y-4">
    @include('layouts.module-header', [
        'title' => 'Resolution records',
        'actionLabel' => 'Record resolution',
        'actionUrl' => auth()->user()->canAccess('manage_resolutions') ? route('resolutions.create') : null,
    ])

    <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
            <thead class="bg-slate-50 text-slate-700">
                <tr>
                    <th class="px-4 py-3 font-semibold">Case</th>
                    <th class="px-4 py-3 font-semibold">Outcome</th>
                    <th class="px-4 py-3 font-semibold">Date</th>
                    <th class="px-4 py-3 font-semibold">Recorder</th>
                </tr>
            </thead>
            <tbody>
                @forelse($resolutions as $resolution)
                    <tr class="border-b border-slate-200 last:border-0">
                        <td class="px-4 py-3 font-medium text-slate-900">{{ $resolution->case?->case_number }}</td>
                        <td class="px-4 py-3 text-slate-700">{{ $resolution->successful_settlement ? 'Settled' : 'Unresolved' }}</td>
                        <td class="px-4 py-3 text-slate-700">{{ $resolution->settlement_date?->format('M d, Y') ?: '—' }}</td>
                        <td class="px-4 py-3 text-slate-700">{{ $resolution->recorder?->name ?? 'N/A' }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4" class="px-4 py-8 text-center text-slate-500">No resolution records found.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
