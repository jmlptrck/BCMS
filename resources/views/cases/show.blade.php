@extends('layouts.app')

@section('content')
@php
    $ongoingStatuses = [
        'Under Assessment',
        'Pending Mediation',
        'Under Mediation',
        'For Pangkat Constitution',
        'Pending Conciliation',
        'Under Conciliation',
        'For Documentation',
    ];
    $outcomeStatuses = ['Settled', 'Unresolved', 'Referred', 'Arbitration'];
    $caseIsClosed = $case->closed_at || $case->status === 'Closed';
    $procedureStage = 0;
    if ($caseIsClosed) {
        $procedureStage = 4;
    } elseif (in_array($case->status, $outcomeStatuses, true)) {
        $procedureStage = 3;
    } elseif (in_array($case->status, $ongoingStatuses, true)) {
        $procedureStage = 2;
    } elseif ($case->status === 'Scheduled') {
        $procedureStage = 1;
    }

    $procedureStages = [
        ['label' => 'Received', 'stage' => 0],
        ['label' => 'Scheduled', 'stage' => 1],
        ['label' => 'Ongoing', 'stage' => 2],
        ['label' => in_array($case->status, $outcomeStatuses, true) ? $case->status : 'Outcome', 'stage' => 3],
        ['label' => 'Closed', 'stage' => 4],
    ];

    $nextActionUrl = $nextAction['url'];
    $nextActionLabel = $nextAction['label'];
@endphp

<div class="space-y-4">
    @component('layouts.module-header', ['title' => $case->case_number])
        @slot('titleDetails')
            @include('cases._approval-badge')
            <span class="mt-0.5 inline-flex items-center gap-1.5 rounded-full bg-white px-2.5 py-1 text-xs font-semibold text-slate-900">
                <span aria-hidden="true" class="size-2 rounded-full" style="background-color: {{ $case->status_color }};"></span>
                {{ $case->status }}
            </span>
        @endslot
        @slot('actions')
            @if(! $caseIsClosed)
                @if(auth()->user()->canAccess('manage_cases'))
                    <a href="{{ route('cases.edit', $case) }}" class="module-header-secondary">Edit Case</a>
                @endif
                @if(auth()->user()->canAccess('manage_hearings'))
                    @if($canScheduleHearing)
                        <a href="{{ route('hearings.create', ['case_id' => $case->id, ...($case->status === 'Unresolved' && ! $cfaEligibility['final_conciliation_recorded'] ? ['procedure' => 'conciliation'] : [])]) }}" class="module-header-action">{{ $case->status === 'Unresolved' && ! $cfaEligibility['final_conciliation_recorded'] ? 'Schedule conciliation' : 'Schedule hearing' }}</a>
                    @else
                        <button type="button" disabled class="module-header-secondary" title="{{ $hearingIneligibilityMessage }}">Schedule unavailable</button>
                    @endif
                @endif
            @else
                <span class="max-w-sm rounded-xl border border-white/30 bg-white/10 px-3 py-1.5 text-xs font-semibold text-white">Case Closed — Read-Only Mode. This case has been officially closed. Its records are protected from further modification.</span>
            @endif
        @endslot
    @endcomponent

    <div class="rounded-2xl border border-slate-200 bg-white px-4 py-3 shadow-sm sm:px-5" aria-label="Case procedure progress">
        <ol class="grid grid-cols-5 gap-1">
            @foreach($procedureStages as $item)
                @php
                    $isComplete = $item['stage'] < $procedureStage;
                    $isCurrent = $item['stage'] === $procedureStage;
                @endphp
                <li class="min-w-0 text-center" aria-current="{{ $isCurrent ? 'step' : 'false' }}">
                    <div class="flex items-center">
                        @if(! $loop->first)<span class="h-0.5 flex-1 {{ $isComplete || $isCurrent ? 'bg-[#800000]' : 'bg-slate-200' }}"></span>@else<span class="flex-1"></span>@endif
                        <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full text-[10px] font-bold {{ $isComplete ? 'bg-[#800000] text-white' : ($isCurrent ? 'border-2 border-[#800000] bg-white text-[#800000]' : 'border border-slate-300 bg-white text-slate-400') }}">
                            {{ $isComplete ? '✓' : $item['stage'] + 1 }}
                        </span>
                        @if(! $loop->last)<span class="h-0.5 flex-1 {{ $isComplete ? 'bg-[#800000]' : 'bg-slate-200' }}"></span>@else<span class="flex-1"></span>@endif
                    </div>
                    <span class="mt-1 block truncate text-[11px] {{ $isCurrent ? 'font-bold text-[#800000]' : ($isComplete ? 'font-semibold text-slate-700' : 'text-slate-400') }}">{{ $item['label'] }}</span>
                </li>
            @endforeach
        </ol>
    </div>

    <div class="grid gap-3 lg:grid-cols-[minmax(0,1fr)_auto]">
        <section class="rounded-xl border border-[#800000]/15 bg-[#800000]/5 px-4 py-3" aria-labelledby="next-action-heading">
            <div class="flex items-start gap-3">
                <span class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-[#800000] text-sm font-bold text-white">!</span>
                <div class="min-w-0">
                    <h2 id="next-action-heading" class="text-sm font-bold text-slate-900">Recommended next action</h2>
                    <p class="mt-0.5 text-sm text-slate-700">Recommended next action: {{ $nextActionLabel }}.</p>
                </div>
            </div>
        </section>
        @if($nextActionUrl)
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ $nextActionUrl }}" class="inline-flex items-center justify-center rounded-xl border border-[#800000]/30 bg-[#800000] px-4 py-3 text-sm font-semibold text-white hover:bg-[#600000]">{{ $nextActionLabel }}</a>
                @if(! empty($nextAction['alternative']))
                    <form method="POST" action="{{ $nextAction['alternative']['url'] }}">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="status" value="{{ $nextAction['alternative']['status'] }}">
                        <button type="submit" class="inline-flex min-h-11 items-center justify-center rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm font-semibold text-slate-700 hover:bg-slate-50">{{ $nextAction['alternative']['label'] }}</button>
                    </form>
                @endif
            </div>
        @endif
    </div>

    <details class="rounded-2xl border border-slate-200 bg-white shadow-sm" open>
        <summary class="flex cursor-pointer list-none items-center justify-between px-4 py-3 font-semibold text-slate-900">
            <span>Case information</span>
            <span class="text-xs font-medium text-slate-500">Expand / collapse</span>
        </summary>
        <dl class="grid grid-cols-1 gap-x-5 gap-y-3 border-t border-slate-100 px-4 py-4 text-sm sm:grid-cols-2 lg:grid-cols-3">
            <div class="min-w-0"><dt class="text-xs font-medium text-slate-500">Title</dt><dd class="mt-0.5 break-words font-semibold text-slate-900">{{ $case->title }}</dd></div>
            <div class="min-w-0"><dt class="text-xs font-medium text-slate-500">Outcome</dt><dd class="mt-0.5 break-words font-medium text-slate-800">{{ $case->case_outcome ?: 'Pending' }}</dd></div>
            <div class="min-w-0"><dt class="text-xs font-medium text-slate-500">Complainant</dt><dd class="mt-0.5 break-words font-medium text-slate-800">{{ $case->complainant_display_name ?: 'Unavailable' }}</dd></div>
            <div class="min-w-0"><dt class="text-xs font-medium text-slate-500">Category</dt><dd class="mt-0.5 break-words font-medium text-slate-800">{{ $case->category?->name ?: 'General' }}</dd></div>
            <div class="min-w-0"><dt class="text-xs font-medium text-slate-500">Incident date</dt><dd class="mt-0.5 font-medium text-slate-800">{{ $case->incident_date?->format('M d, Y') ?: 'Not recorded' }}</dd></div>
            <div class="min-w-0"><dt class="text-xs font-medium text-slate-500">Complaint date</dt><dd class="mt-0.5 font-medium text-slate-800">{{ $case->complaint_date?->format('M d, Y') ?: 'Not recorded' }}</dd></div>
            <div class="min-w-0 sm:col-span-2 lg:col-span-3"><dt class="text-xs font-medium text-slate-500">Incident location</dt><dd class="mt-0.5 break-words text-slate-800">{{ $case->incident_location ?: 'Not recorded' }}</dd></div>
            <div class="min-w-0 sm:col-span-2 lg:col-span-3"><dt class="text-xs font-medium text-slate-500">Complaint description</dt><dd class="mt-0.5 whitespace-pre-wrap break-words leading-6 text-slate-700">{{ $case->complaint_description ?: 'No description recorded.' }}</dd></div>
            <div class="min-w-0 sm:col-span-2 lg:col-span-3">
                <dt class="text-xs font-medium text-slate-500">Respondents</dt>
                <dd class="mt-1 flex flex-wrap gap-1.5">
                    {{ $case->respondent_display_name }}
                </dd>
            </div>
        </dl>
    </details>

    <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <nav class="overflow-x-auto border-b border-slate-200 px-2" role="tablist" aria-label="Case management sections">
            @foreach([
                'overview' => 'Overview',
                'hearings' => 'Hearings',
                'resolution' => 'Resolution',
                'documents' => 'Documents',
                'referral' => 'Referral & CFA',
                'closure' => 'Case Closure',
                'history' => 'Case History',
            ] as $tabId => $tabLabel)
                <button type="button" role="tab" id="tab-{{ $tabId }}" data-case-tab="{{ $tabId }}" aria-controls="panel-{{ $tabId }}" aria-selected="{{ $tabId === 'overview' ? 'true' : 'false' }}" class="case-tab px-3 py-3 text-sm font-semibold whitespace-nowrap {{ $tabId === 'overview' ? 'border-b-2 border-[#800000] text-[#800000]' : 'border-b-2 border-transparent text-slate-500 hover:text-slate-800' }}">{{ $tabLabel }}</button>
            @endforeach
        </nav>

        <div class="p-4 sm:p-5">
            <section id="panel-overview" data-case-panel="overview" role="tabpanel" aria-labelledby="tab-overview" class="space-y-4">
                @if($case->approval_status === \App\Models\CaseModel::ACCEPTED)
                    <div class="rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-950">
                        <h2 class="font-semibold">Accepted for KP proceedings</h2>
                        <p>{{ $case->approvalReviewer?->name ?? 'Former user' }} · {{ $case->approval_reviewed_at?->timezone('Asia/Manila')->format('M j, Y g:i A') }}</p>
                        @if($case->approval_remarks)<p class="mt-1 whitespace-pre-wrap wrap-anywhere">{{ $case->approval_remarks }}</p>@endif
                    </div>
                @endif
                <div class="rounded-xl border border-slate-200 p-4">
                    <h2 class="font-semibold">Complaint details and requested relief</h2>
                    <p class="mt-2 whitespace-pre-wrap text-sm">{{ $case->complaint_description }}</p>
                    <h3 class="mt-3 text-sm font-semibold">Requested relief or desired action</h3>
                    <p class="mt-1 whitespace-pre-wrap text-sm">{{ $case->requested_relief ?: 'Not recorded.' }}</p>
                    <div class="mt-4 grid gap-3 sm:grid-cols-2">
                        @foreach($case->parties->where('active', true) as $party)
                        <div class="rounded-lg bg-slate-50 p-3 text-sm"><strong>{{ ucfirst($party->role) }}: {{ $party->full_name }}</strong><br>{{ $party->address }}<br>{{ $party->contact_number }}@if($party->capacity)<br>{{ $party->capacity }}@endif</div>
                        @endforeach
                    </div>
                </div>
                @if(auth()->user()->canAccess('manage_hearings') && $case->mediationSessions->isNotEmpty())
                    <details open class="rounded-xl border border-[#800000]/20 bg-[#800000]/5 p-4">
                        <summary class="cursor-pointer font-semibold text-slate-900">Hearing actions</summary>
                        <div class="mt-3 grid gap-3 lg:grid-cols-2">
                            @foreach($case->mediationSessions->sortByDesc('scheduled_at')->take(2) as $hearing)
                                <article class="rounded-xl border border-white bg-white p-3">
                                    <p class="font-semibold text-slate-800">{{ $hearing->title }}</p>
                                    <p class="mt-1 text-xs text-slate-600">{{ $hearing->scheduled_at?->format('M d, Y h:i A') ?: 'Date not set' }} · {{ $hearing->status }}</p>
                                    @include('hearings._management', ['hearing' => $hearing, 'canManageHearings' => true, 'statusService' => $statusService])
                                </article>
                            @endforeach
                        </div>
                    </details>
                @endif
                @if(auth()->user()->canAccess('manage_resolutions'))
                    <details class="rounded-xl border border-slate-200 p-4">
                        <summary class="cursor-pointer font-semibold text-slate-900">Resolution actions</summary>
                        @if($case->resolution)
                            @include('resolutions._form', ['resolution' => $case->resolution])
                        @elseif($canRecordResolution)
                            @include('resolutions._form', ['cases' => $resolutionFormCases, 'caseId' => $case->id])
                        @else
                            <p class="mt-3 rounded-lg bg-slate-50 p-3 text-sm text-slate-600">{{ $resolutionIneligibilityMessage ?: 'A resolution cannot be recorded at this stage.' }}</p>
                        @endif
                    </details>
                @endif
                @if(auth()->user()->canAccess('manage_cases') && $canRecordAssessment)
                    <div class="grid gap-4 lg:grid-cols-2">
                        @unless(auth()->user()->hasRole('Barangay Secretary'))
                        <section class="rounded-xl border border-slate-200 p-4">
                            <h2 class="font-semibold text-slate-900">Initial assessment</h2>
                            <p class="mt-1 text-xs text-slate-500">Record the eligibility and venue review before continuing the procedure.</p>
                            <form method="POST" action="{{ route('cases.assessment.store', $case) }}" enctype="multipart/form-data" class="mt-3 grid gap-3 sm:grid-cols-2">
                                @csrf
                                <label class="text-xs font-medium text-slate-700">Eligible for KP
                                    <select name="eligible_for_kp" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" required>
                                        <option value="1" {{ old('eligible_for_kp', '1') == '1' ? 'selected' : '' }}>Yes</option>
                                        <option value="0" {{ old('eligible_for_kp') == '0' ? 'selected' : '' }}>No</option>
                                    </select>
                                </label>
                                <label class="text-xs font-medium text-slate-700">Proper venue
                                    <select name="proper_venue" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" required>
                                        <option value="1" {{ old('proper_venue', '1') == '1' ? 'selected' : '' }}>Yes</option>
                                        <option value="0" {{ old('proper_venue') == '0' ? 'selected' : '' }}>No</option>
                                    </select>
                                </label>
                                <label class="text-xs font-medium text-slate-700 sm:col-span-2">Assessment result
                                    <select name="assessment_result" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" required>
                                        @foreach(['Pending Assessment', 'Accepted for KP Proceedings', 'Not Within KP Jurisdiction', 'Wrong Venue', 'Referred to Appropriate Authority', 'Requires Further Review'] as $result)
                                            <option value="{{ $result }}" {{ old('assessment_result', 'Pending Assessment') == $result ? 'selected' : '' }}>{{ $result }}</option>
                                        @endforeach
                                    </select>
                                </label>
                                <label class="text-xs font-medium text-slate-700">Assessment date
                                    <input type="date" name="assessment_date" value="{{ old('assessment_date', now()->format('Y-m-d')) }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" required>
                                </label>
                                <label class="text-xs font-medium text-slate-700">Supporting document
                                    <input type="file" name="supporting_document" class="mt-1 w-full rounded-lg border border-slate-300 px-2 py-1.5 text-sm">
                                </label>
                                <label class="text-xs font-medium text-slate-700 sm:col-span-2">Referral reason
                                    <textarea name="referral_reason" rows="2" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">{{ old('referral_reason') }}</textarea>
                                </label>
                                <div class="sm:col-span-2"><button type="submit" class="rounded-lg bg-[#800000] px-4 py-2 text-sm font-semibold text-white hover:bg-[#600000]">Record assessment</button></div>
                            </form>
                        </section>
                        @endunless

                        <section @class([
                            'rounded-xl border border-slate-200 p-4',
                            'lg:col-span-2' => auth()->user()->hasRole('Barangay Secretary'),
                        ])>
                            <h2 class="font-semibold text-slate-900">Current next step</h2>
                            <p class="mt-2 text-sm text-slate-600">The recommended action is <span class="font-semibold text-slate-800">{{ $nextActionLabel }}</span>. Use the procedure tabs to review or record case activity.</p>
                        </section>
                    </div>
                @else
                    <p class="rounded-xl border border-slate-200 bg-slate-50 p-4 text-sm text-slate-600">This case is in the {{ $case->status }} stage. Use the relevant procedure tab for permitted actions.</p>
                @endif
            </section>

            <section id="panel-hearings" data-case-panel="hearings" role="tabpanel" aria-labelledby="tab-hearings" hidden>
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="font-semibold text-slate-900">Hearings</h2>
                    @if(auth()->user()->canAccess('manage_hearings') && $canScheduleHearing)
                        <a href="{{ route('hearings.create', ['case_id' => $case->id]) }}" class="rounded-lg bg-[#800000] px-3 py-2 text-sm font-semibold text-white hover:bg-[#600000]">Schedule hearing</a>
                    @elseif(auth()->user()->canAccess('manage_hearings'))
                        <span class="text-xs text-slate-500">{{ $hearingIneligibilityMessage }}</span>
                    @endif
                </div>
                <div class="mt-3 grid gap-2 md:grid-cols-2">
                    @forelse($case->mediationSessions as $hearing)
                        <article class="min-w-0 rounded-xl border border-slate-200 p-3">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <p class="break-words font-semibold text-slate-800">{{ $hearing->title }}</p>
                                    <p class="mt-1 text-xs text-slate-600">{{ $hearing->scheduled_at?->format('M d, Y h:i A') ?: 'Date not set' }} · {{ $hearing->status }}</p>
                                    @if($hearing->location)<p class="mt-1 break-words text-xs text-slate-500">{{ $hearing->location }}</p>@endif
                                </div>
                            </div>
                            @include('hearings._management', ['hearing' => $hearing, 'canManageHearings' => auth()->user()->canAccess('manage_hearings'), 'statusService' => $statusService])
                        </article>
                    @empty
                        <p class="rounded-xl border border-dashed border-slate-200 p-4 text-sm text-slate-500 md:col-span-2">No hearings scheduled.</p>
                    @endforelse
                </div>
            </section>

            <section id="panel-resolution" data-case-panel="resolution" role="tabpanel" aria-labelledby="tab-resolution" hidden>
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="font-semibold text-slate-900">Resolution</h2>
                    @if(auth()->user()->canAccess('manage_resolutions') && ! $caseIsClosed)
                        @if($case->resolution)
                            <a href="{{ route('resolutions.edit', $case->resolution) }}" class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold text-[#800000] hover:bg-slate-50">Edit resolution</a>
                        @elseif($canRecordResolution)
                            <a href="{{ route('resolutions.create', ['case_id' => $case->id]) }}" class="rounded-lg bg-[#800000] px-3 py-2 text-sm font-semibold text-white hover:bg-[#600000]">Record resolution</a>
                        @endif
                    @endif
                </div>
                @if($case->resolution)
                    <dl class="mt-3 grid gap-3 text-sm sm:grid-cols-2">
                        <div><dt class="text-xs text-slate-500">Outcome</dt><dd class="mt-0.5 font-semibold text-slate-800">{{ $case->resolution->successful_settlement ? 'Settled' : 'Unresolved' }}</dd></div>
                        <div><dt class="text-xs text-slate-500">Date</dt><dd class="mt-0.5 font-medium text-slate-800">{{ $case->resolution->settlement_date?->format('M d, Y') ?: 'Not provided' }}</dd></div>
                        <div class="sm:col-span-2"><dt class="text-xs text-slate-500">Final resolution</dt><dd class="mt-0.5 whitespace-pre-wrap break-words text-slate-700">{{ $case->resolution->final_resolution ?: 'Not provided' }}</dd></div>
                        @if($case->resolution->remarks)<div class="sm:col-span-2"><dt class="text-xs text-slate-500">Remarks</dt><dd class="mt-0.5 whitespace-pre-wrap break-words text-slate-700">{{ $case->resolution->remarks }}</dd></div>@endif
                    </dl>
                @else
                    <div class="mt-3 rounded-xl border border-dashed border-slate-200 p-4 text-sm text-slate-500">
                        <p>No resolution recorded.</p>
                        @if(! $caseIsClosed)<p class="mt-1">{{ $canRecordResolution ? 'Record a resolution only after the procedure permits it.' : $resolutionIneligibilityMessage }}</p>@endif
                    </div>
                @endif
            </section>

            <section id="panel-referral" data-case-panel="referral" role="tabpanel" aria-labelledby="tab-referral" hidden>
                <div class="grid gap-4 lg:grid-cols-2">
                    <section>
                        <h2 class="font-semibold text-slate-900">Referrals</h2>
                        @if(auth()->user()->canAccess('manage_cases') && $case->status === 'Unresolved' && $cfaEligibility['unresolved'] && $cfaEligibility['final_conciliation_recorded'] && ! $caseIsClosed)
                            <form method="POST" action="{{ route('cases.referrals.store', $case) }}" class="mt-3 grid gap-3 sm:grid-cols-2">
                                @csrf
                                <label class="text-xs font-medium text-slate-700 sm:col-span-2">Receiving office
                                    <input name="receiving_office" value="{{ old('receiving_office') }}" required @class(['mt-1 w-full rounded-lg border px-3 py-2 text-sm', 'border-red-500' => $errors->has('receiving_office'), 'border-slate-300' => ! $errors->has('receiving_office')])>
                                    @error('receiving_office')<p class="text-sm text-red-700">{{ $message }}</p>@enderror
                                </label>
                                <label class="text-xs font-medium text-slate-700">Referral date
                                    <input type="date" name="referral_date" value="{{ old('referral_date', now()->format('Y-m-d')) }}" required @class(['mt-1 w-full rounded-lg border px-3 py-2 text-sm', 'border-red-500' => $errors->has('referral_date'), 'border-slate-300' => ! $errors->has('referral_date')])>
                                    @error('referral_date')<p class="text-sm text-red-700">{{ $message }}</p>@enderror
                                </label>
                                <label class="text-xs font-medium text-slate-700">Reference number
                                    <input name="reference_number" value="{{ old('reference_number') }}" @class(['mt-1 w-full rounded-lg border px-3 py-2 text-sm', 'border-red-500' => $errors->has('reference_number'), 'border-slate-300' => ! $errors->has('reference_number')])>
                                    @error('reference_number')<p class="text-sm text-red-700">{{ $message }}</p>@enderror
                                </label>
                                <div class="sm:col-span-2"><button type="submit" class="rounded-lg bg-[#800000] px-3 py-2 text-sm font-semibold text-white">Record referral</button></div>
                            </form>
                        @elseif(! $caseIsClosed)
                            <p class="mt-3 rounded-lg border border-slate-200 bg-slate-50 p-3 text-sm text-slate-600">{{ $case->status === 'Unresolved' ? 'Record and verify the non-settlement outcome and applicable final conciliation proceedings before recording a referral.' : 'Referrals can be recorded only after an eligible unresolved outcome.' }}</p>
                        @endif
                        <div class="mt-3 space-y-2">
                            @forelse($case->referrals as $referral)
                                <article class="rounded-xl border border-slate-200 p-3">
                                    <p class="text-sm font-semibold text-slate-800">{{ $referral->receiving_office }} · {{ $referral->status }}</p>
                                    <p class="mt-1 text-xs text-slate-500">{{ $referral->referral_date?->format('M d, Y') ?: 'Date not recorded' }} · {{ $referral->reference_number ?: 'No reference number' }}</p>
                                    @if($referral->remarks)<p class="mt-1 break-words text-xs text-slate-600">{{ $referral->remarks }}</p>@endif
                                    @if($referral->status === 'Completed')
                                        <p class="mt-1 text-xs text-emerald-700">Completed {{ $referral->completed_at?->format('M d, Y h:i A') ?: 'date unavailable' }} by {{ $referral->completer?->name ?: 'Former user' }}</p>
                                    @endif
                                    @if($referral->status === 'Pending' && auth()->user()->canAccess('manage_cases'))
                                        <form method="POST" action="{{ route('cases.referrals.complete', [$case, $referral]) }}" data-confirm="Mark this referral as completed?" class="mt-2">
                                            @csrf
                                            <button type="submit" class="rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs font-semibold text-slate-700">Mark completed</button>
                                        </form>
                                    @endif
                                </article>
                            @empty
                                <p class="rounded-xl border border-dashed border-slate-200 p-3 text-sm text-slate-500">No referrals recorded.</p>
                            @endforelse
                        </div>
                    </section>

                    <section>
                        <h2 class="font-semibold text-slate-900">Certificate to File Action</h2>
                        <p class="mt-2 text-xs leading-5 text-slate-600">{{ $cfaEligibility['reason'] }}</p>
                        @if(auth()->user()->canManageCertificates() && ! $caseIsClosed && $case->permitsCaseProcessing())
                            @if($latestCertificate?->status === 'Eligibility Reviewed')
                                @php($reviewedCertificateSnapshot = json_decode((string) $latestCertificate->template_snapshot, true) ?: [])
                                <div class="mt-3 rounded-lg border border-slate-200 bg-slate-50 p-3 text-sm">
                                    <p><strong>Selected form:</strong> {{ \App\Services\CfaEligibilityService::TYPES[$reviewedCertificateSnapshot['certificate_type'] ?? 'unsuccessful_conciliation'] ?? 'Certificate to File Action' }}</p>
                                    @if(filled($reviewedCertificateSnapshot['basis_details'] ?? null))
                                        <p class="mt-1 whitespace-pre-line"><strong>Supporting facts:</strong> {{ $reviewedCertificateSnapshot['basis_details'] }}</p>
                                    @endif
                                </div>
                                <form method="POST" action="{{ route('cases.certificates.store', $case) }}" data-confirm="Prepare the selected CFA draft using the recorded case information?" class="mt-3 space-y-2">
                                    @csrf
                                    <p class="text-xs leading-5 text-slate-600">The selected form and supporting facts were saved with the eligibility review. Review the generated draft before approval or printing.</p>
                                    <button type="submit" class="rounded-lg bg-[#800000] px-3 py-2 text-sm font-semibold text-white">Prepare selected CFA</button>
                                </form>
                            @elseif(! in_array($latestCertificate?->status, ['Draft', 'Approved'], true))
                                <form method="POST" action="{{ route('cases.certificates.review', $case) }}" data-confirm="Record your review of the selected CFA basis? This does not itself establish legal eligibility." class="mt-3 space-y-3">
                                    @csrf
                                    <label for="certificate-type" class="block text-xs font-semibold text-slate-700">Choose the CFA form and basis</label>
                                    <select id="certificate-type" name="certificate_type" required class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 sm:max-w-md">
                                        @foreach(\App\Services\CfaEligibilityService::TYPES as $type => $label)
                                            <option value="{{ $type }}" @selected(old('certificate_type', 'unsuccessful_conciliation') === $type)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                    @error('certificate_type')<p class="text-sm text-red-700">{{ $message }}</p>@enderror
                                    <p class="text-xs leading-5 text-slate-600">Form 20-A: failed Pangkat conciliation. Form 20: recorded settlement with a sworn repudiation. Form 20-B: respondent willfully failed to appear before the Pangkat without justifiable reason. Confirm the supporting records before choosing a form.</p>
                                    <label for="basis-details" class="block text-xs font-semibold text-slate-700">Supporting facts for the selected basis <span class="font-normal text-slate-500">(required for Forms 20 and 20-B)</span></label>
                                    <textarea id="basis-details" name="basis_details" rows="4" maxlength="5000" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" placeholder="Form 20: who repudiated, date and grounds stated under oath before the Punong Barangay. Form 20-B: respondent, Pangkat hearing date, notice/service facts, and nonappearance without justifiable reason.">{{ old('basis_details') }}</textarea>
                                    @error('basis_details')<p class="text-sm text-red-700">{{ $message }}</p>@enderror
                                    <label data-validation-group="eligibility_verified" class="flex items-start gap-2 text-sm text-slate-700">
                                        <input type="checkbox" name="eligibility_verified" value="1" required @checked(old('eligibility_verified')) @class(['mt-0.5 rounded', 'border-red-500' => $errors->has('eligibility_verified'), 'border-slate-300' => ! $errors->has('eligibility_verified')])>
                                        <span>I independently verified that this case meets the applicable requirements for CFA preparation.</span>
                                    </label>
                                    @error('eligibility_verified')<p class="text-sm text-red-700">{{ $message }}</p>@enderror
                                    @error('certificate')<p class="text-sm text-red-700">{{ $message }}</p>@enderror
                                    <button type="submit" class="rounded-lg border border-[#800000]/30 px-3 py-2 text-sm font-semibold text-[#800000]">Review CFA eligibility</button>
                                </form>
                            @endif
                        @elseif(! $caseIsClosed && auth()->user()->canManageCertificates())
                            <p class="mt-3 rounded-lg border border-slate-200 bg-slate-50 p-3 text-sm text-slate-600">This rejected complaint cannot proceed to CFA preparation.</p>
                        @elseif(! auth()->user()->canManageCertificates() && ! $caseIsClosed)
                            <p class="mt-3 rounded-lg border border-slate-200 bg-slate-50 p-3 text-sm text-slate-600">CFA preparation and approval are restricted to authorized personnel.</p>
                        @endif
                        @if(! $cfaTemplateApproved)
                            <p class="mt-3 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">No CFA template has been confirmed yet. A certificate-authorized secretary or administrator can review and confirm the templates in Settings; no captain account is required.</p>
                        @endif
                        <div class="mt-3 space-y-2">
                            @forelse($case->certificates as $certificate)
                                <a href="{{ route('cases.certificates.show', [$case, $certificate]) }}" class="block rounded-xl border border-slate-200 p-3 hover:bg-slate-50">
                                    <span class="block text-sm font-semibold text-slate-800">CFA #{{ $certificate->id }} · {{ $certificate->status }}</span>
                                    <span class="mt-1 block text-xs text-slate-500">Eligibility review {{ $certificate->eligibility_verified_at?->format('M d, Y h:i A') ?: 'not recorded' }} by {{ $certificate->eligibilityVerifier?->name ?: 'Former user' }} · Prepared {{ $certificate->prepared_at?->format('M d, Y h:i A') ?: 'not yet' }} by {{ $certificate->preparer?->name ?: 'Former user' }}</span>
                                </a>
                            @empty
                                <p class="rounded-xl border border-dashed border-slate-200 p-3 text-sm text-slate-500">No certificate activity recorded.</p>
                            @endforelse
                        </div>
                    </section>
                </div>
            </section>

            <section id="panel-documents" data-case-panel="documents" role="tabpanel" aria-labelledby="tab-documents" hidden>
                @include('cases.documents.index')
            </section>
            <section id="panel-closure" data-case-panel="closure" role="tabpanel" aria-labelledby="tab-closure" hidden>
                @if($caseIsClosed)
                    <div class="rounded-xl border border-slate-200 bg-slate-50 p-4">
                        <h2 class="font-semibold text-slate-900">Closed case record</h2>
                        <dl class="mt-3 grid gap-3 text-sm sm:grid-cols-2">
                            <div><dt class="text-xs text-slate-500">Original outcome</dt><dd class="mt-1 font-medium text-slate-800">{{ $case->case_outcome ?: 'Not recorded' }}</dd></div>
                            <div><dt class="text-xs text-slate-500">Closure date</dt><dd class="mt-1 font-medium text-slate-800">{{ $case->closed_at?->format('M d, Y') ?: 'Date unavailable' }}</dd></div>
                            <div class="sm:col-span-2"><dt class="text-xs text-slate-500">Closure reason</dt><dd class="mt-1 whitespace-pre-wrap break-words text-slate-700">{{ $case->closure_reason ?: 'No closure reason recorded.' }}</dd></div>
                            <div class="sm:col-span-2"><dt class="text-xs text-slate-500">Recorded by</dt><dd class="mt-1 text-slate-700">{{ $case->closer?->name ?: 'Former user' }}</dd></div>
                        </dl>
                    </div>
                @else
                    <h2 class="font-semibold text-slate-900">Review case closure</h2>
                    <dl class="mt-3 grid gap-3 text-sm sm:grid-cols-2">
                        <div><dt class="text-xs text-slate-500">Case number</dt><dd class="mt-1 font-semibold text-slate-800">{{ $case->case_number }}</dd></div>
                        <div><dt class="text-xs text-slate-500">Current processing status</dt><dd class="mt-1 font-medium text-slate-800">{{ $case->status }}</dd></div>
                        <div><dt class="text-xs text-slate-500">Original outcome</dt><dd class="mt-1 font-medium text-slate-800">{{ $case->case_outcome ?: 'Not recorded' }}</dd></div>
                    </dl>

                    @if($closureReadiness['eligible'] && auth()->user()->canAccess('manage_cases'))
                        <form method="POST" action="{{ route('cases.close', $case) }}" data-confirm="Close case {{ $case->case_number }}? Its original outcome and all existing records will be preserved." class="mt-4 grid gap-3 sm:grid-cols-2">
                            @csrf
                            <label for="closure-date" class="text-xs font-medium text-slate-700">Closure date
                                <input id="closure-date" type="date" name="closure_date" value="{{ old('closure_date', now()->format('Y-m-d')) }}" required @class(['mt-1 w-full rounded-lg border px-3 py-2 text-sm', 'border-red-500' => $errors->has('closure_date'), 'border-slate-300' => ! $errors->has('closure_date')])>
                                @error('closure_date')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                            </label>
                            <label for="closure-reason" class="text-xs font-medium text-slate-700 sm:col-span-2">Closure reason
                                <textarea id="closure-reason" name="closure_reason" rows="2" required @class(['mt-1 w-full rounded-lg border px-3 py-2 text-sm', 'border-red-500' => $errors->has('closure_reason'), 'border-slate-300' => ! $errors->has('closure_reason')])>{{ old('closure_reason') }}</textarea>
                                @error('closure_reason')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                            </label>
                            <div class="sm:col-span-2"><button type="submit" class="rounded-lg bg-[#800000] px-4 py-2 text-sm font-semibold text-white">Close case</button></div>
                        </form>
                    @else
                        @if($closureReadiness['reasons'] !== [])
                            <ul class="mt-4 space-y-2 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-950">
                                @foreach($closureReadiness['reasons'] as $reason)
                                    <li>{{ $reason }}</li>
                                @endforeach
                            </ul>
                        @endif
                        @if(! auth()->user()->canAccess('manage_cases'))
                            <p class="mt-3 text-sm text-slate-600">Case closure is restricted to authorized case personnel.</p>
                        @endif
                    @endif
                @endif
            </section>

            <section id="panel-history" data-case-panel="history" role="tabpanel" aria-labelledby="tab-history" hidden>
                <h2 class="font-semibold text-slate-900">Case history</h2>
                <div class="mt-3 border-l border-slate-200 pl-4">
                    @php($visibleUpdates = $case->updates->filter(fn ($update) => auth()->user()->hasRole('Administrator') || ! in_array($update->type, ['document', 'document_export'], true)))
                    @forelse($visibleUpdates as $update)
                        <article class="relative pb-4">
                            <span class="absolute -left-[21px] top-1 h-2.5 w-2.5 rounded-full border-2 border-white bg-[#800000]"></span>
                            <p class="text-[11px] font-bold uppercase tracking-wide text-slate-500">{{ str($update->type)->replace('_', ' ')->title() }}</p>
                            <p class="mt-0.5 break-words text-sm font-medium text-slate-800">{{ $update->message }}</p>
                            <p class="mt-1 text-xs text-slate-500">{{ $update->created_at?->format('M d, Y h:i A') ?: 'Date unavailable' }} · {{ $update->user?->name ?: 'Former user' }}</p>
                        </article>
                    @empty
                        <p class="text-sm text-slate-500">No updates recorded.</p>
                    @endforelse
                </div>
            </section>
        </div>
    </div>
</div>
@endsection
