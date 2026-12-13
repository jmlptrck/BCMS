<?php

namespace App\Services;

use App\Models\CaseModel;
use App\Models\MediationSession;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class CaseWorkflowNavigation
{
    public function __construct(private CaseStatusService $status, private CfaEligibilityService $cfa) {}

    /** @return array{label: string, url: string, alternative?: array{label: string, url: string, status: string}} */
    public function destination(CaseModel $case, User $user): array
    {
        $overview = route('cases.show', $case);
        if ($case->isRejected()) {
            return ['label' => 'Rejection details', 'url' => $overview];
        }
        if ($this->status->isClosed($case) || $case->archived_at) {
            return ['label' => 'Case overview', 'url' => $overview];
        }

        $case->loadMissing(['resolution', 'mediationSessions', 'documents', 'parties', 'certificates', 'referrals']);
        $certificate = $case->certificates->sortByDesc('id')->first();
        if ($case->referrals->contains('status', 'Pending')) {
            return ['label' => 'Review pending referral', 'url' => $overview.'#tab-referral'];
        }
        if ($certificate?->status === 'Issued' || $case->status === 'Referred') {
            return ['label' => 'Review case closure', 'url' => $overview.'#tab-closure'];
        }
        if ($user->canManageCertificates() && in_array($certificate?->status, ['Draft', 'Approved'], true)) {
            return ['label' => 'Preview and print CFA', 'url' => route('cases.certificates.show', [$case, $certificate])];
        }
        if ($case->status === 'Settled' || $case->resolution?->successful_settlement) {
            return $case->resolution?->successful_settlement && $user->canAccess('manage_resolutions')
                ? $this->documents($case, 'settlement', 'Settlement documentation')
                : ['label' => 'Review settlement', 'url' => $overview.'#tab-resolution'];
        }
        if ($this->cfa->review($case)['eligible_for_review']) {
            if ($user->canManageCertificates()) {
                if ($certificate?->status === 'Eligibility Reviewed' && $case->permitsCaseProcessing()) {
                    return ['label' => 'Prepare CFA for printing', 'url' => route('cases.certificates.show', [$case, $certificate])];
                }

                return ['label' => $certificate?->status === 'Eligibility Reviewed' ? 'Prepare CFA draft' : 'CFA eligibility review', 'url' => $overview.'#tab-referral'];
            }

            return ['label' => 'Review case closure', 'url' => $overview.'#tab-closure'];
        }
        if ($case->status === 'For Documentation' && $user->canAccess('manage_resolutions') && $this->status->isEligibleForResolution($case)) {
            return ['label' => 'Record the case outcome', 'url' => $overview.'#tab-resolution'];
        }

        $hearings = $case->mediationSessions->whereNotIn('status', ['Cancelled', 'Completed'])->sortByDesc('scheduled_at');
        $mediation = $hearings->first(fn (MediationSession $hearing): bool => $hearing->hearing_type !== 'Conciliation');
        $conciliation = $hearings->firstWhere('hearing_type', 'Conciliation');
        $canSchedule = Gate::forUser($user)->allows('scheduleHearing', $case) && $this->status->canScheduleHearing($case);
        if ($case->status === 'For Pangkat Constitution') {
            $constitutionHearing = $mediation ?? $case->mediationSessions->where('hearing_type', 'Mediation')->sortByDesc('scheduled_at')->first();

            return [
                'label' => 'Pangkat constitution',
                'url' => $constitutionHearing ? route('hearings.show', [$constitutionHearing, 'step' => 'pangkat']).'#proceedings' : $overview.'#tab-hearings',
            ];
        }
        if (in_array($case->status, ['Pending Conciliation', 'Under Conciliation', 'For Documentation', 'Unresolved'], true)) {
            if ($conciliation) {
                if ($case->status === 'Pending Conciliation' && $user->canAccess('manage_hearings')) {
                    return $this->hearingDocuments($case, $conciliation, $user);
                }

                return ['label' => 'Conciliation proceedings', 'url' => route('hearings.show', $conciliation).'#proceedings'];
            }
            if ($canSchedule) {
                return ['label' => 'Schedule conciliation', 'url' => route('hearings.create', ['case_id' => $case->id, 'procedure' => 'conciliation'])];
            }
        }
        if ($mediation && in_array($case->status, ['Scheduled', 'Under Mediation', 'Pending Mediation'], true)) {
            if ($case->status !== 'Under Mediation' && $user->canAccess('manage_hearings')) {
                return $this->hearingDocuments($case, $mediation, $user);
            }

            return ['label' => 'Mediation proceedings', 'url' => route('hearings.show', $mediation).'#proceedings'];
        }
        if ($canSchedule && in_array($case->status, ['Received', 'Under Assessment', 'Pending Mediation', 'Scheduled'], true)) {
            return ['label' => 'Schedule mediation', 'url' => route('hearings.create', ['case_id' => $case->id])];
        }

        return ['label' => 'Case overview', 'url' => $overview];
    }

    /** @return array{label: string, url: string} */
    private function hearingDocuments(CaseModel $case, MediationSession $hearing, User $user): array
    {
        $documents = $case->documents->where('hearing_id', $hearing->id)->sortByDesc('revision');
        if ($hearing->hearing_type === 'Conciliation') {
            $conciliationNotice = $documents->where('type', 'conciliation_notice')->first();
            $currentNotice = $conciliationNotice
                && ($conciliationNotice->snapshot['hearing_at'] ?? null) === $hearing->scheduled_at?->toDateTimeString();

            if (! $currentNotice) {
                return $this->withOngoingOption($this->documents($case, 'conciliation_notice', 'Prepare conciliation hearing notice', [
                    'hearing_id' => $hearing->id,
                ]), $case, $hearing, $user);
            }
            if ($conciliationNotice->status === 'Prepared') {
                return $this->withOngoingOption([
                    'label' => 'Preview and print conciliation notice',
                    'url' => route('cases.documents.show', [$case, $conciliationNotice]),
                ], $case, $hearing, $user);
            }
            if ($conciliationNotice->status === 'Issued') {
                return [
                    'label' => 'Record conciliation notice delivery',
                    'url' => route('cases.documents.show', [$case, $conciliationNotice]).'#record-document-event',
                ];
            }

            return ['label' => 'Conciliation proceedings', 'url' => route('hearings.show', $hearing).'#proceedings'];
        }

        $respondents = $case->parties->where('role', 'respondent')->where('active', true);
        $schedule = $hearing->scheduled_at?->toDateTimeString();
        $notice = $documents->where('type', 'notice')->first();
        $summonses = $documents->where('type', 'summons')->whereIn('party_id', $respondents->modelKeys())
            ->unique('party_id')->keyBy('party_id');
        $currentNotice = $notice && ($notice->snapshot['hearing_at'] ?? null) === $schedule;
        $currentSummonses = $summonses->filter(fn ($summons): bool => ($summons->snapshot['hearing_at'] ?? null) === $schedule);

        $respondentNeedingSummons = $respondents->first(fn ($party): bool => ! $currentSummonses->has($party->id));
        if ($respondentNeedingSummons) {
            return $this->withOngoingOption($this->documents($case, 'summons', 'Prepare summons', [
                'hearing_id' => $hearing->id,
                'party_id' => $respondentNeedingSummons->id,
            ]), $case, $hearing, $user);
        }

        $summonsToPrint = $currentSummonses->firstWhere('status', 'Prepared');
        if ($summonsToPrint) {
            return $this->withOngoingOption([
                'label' => 'Preview and print summons',
                'url' => route('cases.documents.show', [$case, $summonsToPrint]),
            ], $case, $hearing, $user);
        }
        if (! $currentNotice) {
            return $this->withOngoingOption(
                $this->documents($case, 'notice', 'Prepare hearing notice', ['hearing_id' => $hearing->id]),
                $case,
                $hearing,
                $user,
            );
        }
        if ($notice->status === 'Prepared') {
            return $this->withOngoingOption([
                'label' => 'Preview and print hearing notice',
                'url' => route('cases.documents.show', [$case, $notice]),
            ], $case, $hearing, $user);
        }

        foreach ($respondents as $party) {
            $summons = $currentSummonses[$party->id];
            $attempt = DB::table('summons_services')->where('case_document_id', $summons->id)->latest('id')->first();
            if (! $attempt || $attempt->status === 'Pending') {
                return ['label' => 'Officer’s return and service', 'url' => route('cases.documents.show', [$case, $summons]).'#record-service'];
            }
            if (! $documents->where('type', 'return')->where('party_id', $party->id)->contains(fn ($document): bool => ($document->snapshot['service']['id'] ?? null) === $attempt->id)) {
                return $this->documents($case, 'return', "Prepare Officer's Return");
            }
            if ($attempt->status !== 'Completed') {
                return ['label' => 'Review summons service', 'url' => route('cases.documents.show', [$case, $summons]).'#record-service'];
            }
        }

        $label = $hearing->hearing_type === 'Conciliation' ? 'Conciliation proceedings' : 'Mediation proceedings';

        return ['label' => $label, 'url' => route('hearings.show', $hearing).'#proceedings'];
    }

    /**
     * @param  array{label: string, url: string}  $recommendation
     * @return array{label: string, url: string, alternative?: array{label: string, url: string, status: string}}
     */
    private function withOngoingOption(array $recommendation, CaseModel $case, MediationSession $hearing, User $user): array
    {
        if (! $user->canAccess('manage_hearings')) {
            return $recommendation;
        }

        $status = $hearing->hearing_type === 'Conciliation' ? 'Under Conciliation' : 'Under Mediation';
        if ($case->status !== $status && ! $this->status->canTransition($case, $status)) {
            return $recommendation;
        }

        $recommendation['alternative'] = [
            'label' => 'Record hearing as ongoing',
            'url' => route('hearings.status', $hearing),
            'status' => $status,
        ];

        return $recommendation;
    }

    /**
     * @param  array{hearing_id?: int, party_id?: int}  $selection
     * @return array{label: string, url: string}
     */
    private function documents(CaseModel $case, string $document, string $label, array $selection = []): array
    {
        return ['label' => $label, 'url' => route('cases.show', [$case, 'document' => $document, ...$selection]).'#tab-documents'];
    }
}
