@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-3xl space-y-4">
    @include('layouts.module-header', [
        'title' => 'Edit hearing',
        'actionUrl' => request()->boolean('return_to_calendar')
            ? route('hearings.index', array_filter(['calendar_year' => request('calendar_year'), 'calendar_month' => request('calendar_month'), 'calendar_date' => request('calendar_date'), 'calendar_search' => request('calendar_search'), 'calendar_filter' => request('calendar_filter'), 'hearing_id' => $hearing->id]))
            : route('cases.open', $hearing->case_id),
        'actionLabel' => request()->boolean('return_to_calendar') ? 'Back to calendar' : 'View case',
    ])

    <form method="POST" action="{{ route('hearings.update', $hearing) }}" class="grid gap-6 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm md:grid-cols-2">
        @csrf
        @method('PUT')
        @if(request()->boolean('return_to_calendar'))
            <input type="hidden" name="return_to_calendar" value="1">
            <input type="hidden" name="calendar_year" value="{{ request('calendar_year') }}">
            <input type="hidden" name="calendar_month" value="{{ request('calendar_month') }}">
            <input type="hidden" name="calendar_date" value="{{ request('calendar_date') }}">
            <input type="hidden" name="calendar_search" value="{{ request('calendar_search') }}">
            <input type="hidden" name="calendar_filter" value="{{ request('calendar_filter') }}">
        @endif
        <div class="md:col-span-2">
            <span class="mb-1 block text-sm font-medium text-slate-700">Case</span>
            <p class="rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm text-slate-700">
                {{ $hearing->case?->case_number ?? 'Case unavailable' }} · {{ $hearing->case?->complainant_display_name ?? 'Complainant unavailable' }} · Current status: {{ $hearing->case?->status ?? 'Unavailable' }}
            </p>
        </div>
        <div class="md:col-span-2">
            <label class="mb-1 block text-sm font-medium text-slate-700" for="hearing-title">Title</label>
            <input id="hearing-title" readonly aria-readonly="true" value="{{ $hearing->title }}" @class(['w-full rounded-xl border px-3 py-2.5', 'border-red-500' => $errors->has('title'), 'border-slate-300' => ! $errors->has('title')]) required>
            @error('title')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="hearing-type" class="mb-1 block text-sm font-medium text-slate-700">Hearing type</label>
            <select id="hearing-type" name="hearing_type" class="w-full rounded-xl border border-slate-300 px-3 py-2.5" required>
                @foreach(['Mediation', 'Conciliation'] as $type)
                    <option value="{{ $type }}" @selected(old('hearing_type', isset($hearing) ? $hearing->hearing_type : ($procedure === 'conciliation' ? 'Conciliation' : 'Mediation')) === $type)>{{ $type }}</option>
                @endforeach
            </select>
            @error('hearing_type')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
        </div>
        <div id="schedule-date">
            @include('hearings._schedule-date-time', ['scheduledAt' => $hearing->scheduled_at])
        </div>
        <div>
            <label class="mb-1 block text-sm font-medium text-slate-700" for="hearing-location">Location</label>
            <input id="hearing-location" name="location" value="{{ old('location', $hearing->location) }}" @class(['w-full rounded-xl border px-3 py-2.5', 'border-red-500' => $errors->has('location'), 'border-slate-300' => ! $errors->has('location')]) required>
            @error('location')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
        </div>
        <div class="md:col-span-2">
            <button type="submit" class="rounded-xl bg-[#800000] px-5 py-2.5 text-sm font-semibold text-white hover:bg-[#600000]">Update hearing</button>
        </div>
    </form>
</div>
@endsection
