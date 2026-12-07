<?php

namespace App\Services;

use App\Models\CaseModel;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;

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
        $mediationStart = $case->mediationSessions()
            ->where(function (Builder $query): void {
                $query->where('hearing_type', 'Mediation')->orWhereNull('hearing_type');
            })
            ->whereNotIn('status', ['Cancelled', 'Postponed', 'No-show'])
            ->oldest('scheduled_at')
            ->value('scheduled_at');

        $pangkatConstitutedAt = $case->updates()
            ->where('type', 'status')
            ->where('message', 'like', '% to Pending Conciliation.%')
            ->latest('id')
            ->value('created_at');

        $mediationStartDate = $this->date($mediationStart);
        $conciliationStartDate = $this->date($pangkatConstitutedAt);

        return [
            'mediation' => [
                'start_date' => $mediationStartDate,
                'elapsed_days' => $this->elapsedDays($mediationStartDate),
                'deadline_date' => $mediationStartDate?->modify('+15 days'),
                'days_until_deadline' => $this->daysUntil($mediationStartDate?->modify('+15 days')),
            ],
            'conciliation' => [
                'start_date' => $conciliationStartDate,
                'elapsed_days' => $this->elapsedDays($conciliationStartDate),
                'opens_at' => $conciliationStartDate?->modify('+15 days'),
                'days_until_open' => $this->daysUntil($conciliationStartDate?->modify('+15 days')),
                'deadline_date' => $conciliationStartDate?->modify('+30 days'),
                'days_until_deadline' => $this->daysUntil($conciliationStartDate?->modify('+30 days')),
            ],
        ];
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
