@if($canManageHearings ?? auth()->user()?->canAccess('manage_hearings'))
    @php
        $hearingGuidance = config('barangay.hearing_guidance');
        $caseHasRecordedOutcome = $hearing->case?->recordedOutcomeLabel() !== null;
        $caseCanContinue = $hearing->case
            && $hearing->case->status !== 'For Pangkat Constitution'
            && $statusService->canScheduleHearing($hearing->case);
        $hearingSessionHeld = $hearing->status === 'Completed'
            || ($hearing->scheduled_at?->isPast()
                && ! in_array($hearing->status, ['Postponed', 'Cancelled', 'No-show'], true));
        $canAdvanceUnresolvedMediation = $hearing->case?->status === 'Under Mediation'
            && $hearingSessionHeld
            && ! $caseHasRecordedOutcome;
        $canEndWithoutOutcome = $caseCanContinue
            && ! $caseHasRecordedOutcome
            && $hearingSessionHeld
            && ! in_array($hearing->status, ['Completed', 'Postponed', 'Cancelled', 'No-show'], true);
        $hasActiveConciliation = $hearing->case?->mediationSessions
            ->contains(fn ($session) => $session->hearing_type === 'Conciliation'
                && ! in_array($session->status, ['Completed', 'Cancelled'], true)) ?? false;
        $canScheduleConciliation = $hearing->case?->status === 'Pending Conciliation'
            && $statusService->canScheduleHearing($hearing->case)
            && ! $hasActiveConciliation;
    @endphp
    <div class="mt-5 rounded-xl border border-rose-200 bg-white p-4 shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h3 class="font-semibold text-slate-900">Hearing management</h3>
            @if($hearing->scheduled_at?->isPast() && !in_array($hearing->status, ['Completed', 'Cancelled'], true))
                <span class="rounded-full bg-amber-100 px-2 py-1 text-[11px] font-bold text-amber-800">OVERDUE — review required</span>
            @endif
        </div>
        <dl class="mt-3 grid gap-2 text-xs text-slate-700 sm:grid-cols-2">
            <div><dt class="text-slate-500">Case</dt><dd class="font-semibold">{{ $hearing->case?->case_number }}</dd></div>
            <div><dt class="text-slate-500">Complaint category</dt><dd>{{ $hearing->case?->category?->name ?? 'General complaint' }}</dd></div>
            <div><dt class="text-slate-500">Parties</dt><dd>{{ $hearing->case?->complainant_display_name }} / {{ $hearing->case?->respondent_display_name }}</dd></div>
            <div><dt class="text-slate-500">Schedule</dt><dd>{{ $hearing->scheduled_at?->format('M d, Y h:i A') }}</dd></div>
            <div><dt class="text-slate-500">Hearing type</dt><dd>{{ $hearing->hearing_type ?? 'Hearing' }}</dd></div>
            <div><dt class="text-slate-500">Venue</dt><dd>{{ $hearing->location }}</dd></div>
        </dl>
        <div class="mt-4 rounded-xl border border-rose-200 bg-rose-50 p-3">
            <p class="text-xs font-semibold uppercase tracking-wide text-rose-800">Hearing status</p>
            <p class="mt-1 text-lg font-bold text-slate-900">{{ $hearing->displayStatus() }}</p>
        </div>
        @if($hearing->case && auth()->user()->canAccess('manage_resolutions'))
            <div class="mt-4 rounded-xl border border-slate-200 bg-slate-50 p-3">
                <h4 class="text-sm font-bold text-slate-900">Case outcome</h4>
                @if($hearing->case->resolution)
                    <p class="mt-1 text-sm text-slate-700">Recorded as <strong>{{ $hearing->case->resolution->successful_settlement ? 'Resolved' : 'Unresolved' }}</strong> on {{ $hearing->case->resolution->settlement_date?->format('M d, Y') ?: 'date not recorded' }}.</p>
                @else
                    @php
                        $canRecordResolved = $statusService->canRecordResolution($hearing->case, true);
                        $canRecordUnresolved = $statusService->canRecordResolution($hearing->case, false);
                    @endphp
                    <p class="mt-1 text-sm text-slate-600">Record the final outcome only after the hearing has taken place and the parties have reached an agreement, or the applicable final proceedings are complete.</p>
                    <div class="mt-3 flex flex-wrap gap-2">
                        @if($canRecordResolved && $hearingSessionHeld)
                            <a href="{{ route('resolutions.create', ['case_id' => $hearing->case_id, 'successful_settlement' => '1']) }}" class="inline-flex min-h-9 items-center rounded-lg bg-emerald-700 px-3 py-2 text-sm font-semibold text-white hover:bg-emerald-800">Record as Resolved</a>
                        @endif
                        @if($canRecordUnresolved && $hearingSessionHeld)
                            <a href="{{ route('resolutions.create', ['case_id' => $hearing->case_id, 'successful_settlement' => '0']) }}" class="inline-flex min-h-9 items-center rounded-lg bg-amber-700 px-3 py-2 text-sm font-semibold text-white hover:bg-amber-800">Record as Unresolved</a>
                        @endif
                    </div>
                    @unless(($canRecordResolved || $canRecordUnresolved) && $hearingSessionHeld)
                        <p class="mt-2 text-sm text-slate-600">No final case outcome can be recorded yet. Use the next-step options below if the parties need to continue.</p>
                    @endunless
                @endif
            </div>
        @endif
        @if($canAdvanceUnresolvedMediation)
            <div class="mt-4 rounded-xl border border-amber-200 bg-amber-50 p-3">
                <h4 class="text-sm font-bold text-amber-950">Mediation did not resolve the dispute?</h4>
                <p class="mt-1 text-sm text-amber-900">Continue to Pangkat constitution. This advances the procedure without recording a final Unresolved case outcome.</p>
                <form method="POST" action="{{ route('hearings.status', $hearing) }}" data-confirm="Continue this case to Pangkat constitution without recording a final case outcome?" class="mt-3 space-y-3">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="status" value="For Pangkat Constitution">
                    <input type="hidden" name="return_to_hearing" value="1">
                    @if(request()->boolean('return_to_calendar'))
                        <input type="hidden" name="return_to_calendar" value="1">
                        <input type="hidden" name="calendar_year" value="{{ request('calendar_year') }}">
                        <input type="hidden" name="calendar_month" value="{{ request('calendar_month') }}">
                        <input type="hidden" name="calendar_date" value="{{ request('calendar_date') }}">
                        <input type="hidden" name="calendar_search" value="{{ request('calendar_search') }}">
                        <input type="hidden" name="calendar_filter" value="{{ request('calendar_filter') }}">
                    @endif
                    <label class="block text-xs font-semibold text-slate-700" for="mediation-outcome-notes">
                        Mediation notes
                        <textarea id="mediation-outcome-notes" name="remarks" rows="2" required class="mt-1 w-full rounded-lg border border-slate-300 px-2.5 py-2 text-sm font-normal" placeholder="Record why the mediation did not reach an agreement."></textarea>
                    </label>
                    <button type="submit" class="inline-flex min-h-9 items-center rounded-lg border border-amber-300 bg-white px-3 py-2 text-sm font-semibold text-amber-950 hover:bg-amber-100">Unresolved — proceed to Pangkat</button>
                </form>
            </div>
        @elseif($hearing->case?->status === 'For Pangkat Constitution')
            <div class="mt-4 rounded-xl border border-violet-200 bg-violet-50 p-3">
                <h4 class="text-sm font-bold text-violet-950">Pangkat constitution</h4>
                <p class="mt-1 text-sm text-violet-900">Record the Pangkat members and constitution details before moving the case to conciliation.</p>
                <form method="POST" action="{{ route('hearings.status', $hearing) }}" data-confirm="Mark the Pangkat as constituted and continue to conciliation?" class="mt-3 space-y-3">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="status" value="Pending Conciliation">
                    <input type="hidden" name="return_to_hearing" value="1">
                    <label class="block text-xs font-semibold text-slate-700" for="pangkat-constitution-notes">
                        Pangkat members and notes
                        <textarea id="pangkat-constitution-notes" name="remarks" rows="3" required class="mt-1 w-full rounded-lg border border-slate-300 px-2.5 py-2 text-sm font-normal" placeholder="Enter the constituted Pangkat members and relevant details."></textarea>
                    </label>
                    <button type="submit" class="inline-flex min-h-9 items-center rounded-lg bg-violet-800 px-3 py-2 text-sm font-semibold text-white hover:bg-violet-900">Pangkat constituted — continue to conciliation</button>
                </form>
            </div>
        @endif
        @if($canScheduleConciliation)
            <div class="mt-4 rounded-xl border border-blue-200 bg-blue-50 p-3">
                <h4 class="text-sm font-bold text-blue-950">Ready for conciliation</h4>
                <p class="mt-1 text-sm text-blue-900">The Pangkat stage is complete. Schedule the conciliation hearing here.</p>
                <a href="{{ route('hearings.create', ['case_id' => $hearing->case_id, 'procedure' => 'conciliation']) }}" class="mt-3 inline-flex min-h-9 items-center rounded-lg bg-[#800000] px-3 py-2 text-sm font-semibold text-white hover:bg-[#600000]">Schedule conciliation</a>
            </div>
        @endif
        @if($canEndWithoutOutcome)
            <div class="mt-4 rounded-xl border border-blue-200 bg-blue-50 p-3">
                <h4 class="text-sm font-bold text-blue-950">No agreement yet? Keep the case open.</h4>
                <p class="mt-1 text-sm text-blue-900">End only this hearing session. The case will stay at its current stage, with no resolved or unresolved case outcome recorded.</p>
                <form method="POST" action="{{ route('hearings.status', $hearing) }}" data-confirm="End this hearing session without recording a case outcome? The case will remain open at its current stage." class="mt-3 space-y-3">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="status" value="Completed">
                    <input type="hidden" name="return_to_hearing" value="1">
                    @if(request()->boolean('return_to_calendar'))
                        <input type="hidden" name="return_to_calendar" value="1">
                        <input type="hidden" name="calendar_year" value="{{ request('calendar_year') }}">
                        <input type="hidden" name="calendar_month" value="{{ request('calendar_month') }}">
                        <input type="hidden" name="calendar_date" value="{{ request('calendar_date') }}">
                        <input type="hidden" name="calendar_search" value="{{ request('calendar_search') }}">
                        <input type="hidden" name="calendar_filter" value="{{ request('calendar_filter') }}">
                    @endif
                    <label class="block text-xs font-semibold text-slate-700" for="hearing-session-remarks">
                        Session notes (optional)
                        <textarea id="hearing-session-remarks" name="remarks" rows="2" class="mt-1 w-full rounded-lg border border-slate-300 px-2.5 py-2 text-sm font-normal" placeholder="For example: The parties need more time to reach an agreement."></textarea>
                    </label>
                    <button type="submit" class="inline-flex min-h-9 items-center rounded-lg border border-blue-300 bg-white px-3 py-2 text-sm font-semibold text-blue-950 hover:bg-blue-100">End hearing — no case outcome</button>
                </form>
            </div>
        @elseif($hearing->status === 'Completed' && $caseCanContinue && ! $caseHasRecordedOutcome && $hearing->case?->status === 'Under Mediation')
            <div class="mt-4 rounded-xl border border-blue-200 bg-blue-50 p-3">
                <h4 class="text-sm font-bold text-blue-950">Hearing ended; mediation can continue</h4>
                <p class="mt-1 text-sm text-blue-900">No case outcome has been recorded. Schedule another mediation if the parties need more time.</p>
                <a href="{{ route('hearings.create', array_filter(['case_id' => $hearing->case_id, 'return_to_calendar' => request()->boolean('return_to_calendar') ? 1 : null, 'calendar_year' => request('calendar_year'), 'calendar_month' => request('calendar_month'), 'calendar_date' => request('calendar_date'), 'calendar_search' => request('calendar_search'), 'calendar_filter' => request('calendar_filter')])) }}" class="mt-3 inline-flex min-h-9 items-center rounded-lg bg-[#800000] px-3 py-2 text-sm font-semibold text-white hover:bg-[#600000]">Schedule another mediation</a>
            </div>
        @endif
        @unless($hearing->case?->status === 'Closed' || $hearing->case?->closed_at)
        <div class="mt-3 rounded-xl border-l-4 border-amber-500 bg-amber-50 p-3">
            <h4 class="text-sm font-bold text-amber-950">Recommended next action</h4>
            <p class="mt-1 text-sm text-amber-900">{{ $hearingGuidance[$hearing->status] ?? 'Review the hearing record and determine the appropriate next action.' }}</p>
        </div>
        @endunless
        @if($hearing->case?->status === 'Closed' || $hearing->case?->closed_at)
            <p class="mt-4 rounded-lg border border-slate-300 bg-white p-3 text-sm text-slate-700">Closed — Read Only. This hearing is part of a closed case and cannot be changed.</p>
        @endif
        <div class="mt-3 flex flex-wrap gap-3 text-xs font-semibold">
            @if(! ($hearing->case?->status === 'Closed' || $hearing->case?->closed_at))
                <a href="{{ route('hearings.edit', $hearing) }}" class="text-[#800000] hover:underline">Edit schedule</a>
                <a href="{{ route('hearings.edit', $hearing) }}#schedule-date" class="text-[#800000] hover:underline">Reschedule</a>
            @endif
            @php($firstRespondent = $hearing->case?->parties->where('active', true)->where('role', 'respondent')->first())
            <a href="{{ route('cases.show', [$hearing->case_id, 'document' => 'summons', 'hearing_id' => $hearing->id, 'party_id' => $firstRespondent?->id]) }}#tab-documents" class="text-[#800000] hover:underline">Prepare summons</a>
            <a href="{{ route('cases.show', $hearing->case_id) }}" class="text-[#800000] hover:underline">View case</a>
        </div>
    </div>
@endif
