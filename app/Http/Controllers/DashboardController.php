<?php

namespace App\Http\Controllers;

use App\Models\CaseCategory;
use App\Models\CaseModel;
use App\Models\MediationSession;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        $request->validate(['year' => ['nullable', 'regex:/^(all|[0-9]{4})$/'], 'month' => ['nullable', 'integer', 'between:1,12']]);
        $selectedYear = $request->input('year') ?: (string) now()->year;
        $selectedMonth = $request->filled('month') ? $request->integer('month') : null;
        $registrationsByDate = CaseModel::query()
            ->selectRaw('complaint_date, COUNT(*) as total')
            ->groupBy('complaint_date')->get();
        $availableYears = $registrationsByDate->pluck('complaint_date')
            ->filter()->map(fn ($date) => $date->year)->push(now()->year)->unique()->sortDesc()->values();
        if ($selectedYear !== 'all' && ! $availableYears->contains((int) $selectedYear)) {
            $availableYears = $availableYears->push((int) $selectedYear)->sortDesc()->values();
        }
        $periodFilter = fn (Builder $query, string $column): Builder => $query
            ->when($selectedYear !== 'all', fn (Builder $query) => $query->whereYear($column, $selectedYear))
            ->when($selectedMonth, fn (Builder $query) => $query->whereMonth($column, $selectedMonth));
        $filter = fn (Builder $query): Builder => $periodFilter($query, 'complaint_date');
        $cases = $filter(CaseModel::query());
        $recentCases = (clone $cases)->with(['complainant', 'category'])->latest()->take(5)->get();
        $upcomingHearings = MediationSession::with('case')
            ->when($selectedMonth, fn (Builder $query) => $periodFilter($query->whereHas('case'), 'scheduled_at'), fn (Builder $query) => $query->whereHas('case', $filter))
            ->whereNotIn('status', ['Completed', 'Cancelled'])->where('scheduled_at', '>=', now())->orderBy('scheduled_at')->take(5)->get();

        $statusTotals = (clone $cases)->select('status')
            ->selectRaw(
                "CASE WHEN status = 'Closed' AND EXISTS (
                    SELECT 1 FROM case_updates WHERE case_id = cases.id AND type = 'closure' AND message LIKE ?
                ) THEN 'Referred' ELSE case_outcome END AS report_outcome, COUNT(*) AS total",
                ['Case closed from Referred on %'],
            )
            ->groupBy('status', 'report_outcome')->get();
        $totalCaseCount = $statusTotals->sum('total');
        $caseCounts = $statusTotals->groupBy(fn (CaseModel $case): string => match ($case->isRejected() ? CaseModel::REJECTED : $case->status) {
            'Received', 'Pending', 'Under Assessment', 'Pending Mediation', 'Scheduled',
            'For Pangkat Constitution', 'Pending Conciliation', 'For Documentation' => 'Pending',
            'Under Mediation', 'Under Conciliation', 'Arbitration' => 'Under Mediation',
            'Settled', 'Resolved' => 'Resolved',
            'Closed', 'Archived' => match ($case->report_outcome) {
                'Settled', 'Resolved' => 'Resolved',
                'Unresolved' => 'Unresolved',
                'Referred' => 'Referred',
                default => $case->status,
            },
            default => $case->status,
        })->map(fn ($casesInGroup) => $casesInGroup->sum('total'));

        $monthlyStats = $selectedMonth ? [$selectedMonth => 0] : array_fill(1, 12, 0);
        foreach ($registrationsByDate as $registration) {
            $date = $registration->complaint_date;
            if ($date && ($selectedYear === 'all' || (string) $date->year === $selectedYear) && (! $selectedMonth || $date->month === $selectedMonth)) {
                $monthlyStats[$date->month] += $registration->total;
            }
        }
        $categoryStats = CaseCategory::withCount(['cases' => $filter])
            ->orderByDesc('cases_count')->orderBy('name')->take(5)->get();

        $periodLabel = ($selectedMonth ? date('F', mktime(0, 0, 0, $selectedMonth, 1)).' · ' : '').($selectedYear === 'all' ? 'All years' : $selectedYear);
        $chartData = ['monthlyLabels' => array_map(fn ($month) => date('M', mktime(0, 0, 0, $month, 1)), array_keys($monthlyStats)), 'monthlyValues' => array_values($monthlyStats), 'categoryLabels' => $categoryStats->pluck('name'), 'categoryValues' => $categoryStats->pluck('cases_count')];

        return view('dashboard', compact('selectedYear', 'selectedMonth', 'periodLabel', 'chartData', 'availableYears', 'recentCases', 'upcomingHearings', 'caseCounts', 'totalCaseCount', 'monthlyStats', 'categoryStats'));
    }
}
