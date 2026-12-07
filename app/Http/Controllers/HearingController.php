<?php

namespace App\Http\Controllers;

use App\Models\CaseModel;
use App\Models\CaseUpdate;
use App\Models\MediationSession;
use App\Services\CaseProcedureTimeline;
use App\Services\CaseStatusService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class HearingController extends Controller
{
    private const CALENDAR_FILTERS = ['all', 'upcoming', 'pending', 'overdue', 'resolved', 'unresolved', 'completed'];

    public function index(CaseStatusService $statusService)
    {
        $hearings = MediationSession::with(['case.complainant', 'case.category', 'case.respondents', 'case.parties', 'case.resolution', 'case.outcomes', 'members'])
            ->orderBy('scheduled_at')
            ->get();
        $canManageHearings = Auth::user()?->canAccess('manage_hearings') ?? false;
        return view('hearings.index', compact('hearings', 'canManageHearings', 'statusService'));
    }

    public function create(Request $request, CaseStatusService $statusService)
    {
        $caseId = $request->integer('case_id') ?: null;
        $requestedCase = $caseId ? CaseModel::find($caseId) : null;
        $canManageHearings = $request->user()->canAccess('manage_hearings');
        if (! $canManageHearings) {
            abort_unless($requestedCase, 403);
            Gate::authorize('scheduleHearing', $requestedCase);
        }
        $scheduledDate = $request->query('scheduled_date');
        $procedure = $canManageHearings && $request->query('procedure') === 'conciliation' ? 'conciliation' : 'mediation';
        $caseUnavailableReason = $requestedCase && ! $statusService->canScheduleHearing($requestedCase)
            ? $statusService->hearingIneligibilityMessage($requestedCase)
            : null;
        $cases = CaseModel::with(['complainant', 'category'])
            ->when(! $canManageHearings, fn ($query) => $query->whereKey($caseId))
            ->orderBy('case_number')
            ->get()
            ->filter(fn (CaseModel $case): bool => $statusService->canScheduleHearing($case))
            ->values();
        $scheduledDate = $scheduledDate ?: old('scheduled_date');

        return view('hearings.create', compact('cases', 'caseId', 'caseUnavailableReason', 'scheduledDate', 'procedure', 'canManageHearings'));
    }

    public function store(Request $request, CaseStatusService $statusService)
    {
        abort_unless($request->user()->canAccess('manage_hearings') || $request->user()->canAuthenticateCases(), 403);

        $validated = $request->validate([
            'case_id' => ['required', 'exists:cases,id'],
            'scheduled_date' => ['required', 'date_format:Y-m-d'],
            'scheduled_hour' => ['required', 'numeric', 'regex:/^\d{1,2}$/', 'between:1,12'],
            'scheduled_minute' => ['required', 'numeric', 'regex:/^\d{1,2}$/', 'between:0,59'],
            'scheduled_period' => ['required', 'in:AM,PM'],
            'location' => ['required', 'string', 'max:255'],
            'hearing_type' => ['sometimes', 'required', 'in:Mediation,Conciliation'],
            'return_to_calendar' => ['nullable', 'boolean'],
            'calendar_year' => ['nullable', 'integer'],
            'calendar_month' => ['nullable', 'integer', 'between:1,12'],
            'calendar_date' => ['nullable', 'date_format:Y-m-d'],
            'calendar_search' => ['nullable', 'string', 'max:255'],
            'calendar_filter' => ['nullable', Rule::in(self::CALENDAR_FILTERS)],
        ], [
            'scheduled_hour.between' => 'Enter an hour between 1 and 12.',
            'scheduled_minute.between' => 'Enter minutes between 0 and 59.',
            'scheduled_period.in' => 'Choose AM or PM.',
        ]);

        $scheduledAt = $this->combineScheduledAt($validated);

        $hearing = DB::transaction(function () use ($validated, $scheduledAt, $statusService): MediationSession {
            $case = CaseModel::query()->lockForUpdate()->findOrFail($validated['case_id']);
            Gate::authorize('scheduleHearing', $case);

            if (! $statusService->canScheduleHearing($case)) {
                throw ValidationException::withMessages([
                    'case_id' => $statusService->hearingIneligibilityMessage($case),
                ]);
            }

            $hearingType = $validated['hearing_type'] ?? 'Mediation';
            if ($case->approval_status === CaseModel::ACCEPTED) {
                $expectedType = in_array($case->status, ['For Pangkat Constitution', 'Pending Conciliation', 'Under Conciliation', 'Unresolved'], true)
                    ? 'Conciliation' : 'Mediation';
                if ($hearingType !== $expectedType || $case->status === 'For Pangkat Constitution') {
                    throw ValidationException::withMessages(['hearing_type' => 'Complete the current case stage before scheduling this hearing type.']);
                }
            }

            $conflictingHearing = MediationSession::query()
                ->where('scheduled_at', $scheduledAt)
                ->whereNotIn('status', ['Cancelled', 'Completed'])
                ->exists();
            if ($conflictingHearing) {
                throw ValidationException::withMessages([
                    'scheduled_date' => 'Another hearing is already scheduled at this date and time.',
                ]);
            }

            $hearing = MediationSession::create([
                'case_id' => $case->id,
                'hearing_type' => $hearingType,
                'title' => $case->category?->name ?? 'General complaint',
                'scheduled_at' => $scheduledAt,
                'location' => $validated['location'],
                'status' => 'Scheduled',
                'created_by' => Auth::id(),
            ]);

            if ($statusService->shouldTransitionToScheduled($case)) {
                $statusService->transition($case, 'Scheduled', 'A hearing was scheduled.');
            } elseif ($statusService->shouldTransitionToPendingConciliation($case)) {
                $statusService->transition($case, 'Pending Conciliation', 'A conciliation hearing was scheduled.');
            }

            CaseUpdate::create([
                'case_id' => $case->id,
                'user_id' => Auth::id(),
                'type' => 'hearing',
                'message' => 'Mediation session scheduled for '.$hearing->scheduled_at->format('M d, Y h:i A').'.',
            ]);

            return $hearing;
        });

        if ($request->boolean('return_to_calendar')) {
            return redirect()->route('hearings.index', array_filter([
                'calendar_year' => $hearing->scheduled_at?->year,
                'calendar_month' => $hearing->scheduled_at?->month,
                'calendar_date' => $hearing->scheduled_at?->format('Y-m-d'),
                'calendar_search' => $validated['calendar_search'] ?? null,
                'calendar_filter' => $validated['calendar_filter'] ?? null,
                'hearing_id' => $hearing->id,
            ]))->with('success', 'Hearing scheduled successfully.');
        }

        return ($hearing->case?->approval_status === CaseModel::ACCEPTED
            ? redirect()->route('cases.open', $hearing->case_id)
            : redirect()->route('hearings.show', $hearing))
            ->with('success', 'Hearing scheduled successfully.');
    }

    public function show(MediationSession $hearing, CaseStatusService $statusService, CaseProcedureTimeline $procedureTimeline)
    {
        $hearing->load(['case.complainant', 'case.respondents', 'case.parties', 'case.resolution', 'case.outcomes', 'case.mediationSessions', 'members', 'creator']);
        $canManageHearings = Auth::user()?->canAccess('manage_hearings') ?? false;
        $canModifyHearing = $canManageHearings
            && $hearing->case
            && $statusService->canScheduleHearing($hearing->case);
        $caseProcedureTimeline = $hearing->case ? $procedureTimeline->forCase($hearing->case) : null;

        return view('hearings.show', compact('hearing', 'canManageHearings', 'canModifyHearing', 'statusService', 'caseProcedureTimeline'));
    }

    public function edit(MediationSession $hearing, CaseStatusService $statusService)
    {
        $this->authorizeManagement();

        $case = $hearing->case;
        if (! $case) {
            return redirect()->route('hearings.index')->with('error', 'The case for this hearing is no longer available.');
        }

        if (! $statusService->canScheduleHearing($case)) {
            return redirect()->route('hearings.show', $hearing)
                ->with('error', $statusService->hearingIneligibilityMessage($case));
        }

        return view('hearings.edit', compact('hearing'));
    }

    public function update(Request $request, MediationSession $hearing, CaseStatusService $statusService)
    {
        $this->authorizeManagement();

        $case = $hearing->case;
        if (! $case) {
            return redirect()->route('hearings.index')->with('error', 'The case for this hearing is no longer available.');
        }

        if (! $statusService->canScheduleHearing($case)) {
            return redirect()->route('hearings.show', $hearing)
                ->with('error', $statusService->hearingIneligibilityMessage($case));
        }

        $validated = $request->validate([
            'scheduled_date' => ['required', 'date_format:Y-m-d'],
            'scheduled_hour' => ['required', 'numeric', 'regex:/^\d{1,2}$/', 'between:1,12'],
            'scheduled_minute' => ['required', 'numeric', 'regex:/^\d{1,2}$/', 'between:0,59'],
            'scheduled_period' => ['required', 'in:AM,PM'],
            'location' => ['required', 'string', 'max:255'],
            'hearing_type' => ['required', 'in:Mediation,Conciliation'],
            'return_to_calendar' => ['nullable', 'boolean'],
            'calendar_year' => ['nullable', 'integer'],
            'calendar_month' => ['nullable', 'integer', 'between:1,12'],
            'calendar_date' => ['nullable', 'date_format:Y-m-d'],
            'calendar_search' => ['nullable', 'string', 'max:255'],
            'calendar_filter' => ['nullable', Rule::in(self::CALENDAR_FILTERS)],
        ], [
            'scheduled_hour.between' => 'Enter an hour between 1 and 12.',
            'scheduled_minute.between' => 'Enter minutes between 0 and 59.',
            'scheduled_period.in' => 'Choose AM or PM.',
        ]);

        $calendarContext = [
            'calendar_search' => $validated['calendar_search'] ?? null,
            'calendar_filter' => $validated['calendar_filter'] ?? null,
        ];
        $scheduledAt = $this->combineScheduledAt($validated);
        $conflictingHearing = MediationSession::query()
            ->whereKeyNot($hearing->id)
            ->where('scheduled_at', $scheduledAt)
            ->exists();
        if ($conflictingHearing) {
            throw ValidationException::withMessages([
                'scheduled_date' => 'Another hearing is already scheduled at this date and time.',
            ]);
        }
        unset(
            $validated['scheduled_date'],
            $validated['scheduled_hour'],
            $validated['scheduled_minute'],
            $validated['scheduled_period'],
            $validated['return_to_calendar'],
            $validated['calendar_year'],
            $validated['calendar_month'],
            $validated['calendar_date'],
            $validated['calendar_search'],
            $validated['calendar_filter'],
        );
        $validated['scheduled_at'] = $scheduledAt;
        $validated['title'] = $case->category?->name ?? 'General complaint';

        DB::transaction(function () use ($hearing, $validated, $statusService): void {
            $currentHearing = MediationSession::query()->lockForUpdate()->findOrFail($hearing->id);
            $case = CaseModel::query()->lockForUpdate()->findOrFail($currentHearing->case_id);

            if (! $statusService->canScheduleHearing($case)) {
                throw ValidationException::withMessages([
                    'status' => $statusService->hearingIneligibilityMessage($case),
                ]);
            }

            $previousSchedule = $currentHearing->scheduled_at?->format('M d, Y h:i A');
            $currentHearing->fill($validated);
            if ($currentHearing->isDirty('scheduled_at') && $currentHearing->getOriginal('status') === 'Scheduled') {
                $currentHearing->status = 'Rescheduled';
            }
            if (! $currentHearing->isDirty()) {
                return;
            }

            $currentHearing->save();

            CaseUpdate::create([
                'case_id' => $case->id,
                'user_id' => Auth::id(),
                'type' => 'hearing',
                'message' => 'Hearing details updated. Previous schedule: '.$previousSchedule.'. Current schedule: '.$currentHearing->scheduled_at->format('M d, Y h:i A').'.',
            ]);
        });

        if ($request->boolean('return_to_calendar')) {
            $updatedHearing = $hearing->fresh();

            return redirect()->route('hearings.index', array_filter([
                'calendar_year' => $updatedHearing->scheduled_at?->year,
                'calendar_month' => $updatedHearing->scheduled_at?->month,
                ...$calendarContext,
                'calendar_date' => $updatedHearing->scheduled_at?->format('Y-m-d'),
                'hearing_id' => $hearing->id,
            ]))->with('success', 'Hearing updated.');
        }

        if ($hearing->case?->approval_status === CaseModel::ACCEPTED) {
            return redirect()->route('cases.open', $hearing->case_id)->with('success', 'Hearing updated.');
        }

        return redirect()->route('hearings.show', $hearing)->with('success', 'Hearing updated.');
    }

    public function destroy(Request $request, MediationSession $hearing, CaseStatusService $statusService)
    {
        $this->authorizeManagement();
        $calendar = $request->boolean('return_to_calendar')
            ? $request->validate([
                'calendar_year' => ['nullable', 'integer'],
                'calendar_month' => ['nullable', 'integer', 'between:1,12'],
                'calendar_date' => ['nullable', 'date_format:Y-m-d'],
                'calendar_search' => ['nullable', 'string', 'max:255'],
                'calendar_filter' => ['nullable', Rule::in(self::CALENDAR_FILTERS)],
            ])
            : [];

        $case = $hearing->case;
        if (! $case) {
            return redirect()->route('hearings.index')->with('error', 'The case for this hearing is no longer available.');
        }

        if (! $statusService->canScheduleHearing($case)) {
            return redirect()->route('hearings.show', $hearing)
                ->with('error', $statusService->hearingIneligibilityMessage($case));
        }

        DB::transaction(function () use ($hearing, $case): void {

            CaseUpdate::create([
                'case_id' => $case->id,
                'user_id' => Auth::id(),
                'type' => 'hearing',
                'message' => 'Mediation session scheduled for '.$hearing->scheduled_at->format('M d, Y h:i A').' was cancelled; the hearing record is preserved.',
            ]);

            $hearing->update(['status' => 'Cancelled']);
        });

        if ($request->boolean('return_to_calendar')) {
            return redirect()->route('hearings.index', array_filter([
                ...$calendar,
                'hearing_id' => $hearing->id,
            ]))->with('success', 'Hearing cancelled. The record is preserved.');
        }

        return ($hearing->case?->approval_status === CaseModel::ACCEPTED
            ? redirect()->route('cases.open', $hearing->case_id)
            : redirect()->route('hearings.index'))
            ->with('success', 'Hearing cancelled. The record is preserved.');
    }

    public function updateStatus(Request $request, MediationSession $hearing, CaseStatusService $statusService)
    {
        $this->authorizeManagement();

        $validated = $request->validate([
            'status' => ['required', Rule::in($this->hearingStatuses())],
            'remarks' => ['nullable', 'string', 'max:5000'],
            'return_to_calendar' => ['nullable', 'boolean'],
            'return_to_hearing' => ['nullable', 'boolean'],
            'calendar_year' => ['nullable', 'integer'],
            'calendar_month' => ['nullable', 'integer', 'between:1,12'],
            'calendar_date' => ['nullable', 'date_format:Y-m-d'],
            'calendar_search' => ['nullable', 'string', 'max:255'],
            'calendar_filter' => ['nullable', Rule::in(self::CALENDAR_FILTERS)],
        ]);

        if (in_array($validated['status'], ['Cancelled', 'Postponed', 'No-show'], true) && blank($validated['remarks'] ?? null)) {
            throw ValidationException::withMessages([
                'remarks' => 'Add a reason or remark for this hearing status.',
            ]);
        }

        DB::transaction(function () use ($hearing, $validated, $statusService): void {
            $currentHearing = MediationSession::query()->lockForUpdate()->findOrFail($hearing->id);
            $case = CaseModel::query()->lockForUpdate()->find($currentHearing->case_id);

            if (! $case) {
                throw ValidationException::withMessages(['status' => 'The case for this hearing is no longer available.']);
            }
            $statusService->assertOpen($case);

            $nextStatus = $validated['status'];
            if (($case->status === 'Under Mediation' && $nextStatus === 'For Pangkat Constitution')
                || ($case->status === 'For Pangkat Constitution' && $nextStatus === 'Pending Conciliation')) {
                if (blank($validated['remarks'] ?? null)) {
                    throw ValidationException::withMessages([
                        'remarks' => 'Add the mediation outcome or Pangkat constitution details before continuing.',
                    ]);
                }
            }

            $proceedingStatuses = ['Under Mediation', 'For Pangkat Constitution', 'Pending Conciliation', 'Under Conciliation', 'For Documentation'];
            if (in_array($nextStatus, $proceedingStatuses, true)
                && $case->status !== $nextStatus
                && ! $statusService->canTransition($case, $nextStatus)) {
                throw ValidationException::withMessages([
                    'status' => "This case cannot move from {$case->status} to {$nextStatus}.",
                ]);
            }

            $remarks = $validated['remarks'] ?? null;
            $changed = $currentHearing->status !== $nextStatus || (filled($remarks) && $currentHearing->notes !== $remarks);
            if (! $changed) {
                return;
            }

            $currentHearing->update([
                'status' => $nextStatus,
                'notes' => filled($remarks) ? $remarks : $currentHearing->notes,
            ]);

            if (in_array($nextStatus, $proceedingStatuses, true) && $case->status !== $nextStatus) {
                $statusService->transition($case, $nextStatus, 'Hearing proceeding activity recorded.');
            }

            CaseUpdate::create([
                'case_id' => $case->id,
                'user_id' => Auth::id(),
                'type' => 'hearing',
                'message' => 'Hearing status updated to '.$nextStatus.'.'.(filled($remarks) ? ' Remarks: '.$remarks : ''),
            ]);
        });

        if ($request->boolean('return_to_calendar')) {
            return redirect()->route('hearings.index', array_filter([
                'calendar_year' => $validated['calendar_year'] ?? null,
                'calendar_month' => $validated['calendar_month'] ?? null,
                'calendar_date' => $validated['calendar_date'] ?? null,
                'calendar_search' => $validated['calendar_search'] ?? null,
                'calendar_filter' => $validated['calendar_filter'] ?? null,
                'hearing_id' => $hearing->id,
            ]))->with('success', 'Hearing status updated.');
        }

        if ($request->boolean('return_to_hearing')) {
            $message = match ($validated['status']) {
                'Completed' => 'Hearing session ended. No case outcome was recorded.',
                'For Pangkat Constitution' => 'Mediation marked unresolved. The case moved to Pangkat constitution; no final outcome was recorded.',
                'Pending Conciliation' => 'Pangkat constitution recorded. The case is ready for conciliation scheduling.',
                default => 'Hearing status updated.',
            };

            return redirect()->route('hearings.show', $hearing)
                ->with('success', $message);
        }

        if ($hearing->case?->approval_status === CaseModel::ACCEPTED) {
            return redirect()->route('cases.open', $hearing->case_id)->with('success', 'Hearing status updated.');
        }

        return back()->with('success', 'Hearing status updated.');
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function combineScheduledAt(array $validated): string
    {
        $scheduledAt = \DateTimeImmutable::createFromFormat(
            '!Y-m-d g:i A',
            sprintf(
                '%s %d:%02d %s',
                $validated['scheduled_date'],
                (int) $validated['scheduled_hour'],
                (int) $validated['scheduled_minute'],
                $validated['scheduled_period'],
            ),
        );

        if ($scheduledAt === false) {
            throw ValidationException::withMessages([
                'scheduled_date' => 'Enter a valid hearing date and time.',
            ]);
        }

        return $scheduledAt->format('Y-m-d H:i:s');
    }

    private function authorizeManagement(): void
    {
        abort_unless(Auth::user()?->canAccess('manage_hearings'), 403);
    }

    /**
     * @return list<string>
     */
    private function hearingStatuses(): array
    {
        return [
            'Scheduled', 'Under Mediation', 'For Pangkat Constitution', 'Pending Conciliation',
            'Under Conciliation', 'For Documentation', 'Completed', 'Postponed', 'Cancelled',
            'No-show', 'Rescheduled',
        ];
    }
}
