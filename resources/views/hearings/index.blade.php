@extends('layouts.app')

@section('content')
<div class="space-y-4">
    @include('layouts.module-header', [
        'title' => 'Hearing calendar',
    ])

    <div class="flex flex-wrap gap-3 text-xs" aria-label="Case status color legend">
        @foreach(['Received' => '#64748B', 'Scheduled' => '#2563EB', 'Ongoing' => '#D97706', 'Resolved' => '#16A34A', 'Unresolved' => '#DC2626', 'Referred' => '#9333EA', 'Closed' => '#374151'] as $label => $color)
            <span class="inline-flex items-center gap-1"><span class="h-2.5 w-2.5 rounded-full" style="background:{{ $color }}"></span>{{ $label }}</span>
        @endforeach
        <span class="inline-flex items-center gap-1"><span class="h-2.5 w-2.5 rounded-full border border-red-300 bg-red-100"></span>Holiday</span>
    </div>
    <p id="calendar-holiday-coverage" class="text-xs text-slate-500" aria-live="polite"></p>
    <div class="hearing-calendar-layout" data-timezone="{{ config('barangay.timezone') }}">
        <div class="scheduled-cases-panel min-h-0 space-y-4">
            <section class="scheduled-cases-section flex min-h-0 flex-col rounded-2xl border border-slate-200 bg-white p-4 shadow-sm" aria-label="Scheduled hearings">
                <div class="flex items-center justify-between gap-2">
                    <h2 class="font-bold text-slate-900">Scheduled cases</h2>
                    <span id="calendar-sidebar-count" class="text-xs text-slate-500"></span>
                </div>
                <label class="sr-only" for="hearing-sidebar-search">Search hearings</label>
                <input id="hearing-sidebar-search" type="search" placeholder="Search case, party, or category" class="mt-3 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                <div class="mt-2 flex flex-wrap gap-1" role="group" aria-label="Hearing filters">
                    @foreach(['all' => 'All Hearings', 'upcoming' => 'Upcoming', 'pending' => 'Pending', 'overdue' => 'KP deadline passed', 'resolved' => 'Resolved', 'unresolved' => 'Unresolved'] as $filter => $label)
                        <button type="button" data-hearing-filter="{{ $filter }}" class="rounded-full border border-slate-300 px-2 py-1 text-[11px] font-semibold text-slate-600 hover:border-[#800000] hover:text-[#800000]">{{ $label }}</button>
                    @endforeach
                </div>
                <div id="hearing-sidebar-list" class="hearing-card-grid mt-3 grid min-h-0 auto-rows-max gap-2 overflow-y-auto pr-1"></div>
            </section>
            <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm" aria-labelledby="resolved-hearings-title">
                <div class="flex items-center justify-between gap-2">
                    <h2 id="resolved-hearings-title" class="font-bold text-slate-900">Case outcomes and closures</h2>
                    <span id="calendar-history-count" class="text-xs whitespace-nowrap text-slate-500"></span>
                </div>
                <div id="hearing-history-list" class="hearing-card-grid mt-3 grid max-h-64 auto-rows-max gap-2 overflow-y-auto pr-1"></div>
            </section>
        </div>
        <section class="calendar-panel rounded-2xl border border-slate-200 bg-white shadow-sm" aria-label="Monthly hearing calendar">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 px-3 py-3">
                <h2 id="calendar-month-title" class="text-lg font-bold text-slate-900"></h2>
                <div class="flex flex-wrap items-center gap-2">
                    <label class="sr-only" for="calendar-month-select">Month</label>
                    <select id="calendar-month-select" class="rounded-lg border border-slate-300 px-2 py-1.5 text-sm" aria-label="Select month">
                        @foreach(range(1, 12) as $month)
                            <option value="{{ $month }}">{{ Illuminate\Support\Carbon::create()->month($month)->format('F') }}</option>
                        @endforeach
                    </select>
                    <label class="sr-only" for="calendar-year-select">Year</label>
                    <select id="calendar-year-select" class="rounded-lg border border-slate-300 px-2 py-1.5 text-sm" aria-label="Select year"></select>
                    <div class="flex shrink-0 items-center gap-1.5">
                        @foreach([
                            ['calendar-prev', 'Previous month', 'm15 18-6-6 6-6'],
                            ['calendar-today', 'Go to today', 'M4 11a8 8 0 1 1 2.3 5.7M4 5v6h6'],
                            ['calendar-next', 'Next month', 'm9 6 6 6-6 6'],
                        ] as [$buttonId, $label, $iconPath])
                            <button type="button" id="{{ $buttonId }}" class="grid size-9 place-items-center rounded-lg border border-slate-300 text-slate-700 hover:border-blue-200 hover:bg-blue-50 hover:text-blue-800" aria-label="{{ $label }}" title="{{ $label }}">
                                <svg aria-hidden="true" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                    <path d="{{ $iconPath }}" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" />
                                </svg>
                            </button>
                        @endforeach
                    </div>
                </div>
            </div>
            <div class="calendar-weekday-headers grid grid-cols-7 text-center text-[11px] font-semibold uppercase tracking-wide">
                @foreach(['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'] as $weekday)
                    <div class="px-1 py-2">{{ $weekday }}</div>
                @endforeach
            </div>
            <div id="hearing-calendar-grid" class="grid grid-cols-7"></div>
            <div class="calendar-visual-legend" aria-label="Calendar colors">
                <span><i aria-hidden="true" class="calendar-legend-swatch calendar-legend-weekday"></i>Weekdays</span>
                <span><i aria-hidden="true" class="calendar-legend-swatch calendar-legend-weekend"></i>Weekends</span>
                <span><i aria-hidden="true" class="calendar-legend-swatch calendar-legend-holiday"></i>Holidays</span>
                <span><i aria-hidden="true" class="calendar-legend-swatch calendar-legend-selected"></i>Selected date</span>
            </div>
        </section>

        <aside class="hearing-details-panel min-h-0 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm" aria-label="Selected hearing details">
            <div class="flex items-center justify-between gap-2">
                <h2 class="font-bold text-slate-900">Hearing details</h2>
                <span id="calendar-selected-date" class="text-xs text-slate-500"></span>
            </div>
            <p id="calendar-selected-holidays" hidden class="mt-2 text-xs font-medium text-red-700" aria-live="polite"></p>
            <div id="calendar-hearing-details" class="mt-4 border-t border-slate-200 pt-4"></div>
            <details class="mt-4 border-t border-slate-200 pt-3">
                <summary class="cursor-pointer text-xs font-semibold text-slate-600">All hearings on selected date</summary>
                <div id="calendar-agenda" class="mt-3 space-y-2"></div>
            </details>
        </aside>
    </div>
</div>

@php
    $calendarHearings = $hearings->map(function ($hearing) use ($statusService, $procedureTimelines) {
        $case = $hearing->case;
        $resolution = $case?->resolution;
        $nonSettlement = $case?->outcomes->sortByDesc('outcome_date')->first();
        $outcome = $case?->recordedOutcomeLabel();
        $procedure = $case ? ($procedureTimelines[$case->id] ?? null) : null;
        $procedureName = $hearing->hearing_type === 'Conciliation'
            || in_array($case?->status, ['Pending Conciliation', 'Under Conciliation'], true)
            ? 'conciliation'
            : 'mediation';
        $procedurePeriod = $procedure[$procedureName] ?? null;
        return [
            'id' => $hearing->id,
            'case_id' => $hearing->case_id,
            'title' => $hearing->title,
            'case_title' => $case?->title,
            'case_number' => $case?->case_number,
            'category' => $case?->category?->name,
            'complainant' => $case?->complainant_display_name,
            'respondent' => $case?->respondent_display_name,
            'complainants' => $case?->parties->where('active', true)->where('role', 'complainant')->pluck('full_name')->filter()->implode(', ') ?: $case?->complainant_display_name,
            'respondents' => $case?->parties->where('active', true)->where('role', 'respondent')->pluck('full_name')->filter()->implode(', ') ?: $case?->respondent_display_name,
            'case_status' => $case?->status,
            'case_closed' => $case?->status === 'Closed' || $case?->closed_at !== null,
            'resolved' => $outcome === 'Resolved',
            'unresolved' => $outcome === 'Unresolved',
            'resolved_date' => $resolution?->successful_settlement ? $resolution->settlement_date?->toDateString() : null,
            'unresolved_date' => $nonSettlement?->outcome_date?->toDateString()
                ?? ($outcome === 'Unresolved' && $resolution?->successful_settlement === false ? $resolution->settlement_date?->toDateString() : null),
            'closed_date' => $case?->closed_at?->toDateString(),
            'scheduled_at' => $hearing->scheduled_at?->format('Y-m-d\TH:i:s'),
            'date' => $hearing->scheduled_at?->format('Y-m-d'),
            'time' => $hearing->scheduled_at?->format('h:i A'),
            'hearing_type' => $hearing->hearing_type,
            'procedure_period' => ucfirst($procedureName),
            'procedure_start_date' => ($procedurePeriod['start_date'] ?? null)?->format('Y-m-d'),
            'procedure_initial_deadline_date' => ($procedureName === 'conciliation' ? ($procedurePeriod['opens_at'] ?? null) : ($procedurePeriod['deadline_date'] ?? null))?->format('Y-m-d'),
            'procedure_deadline_date' => ($procedurePeriod['deadline_date'] ?? null)?->format('Y-m-d'),
            'status' => $hearing->status,
            'status_label' => $hearing->displayStatus(),
            'remarks' => $hearing->notes,
            'guidance' => $case && $statusService->isClosed($case)
                ? 'Review the case history. This closed case is read only.'
                : (config('barangay.hearing_guidance')[$hearing->status] ?? 'Review the hearing record and determine the appropriate next action.'),
            'color' => $case?->calendar_color ?? '#64748B',
            'case_url' => $case ? route('cases.open', $case) : null,
            'show_url' => route('hearings.show', $hearing),
        ];
    })->values();
@endphp
<script id="hearing-holiday-data" type="application/json">@json(config('hearing_holidays'))</script>
<script id="hearing-calendar-data" type="application/json">@json($calendarHearings)</script>
@endsection
