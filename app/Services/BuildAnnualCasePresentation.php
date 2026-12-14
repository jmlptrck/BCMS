<?php

namespace App\Services;

use App\Models\CaseDocument;
use App\Models\CaseModel;
use App\Models\SystemSetting;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class BuildAnnualCasePresentation
{
    public function __construct(private OfficialBookOfCases $officialBook) {}

    /**
     * Build a point-in-time copy of the case records for an LTIA presentation packet.
     *
     * @return array<string, mixed>
     */
    public function forYear(int $year, bool $includeOfficialBook = false): array
    {
        $cases = CaseModel::query()
            ->whereYear('complaint_date', $year)
            ->with([
                'category',
                'certificates:id,case_id,template_snapshot,rendered_text,status,prepared_at,eligibility_verified,eligibility_verified_at',
                'creator',
                'complainant:id,full_name',
                'respondents:id,full_name',
                'parties.resident',
                'mediationSessions',
                'resolution',
                'outcomes',
                'referrals',
                'documents:id,case_id,hearing_id,party_id,type,revision,status,snapshot,html,created_at',
                'updates.user',
            ])
            ->orderBy('complaint_date')
            ->orderBy('case_number')
            ->lazy(100);

        $records = [];
        foreach ($cases->chunk(100) as $chunk) {
            $attempts = DB::table('summons_services')->whereIntegerInRaw('case_id', $chunk->pluck('id')->all())
                ->orderBy('id')->get(['id', 'case_id', 'hearing_id', 'party_id'])->groupBy('case_id');
            foreach ($chunk as $case) {
                $records[] = $this->caseRecord($case, $attempts->get($case->id, collect()));
            }
        }
        $categories = collect($records)->countBy('category')->sortKeys()->all();

        $snapshot = [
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
        if ($includeOfficialBook) {
            $snapshot['official_book'] = $this->officialBook->records(['year' => $year])->all();
        }

        return $snapshot;
    }

    /**
     * @return array<string, mixed>
     */
    private function caseRecord(CaseModel $case, Collection $serviceAttempts): array
    {
        $hearings = $case->mediationSessions
            ->sortBy('scheduled_at')
            ->map(fn ($hearing): array => [
                'id' => $hearing->id,
                'workflow_status' => $hearing->status,
                'type' => $hearing->hearing_type ?: 'Hearing',
                'date' => $hearing->scheduled_at?->toIso8601String(),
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
            'outcome_date' => $case->resolution?->settlement_date?->toDateString()
                ?? $case->outcomes->sortByDesc('outcome_date')->first()?->outcome_date?->toDateString(),
            'parties' => $this->packetParties($case),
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
            'service_attempts' => $serviceAttempts->values(),
            'certificate_eligibility' => collect(CfaEligibilityService::TYPES)->map(fn ($label, $type) => app(CfaEligibilityService::class)->review($case, $type))->all(),
            'certificate_reviews' => $case->certificates->map(function ($certificate): array {
                $metadata = json_decode((string) $certificate->template_snapshot, true) ?? [];

                return ['type' => $metadata['certificate_type'] ?? 'unsuccessful_conciliation', 'verified' => $certificate->eligibility_verified && $certificate->eligibility_verified_at !== null,
                    'verified_at' => $certificate->eligibility_verified_at?->toIso8601String(), 'basis_details' => $metadata['basis_details'] ?? ''];
            })->values()->all(),
            'certificate_forms' => $this->certificateForms($case),
            'applicable_documents' => $this->applicableDocuments($case, $serviceAttempts),
            'documents' => $case->documents
                ->sortBy(fn ($document): string => $document->type.'-'.$document->revision)
                ->map(fn ($document): array => [
                    'id' => $document->id,
                    'type' => $document->type,
                    'revision' => $document->revision,
                    'revision_series' => $document->revisionSeriesKey(),
                    'recipient' => $document->snapshot['recipient'] ?? null,
                    'hearing_id' => $document->hearing_id, 'party_id' => $document->party_id,
                    'captured_html' => base64_encode(gzdeflate($document->html)),
                    'hearing_at' => $document->snapshot['hearing_at'] ?? null,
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

    /** @return list<array<string, mixed>> */
    private function certificateForms(CaseModel $case): array
    {
        $forms = [];
        $eligibility = app(CfaEligibilityService::class);
        foreach (CfaEligibilityService::TYPES as $type => $label) {
            $forms[$type] = ['type' => $type, 'label' => $label, 'status' => 'Not Prepared', 'eligible' => $eligibility->review($case, $type)['eligible_for_review'], 'draft_payload' => base64_encode(gzdeflate(json_encode(app(CaseDocumentDrafts::class)->payload($case, $type), JSON_THROW_ON_ERROR)))];
        }
        foreach ($case->certificates->sortBy('id') as $certificate) {
            $metadata = json_decode((string) $certificate->template_snapshot, true);
            $type = $metadata['certificate_type'] ?? 'unsuccessful_conciliation';
            if ($certificate->status === 'Eligibility Reviewed') {
                $forms[$type] ??= ['type' => $type, 'label' => CfaEligibilityService::TYPES[$type] ?? $type, 'status' => 'Not Prepared'];

                continue;
            }
            $forms[$type] = [
                'type' => $type, 'label' => CfaEligibilityService::TYPES[$type] ?? $type, 'kind' => 'certificate', 'status' => $certificate->status, 'id' => $certificate->id,
                'prepared_at' => $certificate->prepared_at?->toIso8601String(),
                'captured_html' => base64_encode(gzdeflate(view('cases.certificates.document', ['case' => $case, 'caseCertificate' => $certificate, 'paperSize' => 'A4', 'templateApproved' => (bool) ($metadata['template_approved'] ?? false)])->render())),
            ];
        }

        return array_values($forms);
    }

    /** @return list<array<string, mixed>> */
    private function applicableDocuments(CaseModel $case, Collection $serviceAttempts): array
    {
        $existing = $case->documents->sortByDesc('revision')->unique(fn ($document) => $document->revisionSeriesKey());
        $items = [];
        $add = function (string $type, string $label, ?int $hearingId = null, ?int $partyId = null, ?int $serviceId = null, ?string $recipient = null) use (&$items, $existing, $case): void {
            $key = CaseDocument::seriesKey($type, $hearingId, $partyId, $serviceId);
            $prepared = $existing->first(fn ($document) => $document->revisionSeriesKey() === $key);
            $items[$key] = ['type' => $type, 'label' => $label, 'kind' => 'document', 'status' => $prepared?->status ?? 'Not Prepared', 'id' => $prepared?->id, 'revision' => $prepared?->revision, 'prepared_at' => $prepared?->created_at?->toIso8601String(), 'recipient' => $recipient, 'hearing_id' => $hearingId, 'party_id' => $partyId, 'service_id' => $serviceId];
            if ($prepared) {
                $items[$key]['captured_html'] = base64_encode(gzdeflate($prepared->html));
            }
            if (! $prepared) {
                $party = $case->parties->firstWhere('full_name', $recipient);
                $items[$key]['draft_payload'] = base64_encode(gzdeflate(json_encode(app(CaseDocumentDrafts::class)->payload($case, $type, array_filter(['hearing_id' => $hearingId, 'party_id' => $partyId ?? $party?->id, 'service_id' => $serviceId])), JSON_THROW_ON_ERROR)));
            }
        };

        $add('reklamo', 'Reklamo');
        foreach ($case->mediationSessions as $hearing) {
            if ($hearing->status !== 'Cancelled') {
                $add('notice', 'Pahibalo sa Husay', $hearing->id);
                foreach ($case->parties->where('role', 'respondent')->where('active', true) as $party) {
                    $add('summons', 'Summons', $hearing->id, $party->id, null, $party->full_name);
                    $add('return', "Officer's Return", $hearing->id, $party->id, null, $party->full_name);
                }
            }
            if ($hearing->hearing_type === 'Conciliation' && ! in_array($hearing->status, ['Cancelled', 'Postponed', 'No-show', 'Completed'], true)) {
                $add('conciliation_notice', 'Notice of Hearing (Conciliation Proceedings)', $hearing->id);
            }
        }
        foreach ($serviceAttempts as $attempt) {
            $recipient = $case->parties->firstWhere('id', $attempt->party_id)?->full_name;
            $add('return', "Officer's Return", (int) $attempt->hearing_id, (int) $attempt->party_id, (int) $attempt->id, $recipient);
        }
        if ($case->resolution?->successful_settlement && filled($case->resolution?->settlement_agreement)) {
            $add('settlement', 'Malinawong Kasabutan');
        }
        foreach (CaseDocumentService::TYPES as $type => $label) {
            if (! collect($items)->contains('type', $type)) {
                $add($type, $label);
            }
        }
        foreach ($this->certificateForms($case) as $form) {
            $items['cfa-'.$form['type']] = [...$form, 'kind' => 'certificate'];
        }
        foreach ($existing as $document) {
            $key = $document->revisionSeriesKey();
            $items[$key] ??= ['type' => $document->type, 'label' => CaseDocumentService::TYPES[$document->type] ?? ucfirst(str_replace('_', ' ', $document->type)), 'kind' => 'document', 'status' => $document->status, 'id' => $document->id, 'revision' => $document->revision, 'prepared_at' => $document->created_at?->toIso8601String(), 'recipient' => $document->snapshot['recipient'] ?? null, 'hearing_id' => $document->hearing_id, 'party_id' => $document->party_id, 'service_id' => $document->snapshot['service']['id'] ?? null, 'captured_html' => base64_encode(gzdeflate($document->html))];
        }

        return array_values($items);
    }

    /** @return list<array{role: string, name: string, id?: int}> */
    private function packetParties(CaseModel $case): array
    {
        $parties = [];
        foreach (['complainant', 'respondent'] as $role) {
            $activeParties = $case->parties->where('active', true)->where('role', $role);
            $names = $activeParties->map(fn ($party) => $party->full_name ?: $party->resident?->full_name)
                ->filter()->sort();
            if ($names->isEmpty()) {
                $savedName = $case->{$role.'_name'};
                $names = filled($savedName) ? collect([$savedName]) : match ($role) {
                    'complainant' => collect([$case->complainant?->full_name])->filter(),
                    'respondent' => $case->respondents->pluck('full_name')->filter(),
                };
            }
            foreach ($names as $nameIndex => $name) {
                $entry = ['role' => $role, 'name' => $name];
                $matchingParty = $activeParties->first(fn ($party) => ($party->full_name ?: $party->resident?->full_name) === $name);
                if ($matchingParty) {
                    $entry['address'] = $matchingParty->address;
                    $entry['id'] = $matchingParty->id;
                }
                if (isset($activeParties[$nameIndex]) && filled($activeParties[$nameIndex]->full_name ?: $activeParties[$nameIndex]->resident?->full_name)) {
                    $entry['id'] ??= $activeParties[$nameIndex]->id;
                }
                $parties[] = $entry;
            }
        }

        return $parties;
    }
}
