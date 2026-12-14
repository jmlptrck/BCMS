<?php

namespace App\Http\Controllers;

use App\Models\CaseUpdate;
use App\Models\LabelAudit;
use App\Models\User;
use App\Services\CaseDocumentService;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\Cursor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use stdClass;

class ActivityController extends Controller
{
    private const TYPES = [
        'created' => 'Complaint registration',
        'status' => 'Case status',
        'hearing' => 'Hearings',
        'document' => 'Documents and issuance',
        'document_export' => 'Document printing and PDF saves',
        'service' => 'Summons service',
        'resolution' => 'Resolutions and settlements',
        'outcome' => 'Non-settlement outcomes',
        'referral' => 'Referrals',
        'certificate' => 'CFA',
        'closure' => 'Case closure',
        'archive' => 'Archiving and restoration',
        'label' => 'Case labels',
        'assessment' => 'Assessments',
        'case' => 'Case updates',
        CaseUpdate::COMPLAINT_ACCEPTED => 'Complaint accepted',
        CaseUpdate::COMPLAINT_REJECTED => 'Complaint rejected',
        'administration' => 'Administration',
        'case_deleted' => 'Case deletion', 'case_restored' => 'Case restoration',
    ];

    /**
     * Public descriptions are allowlisted because older audit messages can contain free-text notes.
     *
     * @var array<string, array<string, array{0: string, 1?: list<string>}>>
     */
    private const CASE_EVENTS = [
        'created' => ['Complaint registered' => ['maroon']],
        'case_deleted' => ['Case soft-deleted' => ['red']], 'case_restored' => ['Deleted case restored' => ['green']],
        'status' => ['Case status changed' => ['purple']],
        'hearing' => [
            'Hearing cancelled' => ['red', ['Hearing activity recorded: Cancelled.%', 'Hearing status updated to Cancelled.%', 'Mediation session scheduled for % was cancelled;%']],
            'Hearing no-show recorded' => ['red', ['Hearing activity recorded: No-show.%', 'Hearing status updated to No-show.%']],
            'Hearing rescheduled' => ['orange', ['Hearing activity recorded: Rescheduled.%', 'Hearing status updated to Rescheduled.%']],
            'Hearing postponed' => ['orange', ['Hearing activity recorded: Postponed.%', 'Hearing status updated to Postponed.%']],
            'Hearing completed' => ['green', ['Hearing activity recorded: Completed.%', 'Hearing status updated to Completed.%']],
            'Hearing scheduled' => ['blue', ['Mediation session scheduled for %']],
            'Hearing status updated' => ['purple'],
        ],
        'document' => [
            'Summons issuance recorded' => ['purple', ['Summons revision %: Issued explicitly recorded.']],
            'Summons prepared' => ['purple', ['Summons revision % prepared.%']],
            'Settlement document signed' => ['green', ['Malinawong Kasabutan revision %: Signed explicitly recorded.']],
            'Settlement document prepared' => ['green', ['Malinawong Kasabutan revision % prepared.%']],
            'Document issuance recorded' => ['purple', ['Pahibalo sa Husay revision %: Issued explicitly recorded.']],
            'Document scan attached' => ['purple', ['% revision %: Scan attached.']],
            'Case document updated' => ['purple'],
        ],
        'document_export' => [
            'Document printed' => ['blue', ['% revision % printed.']],
            'Document saved as PDF' => ['purple', ['% revision % saved as PDF.']],
        ],
        'service' => [
            'Unsuccessful summons service recorded' => ['red', ['Summons service attempt recorded: Unsuccessful.%']],
            'Summons service pending' => ['orange', ['Summons service attempt recorded: Pending.%']],
            'Summons service completed' => ['green', ['Summons service attempt recorded: Completed.%']],
            'Summons service attempt recorded' => ['purple'],
        ],
        'resolution' => [
            'Settlement recorded' => ['green', ['Settlement outcome recorded for %']],
            'Non-settlement resolution recorded' => ['red', ['Non-settlement resolution recorded for %']],
            'Resolution details updated' => ['purple'],
        ],
        'outcome' => ['Non-settlement outcome recorded' => ['red']],
        'referral' => [
            'Referral completed' => ['green', ['Referral to % marked completed.']],
            'Pending referral recorded' => ['orange', ['Referral recorded for %']],
            'Referral updated' => ['purple'],
        ],
        'certificate' => [
            'CFA eligibility reviewed' => ['purple', ['CFA eligibility reviewed %']],
            'CFA draft prepared' => ['purple', ['CFA draft prepared %']],
            'CFA draft approved' => ['purple', ['CFA draft explicitly approved.']],
            'CFA issued' => ['green', ['CFA explicitly issued.']],
            'CFA draft updated' => ['purple'],
        ],
        'closure' => ['Case closed' => ['green']],
        'archive' => [
            'Case restored' => ['green', ['Case restored %']],
            'Case archived' => ['gray'],
        ],
        'label' => [
            'Case labels removed' => ['gray', ['Labels removed:%']],
            'Case labels assigned' => ['gray'],
        ],
        'assessment' => ['Initial case assessment recorded' => ['purple']],
        'case' => [
            'Case information reviewed' => ['gray', ['Case information reviewed without changes.']],
            'Case information updated' => ['gray'],
        ],
        CaseUpdate::COMPLAINT_ACCEPTED => ['Complaint accepted for KP proceedings' => ['green']],
        CaseUpdate::COMPLAINT_REJECTED => ['Complaint rejected for KP proceedings' => ['red']],
    ];

    /** @return array<string, string> */
    public static function visibleTypes(User $user): array
    {
        return array_filter(self::TYPES, static fn (string $type): bool => match ($type) {
            'hearing', 'service' => $user->canAccess('manage_hearings'),
            'document_export' => $user->hasRole('Administrator') || $user->canAccess('manage_cases')
                || collect(CaseDocumentService::TYPES)->keys()->contains(
                    fn (string $documentType): bool => $user->canAccess(CaseDocumentService::permissionForType($documentType)),
                ),
            'resolution', 'outcome' => $user->canAccess('manage_resolutions'),
            'certificate' => $user->hasRole('Administrator') || $user->canManageCertificates(),
            'administration' => $user->canAccess('manage_settings'),
            default => true,
        }, ARRAY_FILTER_USE_KEY);
    }

    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->canViewActivities(), 403);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', Rule::in(array_keys(self::TYPES))],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'timezone' => ['nullable', 'timezone:all_with_bc'],
            'cursor' => ['nullable', 'string', 'max:250'],
        ]);

        $timezone = $filters['timezone'] ?? config('app.timezone');
        $visibleTypes = self::visibleTypes($user);
        $caseEvents = array_intersect_key(self::CASE_EVENTS, $visibleTypes);
        foreach (array_keys(config('barangay.statuses')) as $status) {
            $tone = match ($status) {
                'Settled', 'Closed' => 'green',
                'Unresolved' => 'red',
                'Received', 'Pending Mediation', 'Pending Conciliation', 'Scheduled' => 'orange',
                default => 'purple',
            };
            $caseEvents['status'] = ["Case status changed to {$status}" => [$tone, ["% to {$status}."]]] + $caseEvents['status'];
        }

        $sources = $this->caseActivities($user, $caseEvents);
        if (isset($visibleTypes['administration'])) {
            $sources->unionAll($this->administrativeActivities());
        }
        $activities = DB::query()->fromSub($sources, 'activities');

        if (! empty($filters['type'])) {
            $activities->where('type', $filters['type']);
        }
        if (! empty($filters['date'])) {
            $day = $request->date('date', '!Y-m-d', $timezone);
            $activities->where('created_at', '>=', $day->copy()->setTimezone(config('app.timezone')))
                ->where('created_at', '<', $day->addDay()->setTimezone(config('app.timezone')));
        }
        if (($filters['search'] ?? '') !== '') {
            $search = '%'.strtr($filters['search'], ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $activities->where(fn (Builder $query) => $query
                ->whereRaw("description LIKE ? ESCAPE '!'", [$search])
                ->orWhereRaw("case_number LIKE ? ESCAPE '!'", [$search])
                ->orWhereRaw("actor LIKE ? ESCAPE '!'", [$search]));
        }

        $cursor = $this->cursor($filters['cursor'] ?? null);
        $page = $activities->orderByDesc('created_at')->orderByDesc('source')->orderByDesc('id')
            ->cursorPaginate(10, cursor: $cursor);
        $today = CarbonImmutable::now($timezone);

        return response()->json([
            'activities' => $page->getCollection()->map(function (stdClass $activity) use ($caseEvents, $timezone, $today): array {
                $date = CarbonImmutable::parse($activity->created_at, config('app.timezone'))->setTimezone($timezone);

                return [
                    'description' => $activity->description,
                    'tone' => $caseEvents[$activity->type][$activity->description][0] ?? 'gray',
                    'case_number' => $activity->case_number,
                    'case_url' => in_array($activity->type, ['case_deleted', 'case_restored'], true) ? route('admin.cases.index', ['tab' => $activity->type === 'case_deleted' ? 'deleted' : 'active'], absolute: false) : ($activity->case_id ? route('cases.open', $activity->case_id, absolute: false) : null),
                    'actor' => $activity->actor,
                    'date' => $date->toDateString(),
                    'day' => match (true) {
                        $date->isSameDay($today) => 'Today',
                        $date->isSameDay($today->subDay()) => 'Yesterday',
                        default => $date->format('M j, Y'),
                    },
                    'timestamp' => $date->toIso8601String(),
                    'date_time' => $date->format('M j, Y, g:i A'),
                    'relative_time' => $date->diffForHumans($today, syntax: CarbonInterface::DIFF_RELATIVE_TO_NOW),
                ];
            }),
            'next_cursor' => $page->nextCursor()?->encode(),
        ], headers: ['Cache-Control' => 'private, no-store']);
    }

    /**
     * @param  array<string, array<string, array{0: string, 1?: list<string>}>>  $events
     */
    private function caseActivities(User $user, array $events): Builder
    {
        $query = CaseUpdate::query()->toBase()
            ->join('cases', 'cases.id', '=', 'case_updates.case_id')
            ->leftJoin('users', 'users.id', '=', 'case_updates.user_id')
            ->where(fn (Builder $query) => $query->whereNull('cases.deleted_at')->orWhereIn('case_updates.type', ['case_deleted', 'case_restored']))
            ->whereNotNull('case_updates.created_at')
            ->whereIn('case_updates.type', array_keys($events))
            ->select('case_updates.id', 'case_updates.created_at', 'case_updates.type', 'cases.case_number', 'case_updates.case_id')
            ->selectRaw("0 AS source, COALESCE(users.name, 'System') AS actor");

        if (! $user->hasRole('Administrator') && ! $user->canAccess('manage_cases')) {
            $query->where(function (Builder $query) use ($user): void {
                $query->whereNotIn('case_updates.type', ['document', 'document_export']);
                foreach (CaseDocumentService::TYPES as $type => $label) {
                    if ($user->canAccess(CaseDocumentService::permissionForType($type))) {
                        $query->orWhere(fn (Builder $query) => $query->whereIn('case_updates.type', ['document', 'document_export'])
                            ->where('case_updates.message', 'like', $label.' revision %'));
                    }
                }
            });
        }

        $conditions = [];
        $bindings = [];
        foreach ($events as $type => $descriptions) {
            foreach ($descriptions as $description => $display) {
                $bindings[] = $type;
                $condition = 'WHEN case_updates.type = ?';
                if (isset($display[1])) {
                    $column = $type === 'status' ? "substr(case_updates.message, 1, instr(case_updates.message, '.'))" : 'case_updates.message';
                    $condition .= ' AND ('.implode(' OR ', array_fill(0, count($display[1]), $column.' LIKE ?')).')';
                    array_push($bindings, ...$display[1]);
                }
                $conditions[] = $condition.' THEN ?';
                $bindings[] = $description;
            }
        }

        return $query->selectRaw('CASE '.implode(' ', $conditions).' END AS description', $bindings);
    }

    private function administrativeActivities(): Builder
    {
        $activities = LabelAudit::query()->toBase()
            ->leftJoin('users', 'users.id', '=', 'label_audits.user_id')
            ->whereNotNull('label_audits.created_at')
            ->whereIn('label_audits.action', ['created', 'updated', 'deleted'])
            ->select('label_audits.id', 'label_audits.created_at')
            ->selectRaw("'administration' AS type, NULL AS case_number, NULL AS case_id, 1 AS source, COALESCE(users.name, 'System') AS actor")
            ->selectRaw("CASE label_audits.action WHEN 'created' THEN 'Label created' WHEN 'updated' THEN 'Label updated' ELSE 'Label deleted' END AS description");

        if (Schema::hasTable('maintenance_activities')) {
            $activities->unionAll(DB::table('maintenance_activities')
                ->leftJoin('users', 'users.id', '=', 'maintenance_activities.user_id')
                ->select('maintenance_activities.id', 'maintenance_activities.created_at')
                ->selectRaw("'administration' AS type, NULL AS case_number, NULL AS case_id, 2 AS source, COALESCE(users.name, 'System') AS actor")
                ->addSelect('maintenance_activities.description'));
        }

        return $activities;
    }

    private function cursor(?string $encoded): ?Cursor
    {
        if ($encoded === null) {
            return null;
        }
        $cursor = Cursor::fromEncoded($encoded);
        $parameters = $cursor?->toArray() ?? [];
        if (! is_string($parameters['created_at'] ?? null)
            || ! in_array($parameters['source'] ?? null, [0, 1, 2], true)
            || ! is_int($parameters['id'] ?? null)
            || ($parameters['_pointsToNextItems'] ?? null) !== true) {
            throw ValidationException::withMessages(['cursor' => 'The activity page cursor is invalid.']);
        }

        return $cursor;
    }
}
