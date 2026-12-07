@extends('layouts.app')

@section('content')
<div class="space-y-4">
    @include('layouts.module-header', [
        'title' => 'Case authentication',
        'actionLabel' => 'Back to cases',
        'actionUrl' => route('cases.index'),
    ])

    <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-x-2 border-b border-slate-200">
            <nav aria-label="Authentication status" class="flex flex-wrap gap-2 px-3 py-2">
                @foreach(['pending' => 'Awaiting authentication', 'returned' => 'Returned for correction'] as $tab => $label)
                    <a href="{{ route('cases.authentication.index', ['state' => $tab]) }}" @if($tab === $state) aria-current="page" @endif
                        @class([
                            'rounded-lg px-3 py-2 text-sm font-semibold',
                            'bg-[#800000] text-white' => $tab === $state,
                            'bg-slate-50 text-slate-700 hover:bg-slate-100' => $tab !== $state,
                        ])>{{ $label }}</a>
                @endforeach
            </nav>
            @include('layouts.compact-pagination', ['paginator' => $cases, 'navigationLabel' => 'Authentication queue pagination'])
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                <thead class="bg-slate-50 text-slate-700">
                    <tr>
                        <th scope="col" class="px-4 py-3 font-semibold">Case</th>
                        <th scope="col" class="px-4 py-3 font-semibold">Category</th>
                        <th scope="col" class="px-4 py-3 font-semibold">{{ $state === 'returned' ? 'Returned by' : 'Last changed by' }}</th>
                        <th scope="col" class="px-4 py-3 font-semibold">Date</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200">
                    @forelse($cases as $case)
                        @php($activity = $case->latestReviewableUpdate->authenticationDecision ?? $case->latestReviewableUpdate)
                        <tr class="hover:bg-slate-50">
                            <th scope="row" class="px-4 py-3">
                                <a href="{{ route('cases.show', $case) }}#case-authentication" class="font-semibold whitespace-nowrap text-[#800000] hover:underline">{{ $case->case_number }}</a>
                            </th>
                            <td class="px-4 py-3 text-slate-700">{{ $case->category?->name ?? 'General' }}</td>
                            <td class="px-4 py-3 text-slate-700">{{ $activity?->user?->name ?? 'Former user' }}</td>
                            <td class="px-4 py-3 whitespace-nowrap text-slate-700">{{ $activity?->created_at?->format('M j, Y g:i A') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-4 py-10 text-center text-slate-600">{{ $state === 'returned' ? 'No cases have been returned for correction.' : 'No cases are awaiting authentication.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>
@endsection
