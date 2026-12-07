<?php

namespace App\Services;

use App\Models\CaseModel;
use App\Models\SystemSetting;

class BuildAnnualCasePresentation
{
    /**
     * Build a point-in-time copy of the case records for an LTIA presentation packet.
     *
     * @return array<string, mixed>
     */
    public function forYear(int $year): array
    {
        $cases = CaseModel::query()
            ->withTrashed()
            ->whereYear('complaint_date', $year)
            ->with([
                'category',
                'creator',
                'parties.resident',
                'mediationSessions',
                'resolution',
                'outcomes',
                'referrals',
                'documents',
                'updates.user',
            ])
            ->orderBy('complaint_date')
            ->orderBy('case_number')
            ->get();

        $records = $cases->map(fn (CaseModel $case): array => $this->caseRecord($case))->all();
        $categories = collect($records)->countBy('category')->sortKeys()->all();

        return [
            'assessment_year' => $year,
            'generated_at' => now()->toIso8601String(),
            'barangay' => [
                'name' => SystemSetting::value('barangay_name', config('barangay.defaults.barangay_name')),
                'address' => SystemSetting::value('barangay_address', config('barangay.defaults.barangay_address')),
            ],
            'summary' => [
                'total_cases' => count($records),
                'resolved_cases' => collect($records)->where('outcome_label', 'Resolved')->count(),
                'unresolved_cases' => collect($records)->where('outcome_label', 'Unresolved')->count(),
                'pending_or_in_progress_cases' => collect($records)->whereNull('outcome_label')->count(),
                'categories' => $categories,
            ],
            'cases' => $records,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function caseRecord(CaseModel $case): array
    {
        $hearings = $case->mediationSessions
            ->sortBy('scheduled_at')
            ->map(fn ($hearing): array => [
                'type' => $hearing->hearing_type ?: 'Hearing',
                'date' => $hearing->scheduled_at?->toIso8601String(),
                'location' => $hearing->location,
                'status' => $hearing->status === 'Completed'
                    ? ($case->recordedOutcomeLabel() ?? 'Awaiting outcome')
                    : $hearing->status,
            ])
            ->values();

        return [
            'case_id' => $case->id,
            'case_number' => $case->case_number,
            'title' => $case->title,
            'category' => $case->category?->name ?? 'Uncategorized',
            'complaint_date' => $case->complaint_date?->toDateString(),
            'incident_date' => $case->incident_date?->toDateString(),
            'incident_location' => $case->incident_location,
            'complaint_description' => $case->complaint_description,
            'requested_relief' => $case->requested_relief,
            'registered_by' => $case->creator?->name ?? 'Not recorded',
            'case_status' => $case->status,
            'approval_status' => $case->approval_status ?? 'Not recorded',
            'archived' => $case->trashed() || filled($case->archived_at),
            'closed_at' => $case->closed_at?->toIso8601String(),
            'outcome_label' => $case->recordedOutcomeLabel(),
            'parties' => $case->parties
                ->where('active', true)
                ->sortBy(fn ($party): string => $party->role.'-'.$party->full_name)
                ->map(fn ($party): array => [
                    'role' => $party->role,
                    'name' => $party->full_name ?: $party->resident?->full_name ?: 'Not recorded',
                ])
                ->values(),
            'first_recorded_hearing_at' => $hearings->first()['date'] ?? null,
            'hearings' => $hearings,
            'resolution' => $case->resolution ? [
                'settlement_date' => $case->resolution->settlement_date?->toDateString(),
                'successful_settlement' => $case->resolution->successful_settlement,
                'settlement_agreement' => $case->resolution->settlement_agreement,
                'final_resolution' => $case->resolution->final_resolution,
                'unresolved_reason' => $case->resolution->unresolved_reason,
                'remarks' => $case->resolution->remarks,
            ] : null,
            'outcomes' => $case->outcomes
                ->sortBy('outcome_date')
                ->map(fn ($outcome): array => [
                    'date' => $outcome->outcome_date?->toDateString(),
                    'reason' => $outcome->reason,
                ])
                ->values(),
            'referrals' => $case->referrals
                ->sortBy('referral_date')
                ->map(fn ($referral): array => [
                    'office' => $referral->receiving_office,
                    'date' => $referral->referral_date?->toDateString(),
                    'reference_number' => $referral->reference_number,
                    'status' => $referral->status,
                    'remarks' => $referral->remarks,
                    'completed_at' => $referral->completed_at?->toIso8601String(),
                ])
                ->values(),
            'documents' => $case->documents
                ->sortBy(fn ($document): string => $document->type.'-'.$document->revision)
                ->map(fn ($document): array => [
                    'id' => $document->id,
                    'type' => $document->type,
                    'revision' => $document->revision,
                    'status' => $document->status,
                    'prepared_at' => $document->created_at?->toIso8601String(),
                ])
                ->values(),
            'history' => $case->updates
                ->sortBy('created_at')
                ->map(fn ($update): array => [
                    'date' => $update->created_at?->toIso8601String(),
                    'action' => $update->message,
                    'recorded_by' => $update->user?->name ?? 'Not recorded',
                ])
                ->values(),
        ];
    }
}
