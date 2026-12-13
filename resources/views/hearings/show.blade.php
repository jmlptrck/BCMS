@extends('layouts.app')

@section('content')
<div class="space-y-4">
    @component('layouts.module-header', ['title' => $hearing->title])
        @slot('actions')
            @if(request()->boolean('return_to_calendar'))
                <a href="{{ route('hearings.index', array_filter(['calendar_year' => request('calendar_year'), 'calendar_month' => request('calendar_month'), 'calendar_date' => request('calendar_date'), 'calendar_search' => request('calendar_search'), 'calendar_filter' => request('calendar_filter'), 'hearing_id' => $hearing->id])) }}" class="module-header-secondary">Back to calendar</a>
            @endif
            @if($canModifyHearing)
                <a href="{{ route('hearings.edit', array_filter([$hearing, 'return_to_calendar' => request('return_to_calendar'), 'calendar_year' => request('calendar_year'), 'calendar_month' => request('calendar_month'), 'calendar_date' => request('calendar_date'), 'calendar_search' => request('calendar_search'), 'calendar_filter' => request('calendar_filter')])) }}" class="module-header-action">Edit</a>
                <form method="POST" action="{{ route('hearings.destroy', $hearing) }}" data-confirm="Cancel this hearing? The record will be preserved.">
                    @csrf
                    @method('DELETE')
                    @if(request()->boolean('return_to_calendar'))
                        <input type="hidden" name="return_to_calendar" value="1">
                        <input type="hidden" name="calendar_year" value="{{ request('calendar_year') }}">
                        <input type="hidden" name="calendar_month" value="{{ request('calendar_month') }}">
                        <input type="hidden" name="calendar_date" value="{{ request('calendar_date') }}">
                        <input type="hidden" name="calendar_search" value="{{ request('calendar_search') }}">
                        <input type="hidden" name="calendar_filter" value="{{ request('calendar_filter') }}">
                    @endif
                    <button type="submit" class="module-header-secondary">Cancel hearing</button>
                </form>
            @endif
        @endslot
    @endcomponent

    @if(! $canModifyHearing && $canManageHearings)
        <p class="rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-600">This hearing cannot be changed because the case is closed or no longer eligible for scheduling.</p>
    @endif

    <div class="grid gap-6 lg:grid-cols-2">
        <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="mb-4 text-lg font-semibold text-slate-900">Session details</h2>
            <p class="mb-3 text-sm">Complainant: {{ $hearing->case?->complainant_display_name }}<br>Respondent: {{ $hearing->case?->respondent_display_name }}<br>Case status: {{ $hearing->case?->status }}<br>Hearing type: {{ $hearing->hearing_type }}</p>
            <a class="text-sm font-semibold text-[#800000]" href="{{ route('cases.open', $hearing->case_id) }}">View complete case</a>
            <dl class="space-y-3 text-sm">
                <div class="flex justify-between border-b border-slate-200 pb-2"><dt class="text-slate-500">Case</dt><dd class="font-medium text-slate-800">{{ $hearing->case?->case_number }}</dd></div>
                <div class="flex justify-between border-b border-slate-200 pb-2"><dt class="text-slate-500">Date</dt><dd class="font-medium text-slate-800">{{ $hearing->scheduled_at?->format('M d, Y h:i A') }}</dd></div>
                <div class="flex justify-between"><dt class="text-slate-500">Hearing state / recorded activity</dt><dd class="font-medium text-slate-800">{{ $hearing->displayStatus() }}</dd></div>
            </dl>
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="mb-4 text-lg font-semibold text-slate-900">Assigned Lupon members</h2>
            <ul class="space-y-2 text-sm text-slate-700">
                @forelse($hearing->members as $member)
                    <li>{{ $member->name }}</li>
                @empty
                    <li>No members assigned.</li>
                @endforelse
            </ul>
        </div>
    </div>

    @if($caseProcedureTimeline)
        @php
            $mediationTimeline = $caseProcedureTimeline['mediation'];
            $conciliationTimeline = $caseProcedureTimeline['conciliation'];
            $activeProcedureStage = match ($hearing->case?->status) {
                'Received', 'Under Assessment', 'Pending Mediation', 'Scheduled', 'Under Mediation' => 'mediation',
                'For Pangkat Constitution', 'Pending Conciliation', 'Under Conciliation' => 'conciliation',
                default => null,
            };
            $mediationStageActive = $activeProcedureStage === 'mediation';
            $conciliationStageActive = $activeProcedureStage === 'conciliation';
        @endphp
        <section class="rounded-2xl border border-blue-200 bg-blue-50 p-5 shadow-sm" aria-labelledby="procedure-timeline-title">
            <h2 id="procedure-timeline-title" class="text-lg font-bold text-blue-950">Procedure day tracker</h2>
            <p class="mt-1 text-sm text-blue-900">Calendar days are counted from the first scheduled mediation and recorded Pangkat constitution. This tracker does not advance case status automatically.</p>
            <div class="mt-4 grid gap-4 md:grid-cols-2">
                <article data-stage="mediation" data-stage-state="{{ $mediationStageActive ? 'current' : 'inactive' }}" @class(['rounded-xl border p-4', 'border-blue-300 bg-white' => $mediationStageActive, 'border-slate-200 bg-slate-100 opacity-70' => ! $mediationStageActive])>
                    <h3 class="font-semibold text-slate-900">Mediation · 15 days</h3>
                    @if($mediationStageActive)
                        @if($mediationTimeline['start_date'])
                            <p class="mt-2 text-sm text-slate-700">First scheduled mediation: {{ $mediationTimeline['start_date']->format('M d, Y') }}</p>
                            @if($mediationTimeline['elapsed_days'] < 0)
                                <p class="mt-1 text-sm font-semibold text-blue-800">Starts in {{ abs($mediationTimeline['elapsed_days']) }} calendar days.</p>
                            @else
                                <p class="mt-1 text-sm font-semibold text-blue-800">Day {{ $mediationTimeline['elapsed_days'] }} of 15.</p>
                            @endif
                            <p class="mt-1 text-sm text-slate-700">15-day date: {{ $mediationTimeline['deadline_date']->format('M d, Y') }}
                                @if($mediationTimeline['days_until_deadline'] > 0)
                                    · {{ $mediationTimeline['days_until_deadline'] }} days remaining
                                @elseif($mediationTimeline['days_until_deadline'] === 0)
                                    · due today
                                @else
                                    · {{ abs($mediationTimeline['days_until_deadline']) }} days past
                                @endif
                            </p>
                        @else
                            <p class="mt-2 text-sm text-slate-600">No active mediation schedule is recorded yet.</p>
                        @endif
                    @else
                        <p class="mt-2 text-sm text-slate-600">{{ $conciliationStageActive ? 'Mediation is complete; Pangkat conciliation is now active.' : 'Mediation is not the current procedure stage.' }}</p>
                    @endif
                </article>
                <article data-stage="conciliation" data-stage-state="{{ $conciliationStageActive ? 'current' : 'inactive' }}" @class(['rounded-xl border p-4', 'border-blue-300 bg-white' => $conciliationStageActive, 'border-slate-200 bg-slate-100 opacity-70' => ! $conciliationStageActive])>
                    <h3 class="font-semibold text-slate-900">Pangkat conciliation · 15–30 days</h3>
                    @if($conciliationStageActive && $conciliationTimeline['start_date'])
                        <p class="mt-2 text-sm text-slate-700">Pangkat constituted: {{ $conciliationTimeline['start_date']->format('M d, Y') }}</p>
                        @if($conciliationTimeline['elapsed_days'] < 0)
                            <p class="mt-1 text-sm font-semibold text-blue-800">Starts in {{ abs($conciliationTimeline['elapsed_days']) }} calendar days.</p>
                        @else
                            <p class="mt-1 text-sm font-semibold text-blue-800">Day {{ $conciliationTimeline['elapsed_days'] }} of 30.</p>
                        @endif
                        <p class="mt-1 text-sm text-slate-700">15-day window opens: {{ $conciliationTimeline['opens_at']->format('M d, Y') }}
                            @if($conciliationTimeline['days_until_open'] > 0)
                                · {{ $conciliationTimeline['days_until_open'] }} days until open
                            @else
                                · window open
                            @endif
                        </p>
                        <p class="mt-1 text-sm text-slate-700">30-day deadline: {{ $conciliationTimeline['deadline_date']->format('M d, Y') }}
                            @if($conciliationTimeline['days_until_deadline'] > 0)
                                · {{ $conciliationTimeline['days_until_deadline'] }} days remaining
                            @elseif($conciliationTimeline['days_until_deadline'] === 0)
                                · due today
                            @else
                                · {{ abs($conciliationTimeline['days_until_deadline']) }} days past
                            @endif
                        </p>
                    @elseif($conciliationStageActive)
                        <p class="mt-2 text-sm text-slate-600">The conciliation period starts when Pangkat constitution is recorded.</p>
                    @else
                        <p class="mt-2 text-sm text-slate-600">{{ $mediationStageActive ? 'This stage becomes active after mediation moves to Pangkat conciliation.' : 'Pangkat conciliation is not the current procedure stage.' }}</p>
                    @endif
                </article>
            </div>
        </section>
    @endif

    <section id="proceedings" class="scroll-mt-28">
        @include('hearings._management', ['hearing' => $hearing, 'canManageHearings' => $canManageHearings, 'statusService' => $statusService])
    </section>

    <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        <h2 class="mb-3 text-lg font-semibold text-slate-900">Notes</h2>
        <p class="text-sm text-slate-700">{{ $hearing->notes ?: 'No hearing notes have been added yet.' }}</p>
    </div>
</div>
@endsection
