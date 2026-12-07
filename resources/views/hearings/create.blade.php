@extends('layouts.app')

@section('content')
@include('layouts.module-header', [
    'title' => $procedure === 'conciliation' ? 'Schedule conciliation' : 'Schedule mediation',
    'headerClass' => 'mx-auto mb-4 max-w-3xl',
    'actionLabel' => request()->boolean('return_to_calendar') ? 'Back to calendar' : 'Overview',
    'actionUrl' => request()->boolean('return_to_calendar')
        ? route('hearings.index', array_filter(['calendar_year' => request('calendar_year'), 'calendar_month' => request('calendar_month'), 'calendar_date' => request('calendar_date'), 'calendar_search' => request('calendar_search'), 'calendar_filter' => request('calendar_filter')]))
        : ($caseId && $cases->contains('id', (int) $caseId) ? route('cases.show', $caseId).'#tab-overview' : null),
])

<div class="mx-auto max-w-3xl space-y-4 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
    @if($caseUnavailableReason)
        <p role="status" class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ $caseUnavailableReason }}</p>
    @endif

    @if($cases->isEmpty())
        <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 text-sm text-slate-600">
            No cases are currently eligible for hearing schedules. Complete the required case process first, or return to the case list.
            <a href="{{ route('cases.index') }}" class="ml-1 font-semibold text-[#800000] hover:underline">View cases</a>
        </div>
    @else
    <form method="POST" action="{{ route('hearings.store') }}" class="grid gap-6 md:grid-cols-2">
        @csrf
        @if(request()->boolean('return_to_calendar'))
            <input type="hidden" name="return_to_calendar" value="1">
            <input type="hidden" name="calendar_year" value="{{ request('calendar_year') }}">
            <input type="hidden" name="calendar_month" value="{{ request('calendar_month') }}">
            <input type="hidden" name="calendar_date" value="{{ request('calendar_date', $scheduledDate) }}">
            <input type="hidden" name="calendar_search" value="{{ request('calendar_search') }}">
            <input type="hidden" name="calendar_filter" value="{{ request('calendar_filter') }}">
        @endif
        <div class="md:col-span-2">
            <label class="mb-1 block text-sm font-medium text-slate-700" for="case-id">Case</label>
            <select id="case-id" name="case_id" @class(['w-full rounded-xl border px-3 py-2.5', 'border-red-500' => $errors->has('case_id'), 'border-slate-300' => ! $errors->has('case_id')]) required>
                <option value="">Select case</option>
                @foreach($cases as $case)
                    <option data-category="{{ $case->category?->name }}" value="{{ $case->id }}" {{ old('case_id', $caseId) == $case->id ? 'selected' : '' }}>{{ $case->case_number }} - {{ $case->complainant_display_name ?? 'Complainant unavailable' }} · Current status: {{ $case->status }}</option>
                @endforeach
            </select>
            @error('case_id')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
        </div>
        <div class="md:col-span-2">
            <label class="mb-1 block text-sm font-medium text-slate-700" for="hearing-title">Title</label>
            <input id="hearing-title" readonly aria-readonly="true" value="{{ $cases->firstWhere('id', old('case_id', $caseId))?->category?->name }}" @class(['w-full rounded-xl border px-3 py-2.5', 'border-red-500' => $errors->has('title'), 'border-slate-300' => ! $errors->has('title')]) required>
            @error('title')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="hearing-type" class="mb-1 block text-sm font-medium text-slate-700">Hearing type</label>
            <select id="hearing-type" name="hearing_type" class="w-full rounded-xl border border-slate-300 px-3 py-2.5" required>
                @foreach($canManageHearings ? ['Mediation', 'Conciliation'] : ['Mediation'] as $type)
                    <option value="{{ $type }}" @selected(old('hearing_type', isset($hearing) ? $hearing->hearing_type : ($procedure === 'conciliation' ? 'Conciliation' : 'Mediation')) === $type)>{{ $type }}</option>
                @endforeach
            </select>
            @error('hearing_type')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
        </div>
        @include('hearings._schedule-date-time', ['scheduledAt' => $scheduledDate ? \Illuminate\Support\Carbon::parse($scheduledDate)->startOfDay() : null])
        <div>
            <label class="mb-1 block text-sm font-medium text-slate-700" for="hearing-location">Location</label>
            <input id="hearing-location" name="location" value="{{ old('location') }}" @class(['w-full rounded-xl border px-3 py-2.5', 'border-red-500' => $errors->has('location'), 'border-slate-300' => ! $errors->has('location')]) required>
            @error('location')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
        </div>
        <div class="md:col-span-2">
            <button type="submit" class="rounded-xl bg-[#800000] px-5 py-2.5 text-sm font-semibold text-white hover:bg-[#600000]">Save hearing</button>
        </div>
    </form>
    @endif
</div>
@endsection
