@extends('layouts.app')
@section('content')
<div class="space-y-4">
    @component('layouts.module-header', ['title' => 'Official Book · '.$case->case_number, 'description' => $case->title])
        @slot('actions')<a class="module-header-action" href="{{ $registerUrl }}">Register</a><a class="module-header-action" href="{{ route('cases.show', $case) }}">Case details and documents</a>@endslot
    @endcomponent
    <div class="grid gap-3 md:grid-cols-2">
        @foreach(['Case Identification' => ['case_number', 'title'], 'Filing Information' => ['filing_date', 'receipt'], 'Parties' => ['complainant', 'respondent'], 'Nature of Case' => ['criminal', 'civil', 'others'], 'Hearing Information' => ['summons_issued', 'first_hearing', 'final_hearing'], 'Action Taken' => ['mediated', 'conciliated', 'arbitrated', 'repudiated', 'dismissed', 'certified', 'action_date'], 'Execution' => array_diff(array_keys(\App\Services\OfficialBookOfCases::GROUPS['Execution']), ['remarks']), 'Remarks' => ['remarks']] as $heading => $keys)
            <section class="rounded-xl border border-slate-200 bg-white p-4"><h2 class="mb-3 font-semibold">{{ $heading }}</h2><dl class="space-y-2 text-sm">@foreach($keys as $key)<div class="grid grid-cols-2 gap-3"><dt class="text-slate-500">{{ array_merge(...array_values(\App\Services\OfficialBookOfCases::GROUPS))[$key] }}</dt><dd class="break-words whitespace-pre-wrap">{{ filled($entry[$key]) ? $entry[$key] : 'Not recorded' }}</dd></div>@endforeach</dl></section>
        @endforeach
    </div>
    @if(auth()->user()->canAccess('manage_cases'))
    <details class="rounded-xl border border-slate-200 bg-white p-4" @if($errors->any()) open @endif>
        <summary class="cursor-pointer font-semibold text-[#750B29]">Complete or correct register-specific information</summary>
        <p class="mt-3 text-sm text-slate-500">Record confirmed facts only. Dates below do not issue documents, mark service, close proceedings, or determine legal eligibility. Edit parties and complaint details through the existing case workflow.</p>
        <form method="POST" action="{{ route('official-book.update', $case) }}" class="mt-4 grid gap-4 md:grid-cols-2">
            @csrf @method('PUT')
            @include('official-book._classification', ['registerEntry' => true])
            <fieldset class="space-y-3 rounded-xl border p-3"><legend class="px-1 font-semibold">Actual hearings</legend>
                @forelse($case->mediationSessions->where('status', 'Completed') as $hearing)
                    <label class="block text-sm">{{ $hearing->hearing_type }} #{{ $hearing->id }} · scheduled {{ $hearing->scheduled_at?->format('Y-m-d') }}<input type="date" name="hearings[{{ $hearing->id }}]" value="{{ old('hearings.'.$hearing->id, $case->official_register['hearings'][$hearing->id] ?? '') }}" max="{{ now()->toDateString() }}" class="mt-1 w-full"></label>
                @empty<p class="text-sm text-slate-500">No completed hearings. Scheduled hearings are not treated as held.</p>@endforelse
                <label class="block text-sm">Confirmed final hearing<select name="final_hearing_id" class="mt-1 w-full"><option value="">Not confirmed</option>@foreach($case->mediationSessions->where('status', 'Completed') as $hearing)<option value="{{ $hearing->id }}" @selected(old('final_hearing_id', $case->official_register['final_hearing_id'] ?? '') == $hearing->id)>Hearing #{{ $hearing->id }} · {{ $hearing->hearing_type }}</option>@endforeach</select></label>
            </fieldset>
            <fieldset class="grid gap-3 rounded-xl border p-3 sm:grid-cols-2"><legend class="px-1 font-semibold">Recorded action dates</legend>
                @foreach(\App\Services\OfficialBookOfCases::MANUAL_ACTIONS as $action)<label class="text-sm">{{ $action }}<input type="date" name="actions[{{ $action }}]" value="{{ old('actions.'.$action, $case->official_register['actions'][$action] ?? '') }}" max="{{ now()->toDateString() }}" class="mt-1 w-full"></label>@endforeach
                <p class="text-xs text-slate-500 sm:col-span-2">Confirmed actual hearings and issued certifications are included automatically. Record certification issuance through the existing Referral &amp; CFA workflow. These dates supplement proceedings not otherwise captured.</p>
            </fieldset>
            <fieldset class="grid gap-3 rounded-xl border p-3 md:col-span-2 md:grid-cols-3"><legend class="px-1 font-semibold">Execution · recorded events (KP Forms 23, 24 and 25)</legend>
                <label>Method<select name="execution[method]" class="mt-1 w-full"><option value="">Not recorded</option>@foreach(['Voluntary', 'By the Lupon'] as $method)<option @selected(old('execution.method', $case->official_register['execution']['method'] ?? '') === $method)>{{ $method }}</option>@endforeach</select></label>
                @foreach(['motion_filed', 'motion_hearing', 'execution_notice', 'compliance'] as $key)<label class="text-sm">{{ \App\Services\OfficialBookOfCases::GROUPS['Execution'][$key] }}<input type="date" name="execution[{{ $key }}]" value="{{ old('execution.'.$key, $case->official_register['execution'][$key] ?? '') }}" max="{{ now()->toDateString() }}" class="mt-1 w-full"></label>@endforeach
            </fieldset>
            <label class="md:col-span-2">Register-specific Remarks<textarea name="remarks" maxlength="5000" rows="3" class="mt-1 w-full">{{ old('remarks', $case->official_register['remarks'] ?? '') }}</textarea></label>
            <label class="flex items-start gap-2 text-sm md:col-span-2"><input type="checkbox" name="confirmed" value="1" required class="mt-1">I confirm these entries describe actual recorded events and authorized corrections.</label>
            <div class="flex gap-2 md:col-span-2"><button class="rounded-lg bg-[#750B29] px-4 py-2 text-white">Save register information</button><a class="rounded-lg border px-4 py-2" href="{{ route('official-book.show', $case) }}">Cancel</a></div>
        </form>
    </details>
    @endif
</div>
@endsection
