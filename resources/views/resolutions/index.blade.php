@extends('layouts.app')

@section('content')
<div class="space-y-4" data-resolution-records>
    @include('layouts.module-header', [
        'title' => 'Resolution records',
    ])
    <form method="GET" class="flex flex-wrap gap-2 rounded-xl border border-slate-200 bg-white p-3">
        <input type="search" name="search" value="{{ request('search') }}" placeholder="Search case number or title" aria-label="Search resolution cases" class="min-w-48 flex-1">
        <select name="outcome" aria-label="Resolution outcome"><option value="">All outcomes</option>@foreach(['Resolved', 'Unresolved'] as $outcome)<option @selected(request('outcome') === $outcome)>{{ $outcome }}</option>@endforeach</select>
        <button class="rounded-lg bg-[#800000] px-4 py-2 text-sm font-semibold text-white">Filter</button>
    </form>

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
                    <tr data-resolution-case data-case-url="{{ route('cases.show', $resolution->case) }}" tabindex="0" role="link" aria-label="Open case {{ $resolution->case->case_number }}" class="cursor-pointer border-b border-slate-200 hover:bg-rose-50/60 focus-visible:outline-2 focus-visible:outline-[#800000] last:border-0">
                        <td class="px-4 py-3 font-medium text-slate-900"><a href="{{ route('cases.show', $resolution->case) }}" class="text-[#800000] hover:underline">{{ $resolution->case->case_number }}</a><p class="mt-1 text-xs text-slate-500">{{ $resolution->case->title }}</p></td>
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
        @include('layouts.compact-pagination', ['paginator' => $resolutions, 'navigationLabel' => 'Resolution pages'])
    </div>
</div>
@endsection
