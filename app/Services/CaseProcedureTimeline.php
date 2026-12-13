<?php

namespace App\Services;

use App\Models\CaseModel;
use App\Models\CaseUpdate;
use App\Models\MediationSession;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class CaseProcedureTimeline
{
    /**
     * @return array{
     *     mediation: array{start_date: ?DateTimeImmutable, elapsed_days: ?int, deadline_date: ?DateTimeImmutable, days_until_deadline: ?int},
     *     conciliation: array{start_date: ?DateTimeImmutable, elapsed_days: ?int, opens_at: ?DateTimeImmutable, days_until_open: ?int, deadline_date: ?DateTimeImmutable, days_until_deadline: ?int}
     * }
     */
    public function forCase(CaseModel $case): array
    {
        return $this->forCases(new Collection([$case]))[$case->id];
    }

    /**
     * @param  Collection<int, CaseModel>  $cases
     * @return array<int, array{
     *     mediation: array{start_date: ?DateTimeImmutable, elapsed_days: ?int, deadline_date: ?DateTimeImmutable, days_until_deadline: ?int},
     *     conciliation: array{start_date: ?DateTimeImmutable, elapsed_days: ?int, opens_at: ?DateTimeImmutable, days_until_open: ?int, deadline_date: ?DateTimeImmutable, days_until_deadline: ?int}
     * }>
     */
    public function forCases(Collection $cases): array
    {
        $caseIds = $cases->modelKeys();
        if ($caseIds === []) {
            return [];
        }

        $mediationStarts = MediationSession::query()
            ->selectRaw('case_id, MIN(scheduled_at) as start_date')
            ->whereIn('case_id', $caseIds)
            ->where(function (Builder $query): void {
                $query->where('hearing_type', 'Mediation')->orWhereNull('hearing_type');
            })
            ->whereNotIn('status', ['Cancelled', 'Postponed', 'No-show'])
            ->groupBy('case_id')
            ->pluck('start_date', 'case_id');

        $conciliationStarts = CaseUpdate::query()
            ->selectRaw('case_id, MAX(created_at) as start_date')
            ->whereIn('case_id', $caseIds)
            ->where('type', 'status')
            ->where('message', 'like', '% to Pending Conciliation.%')
            ->groupBy('case_id')
            ->pluck('start_date', 'case_id');

        return $cases->mapWithKeys(function (CaseModel $case) use ($mediationStarts, $conciliationStarts): array {
            $mediationStartDate = $this->date($mediationStarts->get($case->id));
            $conciliationStartDate = $this->date($conciliationStarts->get($case->id));
            $mediationDeadline = $mediationStartDate?->modify('+15 days');
            $conciliationOpen = $conciliationStartDate?->modify('+15 days');
            $conciliationDeadline = $conciliationStartDate?->modify('+30 days');

            return [$case->id => [
                'mediation' => [
                    'start_date' => $mediationStartDate,
                    'elapsed_days' => $this->elapsedDays($mediationStartDate),
                    'deadline_date' => $mediationDeadline,
                    'days_until_deadline' => $this->daysUntil($mediationDeadline),
                ],
                'conciliation' => [
                    'start_date' => $conciliationStartDate,
                    'elapsed_days' => $this->elapsedDays($conciliationStartDate),
                    'opens_at' => $conciliationOpen,
                    'days_until_open' => $this->daysUntil($conciliationOpen),
                    'deadline_date' => $conciliationDeadline,
                    'days_until_deadline' => $this->daysUntil($conciliationDeadline),
                ],
            ]];
        })->all();
    }

    private function date(?string $date): ?DateTimeImmutable
    {
        return $date === null ? null : new DateTimeImmutable(substr($date, 0, 10));
    }

    private function elapsedDays(?DateTimeImmutable $startDate): ?int
    {
        if ($startDate === null) {
            return null;
        }

        return (int) $startDate->diff(new DateTimeImmutable(now()->toDateString()))->format('%r%a');
    }

    private function daysUntil(?DateTimeImmutable $date): ?int
    {
        if ($date === null) {
            return null;
        }

        return (int) (new DateTimeImmutable(now()->toDateString()))->diff($date)->format('%r%a');
    }
}
