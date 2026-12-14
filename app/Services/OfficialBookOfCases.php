<?php

namespace App\Services;

use App\Models\CaseModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class OfficialBookOfCases
{
    public const ACTIONS = ['Mediated', 'Conciliated', 'Arbitrated', 'Repudiated', 'Dismissed', 'Certified'];

    public const MANUAL_ACTIONS = ['Arbitrated', 'Repudiated', 'Dismissed'];

    public const GROUPS = [
        'Case Information' => ['case_number' => 'Case Number', 'filing_date' => 'Date of Filing', 'receipt' => 'Official Receipt Number', 'complainant' => 'Complainant', 'respondent' => 'Respondent', 'title' => 'Case Title', 'criminal' => 'Criminal', 'civil' => 'Civil', 'others' => 'Others'],
        'Hearings and Actions' => ['summons_issued' => 'Date Summons Issued', 'first_hearing' => 'Date of First Hearing', 'final_hearing' => 'Date of Final Hearing', 'mediated' => 'Mediated', 'conciliated' => 'Conciliated', 'arbitrated' => 'Arbitrated', 'repudiated' => 'Repudiated', 'dismissed' => 'Dismissed', 'certified' => 'Certified', 'action_date' => 'Date of Action Taken'],
        'Execution' => ['voluntary' => 'Voluntary', 'lupon' => 'By the Lupon', 'motion_filed' => 'Date of Filing Motion for Execution', 'motion_hearing' => 'Date of Hearing of Motion for Execution', 'execution_notice' => 'Date of Issuance of Notice of Execution', 'compliance' => 'Date of Agreement or Award Compliance', 'remarks' => 'Remarks'],
    ];

    /** @param array<string, mixed> $filters */
    public function query(array $filters): Builder
    {
        return CaseModel::query()->with(['category', 'complainant', 'respondents', 'mediationSessions', 'certificates:id,case_id,status,issued_at', 'resolution', 'outcomes'])
            ->when($filters['year'] ?? null, fn (Builder $q, $year) => $q->whereYear('complaint_date', $year))
            ->when($filters['from'] ?? null, fn (Builder $q, $date) => $q->whereDate('complaint_date', '>=', $date))
            ->when($filters['to'] ?? null, fn (Builder $q, $date) => $q->whereDate('complaint_date', '<=', $date))
            ->when($filters['search'] ?? null, fn (Builder $q, $term) => $q->where(fn (Builder $q) => $q->where('case_number', 'like', '%'.$term.'%')->orWhere('title', 'like', '%'.$term.'%')->orWhere('complainant_name', 'like', '%'.$term.'%')->orWhere('respondent_name', 'like', '%'.$term.'%')))
            ->when($filters['nature'] ?? null, fn (Builder $q, $nature) => $q->where('official_register->nature', $nature))
            ->orderBy('complaint_date')->orderBy('case_number')->orderBy('id');
    }

    /** @return array<string, mixed> */
    public function entry(CaseModel $case, ?Collection $issuanceEvents = null): array
    {
        $case->loadMissing(['category', 'complainant', 'respondents', 'mediationSessions', 'certificates:id,case_id,status,issued_at', 'resolution', 'outcomes']);
        $metadata = $case->official_register ?? [];
        $actions = array_filter($metadata['actions'] ?? []);
        $heldDates = [];
        foreach ($case->mediationSessions as $hearing) {
            $date = $metadata['hearings'][$hearing->id] ?? null;
            if ($date && $hearing->status === 'Completed') {
                $heldDates[$hearing->id] = $date;
                $action = match ($hearing->hearing_type) {
                    'Mediation' => 'Mediated', 'Conciliation' => 'Conciliated', default => null
                };
                if ($action) {
                    $actions[$action] = max($actions[$action] ?? '', $date);
                }
            }
        }
        $issued = $case->certificates->whereNotNull('issued_at')->where('status', 'Issued')->max('issued_at');
        if ($issued) {
            $actions['Certified'] = Carbon::parse($issued)->toDateString();
        }
        $issuanceEvents ??= $this->issuanceEvents([$case->id])->get($case->id, collect());
        $summonsDates = $issuanceEvents->map(fn ($event) => json_decode($event->details, true)['actual_at'] ?? null)->filter()->map(fn (string $date) => Carbon::parse($date)->toDateString())->sort();
        $execution = $metadata['execution'] ?? [];
        $entry = [
            'case_id' => $case->id, 'case_number' => $case->case_number, 'title' => $case->title,
            'filing_date' => $case->complaint_date?->toDateString(), 'receipt' => $metadata['receipt'] ?? '',
            'complainant' => $case->complainant_display_name, 'respondent' => $case->respondent_display_name,
            'nature' => $metadata['nature'] ?? '', 'category' => $case->category?->name ?? 'Uncategorized',
            'criminal' => ($metadata['nature'] ?? null) === 'Criminal' ? 'Yes' : '', 'civil' => ($metadata['nature'] ?? null) === 'Civil' ? 'Yes' : '', 'others' => ($metadata['nature'] ?? null) === 'Others' ? 'Yes' : '',
            'summons_issued' => $summonsDates->first() ? Carbon::parse($summonsDates->first())->toDateString() : null,
            'first_hearing' => $heldDates ? min($heldDates) : null,
            'final_hearing' => $heldDates[$metadata['final_hearing_id'] ?? 0] ?? null,
            'actions' => $actions, 'action_date' => $actions ? max($actions) : null,
            'voluntary' => ($execution['method'] ?? null) === 'Voluntary' ? 'Yes' : '', 'lupon' => ($execution['method'] ?? null) === 'By the Lupon' ? 'Yes' : '',
            'remarks' => $metadata['remarks'] ?? '', 'status' => $case->status, 'outcome' => $case->recordedOutcomeLabel() ?? 'Pending',
        ];
        foreach (self::ACTIONS as $action) {
            $entry[strtolower($action)] = $actions[$action] ?? '';
        }
        foreach (['motion_filed', 'motion_hearing', 'execution_notice', 'compliance'] as $date) {
            $entry[$date] = $execution[$date] ?? null;
        }

        return $entry;
    }

    /** @param array<string, mixed> $filters
     * @return Collection<int, array<string, mixed>>
     */
    public function records(array $filters): Collection
    {
        $cases = $this->query($filters)->get();
        $events = $this->issuanceEvents($cases->modelKeys());

        return $cases->map(fn (CaseModel $case): array => $this->entry($case, $events->get($case->id, collect())))
            ->filter(fn (array $entry): bool => (empty($filters['action']) || isset($entry['actions'][$filters['action']])) && (empty($filters['outcome']) || $entry['outcome'] === $filters['outcome']))->values();
    }

    /** @param list<int> $caseIds */
    private function issuanceEvents(array $caseIds): Collection
    {
        return DB::table('document_events')->join('case_documents', 'case_documents.id', '=', 'document_events.case_document_id')
            ->whereIntegerInRaw('case_documents.case_id', $caseIds)->where('case_documents.type', 'summons')->where('document_events.kind', 'Issued')
            ->get(['case_documents.case_id', 'document_events.details'])->groupBy('case_id');
    }
}
