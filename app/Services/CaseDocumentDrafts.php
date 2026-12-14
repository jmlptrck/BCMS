<?php

namespace App\Services;

use App\Models\CaseCertificate;
use App\Models\CaseModel;
use App\Models\SystemSetting;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CaseDocumentDrafts
{
    public function types(): array
    {
        return CaseDocumentService::TYPES + CfaEligibilityService::TYPES;
    }

    public function instances(CaseModel $case, string $type): array
    {
        $case->loadMissing(['mediationSessions', 'parties']);
        if (! in_array($type, ['notice', 'conciliation_notice', 'summons', 'return'], true)) {
            return [['label' => 'Current case information']];
        }
        $instances = [];
        foreach ($case->mediationSessions->where('status', '!=', 'Cancelled')->sortBy('scheduled_at') as $hearing) {
            if ($type === 'conciliation_notice' && $hearing->hearing_type !== 'Conciliation') {
                continue;
            }
            $hearingLabel = $hearing->hearing_type.' | '.$hearing->scheduled_at?->format('M j, Y g:i A');
            if (in_array($type, ['summons', 'return'], true)) {
                foreach ($case->parties->where('role', 'respondent')->where('active', true) as $party) {
                    $instances[] = ['label' => $hearingLabel.' | '.$party->full_name, 'hearing_id' => $hearing->id, 'party_id' => $party->id];
                    if ($type === 'return') {
                        foreach (DB::table('summons_services')->where('case_id', $case->id)->where('hearing_id', $hearing->id)->where('party_id', $party->id)->orderBy('id')->get() as $attempt) {
                            $instances[] = ['label' => $hearingLabel.' | '.$party->full_name.' | Attempt #'.$attempt->id, 'hearing_id' => $hearing->id, 'party_id' => $party->id, 'service_id' => $attempt->id];
                        }
                    }
                }
            } else {
                $instances[] = ['label' => $hearingLabel, 'hearing_id' => $hearing->id];
            }
        }

        return $instances ?: [['label' => 'Awaiting hearing information']];
    }

    public function snapshot(CaseModel $case, string $type, array $context = [], string $language = 'en'): array
    {
        if (! array_key_exists($language, config('case_document_templates.languages', []))) {
            throw ValidationException::withMessages(['document_language' => 'The selected document language is invalid.']);
        }
        $case->loadMissing(['category', 'parties', 'resolution', 'mediationSessions']);
        $hearing = ! empty($context['hearing_id']) ? $case->mediationSessions()->findOrFail($context['hearing_id']) : null;
        $party = ! empty($context['party_id']) ? $case->parties()->where('role', 'respondent')->findOrFail($context['party_id']) : null;
        $service = null;
        if (! empty($context['service_id'])) {
            $service = DB::table('summons_services')->where('case_id', $case->id)->find($context['service_id']);
            abort_unless($type === 'return' && $service, 404);
            abort_if(($hearing && $service->hearing_id !== $hearing->id) || ($party && $service->party_id !== $party->id), 404);
            $hearing = $case->mediationSessions()->findOrFail($service->hearing_id);
            $party = $case->parties()->findOrFail($service->party_id);
        } elseif ($type === 'return' && $hearing && $party) {
            $service = DB::table('summons_services')->where('case_id', $case->id)->where('hearing_id', $hearing->id)->where('party_id', $party->id)->latest('id')->first();
        }
        $settings = SystemSetting::query()->pluck('value', 'key');
        $parties = function (string $role) use ($case): array {
            $parties = $case->parties->where('active', true)->where('role', $role)->map(fn ($party): array => $party->only(['full_name', 'address', 'capacity']))->values()->all();

            return $parties ?: [['full_name' => $case->{$role.'_display_name'}, 'address' => '', 'capacity' => '']];
        };

        return [
            'case_number' => $case->case_number, 'subject' => $case->title, 'category' => $case->category?->name,
            'complaint_date' => $case->complaint_date?->toDateString(), 'received_at' => $case->received_at?->toDateTimeString(), 'prepared_date' => null,
            'hearing_at' => $hearing?->scheduled_at?->toDateTimeString(), 'hearing_type' => $hearing?->hearing_type,
            'recipient' => $party?->full_name ?? $case->respondent_display_name, 'recipient_address' => $party?->address,
            'complainants' => $parties('complainant'), 'respondents' => $parties('respondent'),
            'complaint' => $case->complaint_description, 'relief' => $case->requested_relief,
            'terms' => $case->resolution?->settlement_agreement, 'settlement_date' => $case->resolution?->settlement_date?->toDateString(),
            'barangay' => $settings['document_barangay_name'] ?? $settings['barangay_name'] ?? 'Colorado',
            'province' => $settings['document_province'] ?? 'Davao del Sur', 'city' => $settings['document_city'] ?? 'Digos',
            'official_name' => $settings['document_official_name'] ?? '', 'official_title' => $settings['document_official_title'] ?? '',
            'pangkat_chairperson_name' => '', 'paper' => 'A4', 'document_language' => $language, 'service' => $service ? (array) $service : null,
        ];
    }

    public function payload(CaseModel $case, string $type, array $context = [], string $language = 'en'): array
    {
        abort_unless(array_key_exists($type, $this->types()), 404);
        $snapshot = $this->snapshot($case, $type, $context, $language);
        if (isset(CaseDocumentService::TYPES[$type])) {
            $snapshot['wording'] = app(CaseDocumentWording::class)->resolve($type, $language);
            $snapshot['wording_ceb'] = app(CaseDocumentWording::class)->resolve($type, 'ceb');

        } else {
            $eligibility = app(CfaEligibilityService::class);
            $template = $eligibility->draftTemplate($type);
            if (! $eligibility->review($case, $type)['eligible_for_review']) {
                $template = preg_replace('/^\d+\..*$/m', '________________________________________', $template);
            }
            $replacements = ['province' => $snapshot['province'], 'city' => mb_strtoupper($snapshot['city']), 'barangay_name' => $snapshot['barangay'], 'case_number' => $case->case_number, 'complaint_title' => $case->title, 'complainant_name' => collect($snapshot['complainants'])->pluck('full_name')->implode("\n"), 'respondent_details' => collect($snapshot['respondents'])->pluck('full_name')->implode("\n"), 'form_number' => match ($type) {
                'repudiated_settlement' => 'KP Form No. 20', 'respondent_nonappearance' => 'KP Form No. 20-B', default => 'KP Form No. 20-A'
            }];
            foreach ($replacements as $key => $value) {
                $template = str_replace('{{'.$key.'}}', $value, $template);
            }
            $template = preg_replace('/\{\{[^}]+\}\}/', '________', $template);
            $snapshot['certificate_text'] = $template;
        }

        return $snapshot;
    }

    public function render(CaseModel $case, string $type, array $context = [], string $language = 'en'): string
    {
        return $this->renderPayload($type, $this->payload($case, $type, $context, $language));
    }

    public function renderPayload(string $type, array $snapshot): string
    {
        if (isset(CaseDocumentService::TYPES[$type])) {
            $html = view('cases.documents.paper', ['s' => $snapshot, 'type' => $type])->render();
        } else {
            $certificate = new CaseCertificate(['rendered_text' => $snapshot['certificate_text'], 'status' => 'Draft']);
            $html = view('cases.certificates.document', ['case' => (object) ['case_number' => $snapshot['case_number']], 'caseCertificate' => $certificate, 'paperSize' => 'A4', 'templateApproved' => false, 'draftLanguage' => $snapshot['document_language']])->render();
        }

        return str_replace('<body>', '<body><div style="border:1px solid #800000;padding:6px;margin-bottom:12px;font:12px Arial;color:#800000">AUTO-FILLED DRAFT: For review only. Blank fields and legal conditions require verification. Not issued.</div>', $html);
    }
}
