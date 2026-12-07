@extends('layouts.app')

@section('content')
<div class="flex flex-col gap-4">
    @component('layouts.module-header', ['title' => 'Dashboard'])
        @slot('actions')
            @if(auth()->user()->canAuthenticateCases())
                <a href="{{ route('cases.index', ['scope' => 'pending-review']) }}" class="module-header-secondary">Pending review</a>
            @endif
            <form method="GET" class="flex items-center gap-2">
                <label for="dashboard-year" class="text-sm font-medium text-white">Year</label>
                <select id="dashboard-year" name="year" onchange="this.form.submit()" class="rounded-xl border border-white/30 bg-white px-3 py-2 text-sm text-slate-900">
                    <option value="all" @selected($selectedYear === 'all')>All Years</option>
                    @foreach($availableYears as $year)
                        <option value="{{ $year }}" @selected((string) $year === $selectedYear)>{{ $year }}</option>
                    @endforeach
                </select>
                <noscript><button type="submit" class="rounded-lg border border-white/40 px-3 py-2 text-sm font-semibold text-white">Apply</button></noscript>
            </form>
        @endslot
    @endcomponent

    <dl class="grid grid-cols-1 gap-3 min-[360px]:grid-cols-2 md:grid-cols-3 xl:grid-cols-6">
        @foreach([
            ['Recorded Cases', $totalCaseCount, '#800020', 'M8 7h8m-8 5h8m-8 5h5M6 3h12a1 1 0 0 1 1 1v16a1 1 0 0 1-1 1H6a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1Z'],
            ['Pending', $caseCounts['Pending'] ?? 0, '#D97706', 'M12 7v5l3 2m6-2a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z'],
            ['Under Mediation', $caseCounts['Under Mediation'] ?? 0, '#2563EB', 'M20 11a7 7 0 0 1-7 7h-3l-4 3v-5a7 7 0 0 1-2-5 7 7 0 0 1 7-7h2a7 7 0 0 1 7 7ZM8 11h8'],
            ['Resolved', $caseCounts['Resolved'] ?? 0, '#059669', 'm8 12 3 3 5-6m5 3a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z'],
            ['Unresolved', $caseCounts['Unresolved'] ?? 0, '#DC2626', 'M12 8v5m0 3h.01m8.99-4a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z'],
            ['Referred', $caseCounts['Referred'] ?? 0, '#7C3AED', 'M13 5h6v6m0-6-9 9m0-9H6a1 1 0 0 0-1 1v12a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1v-4'],
        ] as [$title, $value, $color, $icon])
            <div class="stat-card flex min-h-[84px] items-center gap-2.5 rounded-xl border border-slate-200 bg-white px-2.5 py-2 shadow-sm hover:shadow-md motion-safe:hover:-translate-y-0.5 sm:px-3" style="--stat-color: {{ $color }}">
                <span class="stat-icon shrink-0" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" class="size-5">
                        <path d="{{ $icon }}" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </span>
                <div class="min-w-0">
                    <dt class="text-xs leading-tight font-medium text-slate-600">{{ $title }}</dt>
                    <dd class="mt-1 text-2xl leading-none font-bold tabular-nums text-slate-900">{{ $value }}</dd>
                </div>
            </div>
        @endforeach
    </dl>

    @if($totalCaseCount === 0)
        <p role="status" class="px-1 text-sm text-slate-600">No cases registered for the selected year.</p>
    @endif

    <div class="grid gap-4 lg:grid-cols-2">
        <div class="min-w-0 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
            <h2 class="mb-2 text-lg font-semibold text-slate-900">Monthly case statistics</h2>
            <div class="relative h-48 w-full">
                <canvas id="monthlyChart" role="img" aria-label="Monthly case registrations" aria-describedby="monthlyChart-values"></canvas>
            </div>
            <p id="monthlyChart-values" class="sr-only">
                @foreach($monthlyStats as $month => $count)
                    {{ date('M', mktime(0, 0, 0, $month, 1)) }} {{ $count }}{{ $loop->last ? '.' : ', ' }}
                @endforeach
            </p>
        </div>
        <div class="min-w-0 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
            <h2 class="mb-2 text-lg font-semibold text-slate-900">Common categories</h2>
            <div class="relative h-48 w-full">
                <canvas id="categoryChart" role="img" aria-label="Most common case categories" aria-describedby="categoryChart-values"></canvas>
            </div>
            <p id="categoryChart-values" class="sr-only">
                @forelse($categoryStats as $category)
                    {{ $category->name }} {{ $category->cases_count }}{{ $loop->last ? '.' : ', ' }}
                @empty
                    No categories available.
                @endforelse
            </p>
        </div>
    </div>

    <div class="grid gap-4 lg:grid-cols-3">
        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
            <h2 class="mb-3 text-lg font-semibold text-slate-900">Upcoming hearings</h2>
            <div class="space-y-2">
                @forelse($upcomingHearings as $hearing)
                    <div class="rounded-xl border border-slate-200 px-3 py-2">
                        @if($hearing->case)
                            <a href="{{ route('hearings.index', ['calendar_year' => $hearing->scheduled_at?->year, 'calendar_month' => $hearing->scheduled_at?->month, 'calendar_date' => $hearing->scheduled_at?->format('Y-m-d'), 'hearing_id' => $hearing->id]) }}" class="font-medium text-[#800000] hover:underline">{{ $hearing->case->case_number }} · {{ $hearing->title }}</a>
                            <a href="{{ route('cases.open', $hearing->case) }}" class="ml-2 text-xs font-semibold text-slate-500 hover:text-[#800000]">Open case</a>
                        @endif
                        <p class="text-xs text-slate-500">{{ $hearing->hearing_type }}</p>
                        <p class="text-sm text-slate-500">{{ $hearing->scheduled_at?->format('M d, Y h:i A') }}</p>
                        <p class="text-sm text-slate-500">{{ $hearing->location }}</p>
                    </div>
                @empty
                    <p class="text-sm text-slate-500">No upcoming hearings.</p>
                @endforelse
            </div>
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm lg:col-span-2">
            <h2 class="mb-3 text-lg font-semibold text-slate-900">Recent case registrations</h2>
            <div class="space-y-2">
                @forelse($recentCases as $case)
                    <div class="flex items-center justify-between gap-2 rounded-xl border border-slate-200 px-3 py-2">
                        <div>
                            <a href="{{ route('cases.open', $case) }}" class="font-medium text-[#800000] hover:underline">{{ $case->case_number }}</a>
                            <p class="text-sm text-slate-500">{{ $case->complainant_display_name ?? 'Unknown complainant' }} · {{ $case->category?->name ?? 'General' }}</p>
                        </div>
                        @if($case->permitsCaseProcessing())
                            <span class="inline-block rounded-full px-2.5 py-1 text-xs font-semibold whitespace-nowrap" style="background-color: {{ $case->status_color }}20; color: {{ $case->status_color }};">{{ $case->status }}</span>
                        @else
                            @include('cases._approval-badge')
                        @endif
                    </div>
                @empty
                    <p class="text-sm text-slate-500">No case records yet.</p>
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection

@php
    $monthlyLabels = array_map(function ($key) {
        return date('M', mktime(0, 0, 0, $key, 1));
    }, array_keys($monthlyStats));
    $monthlyValues = array_values($monthlyStats);
    $categoryLabels = $categoryStats->pluck('name')->toArray();
    $categoryValues = $categoryStats->pluck('cases_count')->toArray();
    $chartData = [
        'monthlyLabels' => $monthlyLabels,
        'monthlyValues' => $monthlyValues,
        'categoryLabels' => $categoryLabels,
        'categoryValues' => $categoryValues,
    ];
@endphp

@section('scripts')
<script type="application/json" id="dashboard-chart-data">
    @json($chartData)
</script>
@endsection
