<?php

namespace App\Services;

use App\Models\CaseDocument;

class AnnualPacketDocuments
{
    public function catalog(array $case): array
    {
        $items = [];
        $entries = [...($case['documents'] ?? []), ...($case['applicable_documents'] ?? [])];
        foreach ($entries as $entry) {
            if (! empty($entry['id'])) {
                $stored = collect($case['documents'] ?? [])->firstWhere('id', $entry['id']);
                if ($stored && ($entry['kind'] ?? 'document') !== 'certificate') {
                    $entry = [...$stored, ...$entry];
                }
            }
            $type = $entry['type'];
            $series = isset($entry['revision_series']) ? json_decode($entry['revision_series'], true) : null;
            $entry['hearing_id'] ??= $series[1] ?? null;
            $entry['party_id'] ??= $series[2] ?? null;
            $entry['service_id'] ??= $series[3] ?? null;
            $key = $this->key($type, $entry);
            if (! isset($items[$key]) || ($entry['revision'] ?? 0) >= ($items[$key]['revision'] ?? 0)) {
                $items[$key] = [...($items[$key] ?? []), ...$entry];
            }
        }
        foreach ($case['certificate_forms'] ?? [] as $entry) {
            $items[$this->key($entry['type'], [])] = [...($items[$this->key($entry['type'], [])] ?? []), ...$entry, 'kind' => 'certificate'];
        }
        $contexts = $this->applicableContexts($case);
        foreach ($contexts as $key => $context) {
            $items[$key] ??= ['status' => 'Not Prepared', ...$context];
        }
        $items = array_filter($items, fn (array $entry, string $key): bool => isset($contexts[$key]) || ! empty($entry['id']), ARRAY_FILTER_USE_BOTH);
        foreach ($items as $key => &$entry) {
            $entry['historical'] = ! isset($contexts[$key]);
        }
        unset($entry);
        $hearingOrder = collect($case['hearings'] ?? [])->sortBy('date')->pluck('id')->filter(fn ($id): bool => is_int($id) || is_string($id))->values()->flip();
        uasort($items, function (array $first, array $second) use ($hearingOrder): int {
            $order = fn (array $entry): array => [$entry['historical'] ? 1 : 0,
                $entry['type'] === 'reklamo' ? -1 : (isset($entry['hearing_id']) ? ($hearingOrder[$entry['hearing_id']] ?? 999) : 1000),
                array_search($entry['type'], ['reklamo', 'notice', 'conciliation_notice', 'summons', 'return', 'settlement', 'repudiated_settlement', 'unsuccessful_conciliation', 'respondent_nonappearance'], true) ?: 0,
                $entry['party_id'] ?? 0, $entry['service_id'] ?? 0];

            return $order($first) <=> $order($second);
        });
        $registry = app(CaseDocumentDrafts::class)->types();

        return array_values(array_map(fn (array $entry): array => ['label' => $registry[$entry['type']] ?? $entry['type'], 'kind' => isset(CfaEligibilityService::TYPES[$entry['type']]) ? 'certificate' : 'document', ...$entry], $items));
    }

    /** Determine procedural applicability exclusively from the captured packet data. */
    public function applicableContexts(array $case): array
    {
        $contexts = [];
        $add = function (string $type, array $context = []) use (&$contexts): void {
            $contexts[$this->key($type, $context)] = ['type' => $type, ...$context];
        };
        $add('reklamo');
        $hearings = collect($case['hearings'] ?? [])->filter(fn (array $hearing): bool => ($hearing['workflow_status'] ?? $hearing['status'] ?? '') !== 'Cancelled');
        foreach ($hearings as $hearing) {
            $type = $hearing['type'] ?? null;
            if (! in_array($type, ['Mediation', 'Conciliation'], true)) {
                continue;
            }
            $add($type === 'Conciliation' ? 'conciliation_notice' : 'notice', ['hearing_id' => $hearing['id'] ?? null]);
            $respondents = array_values(array_filter($case['parties'] ?? [], fn (array $party): bool => ($party['role'] ?? '') === 'respondent'));
            foreach ($respondents ?: [[]] as $party) {
                $context = ['hearing_id' => $hearing['id'] ?? null, 'party_id' => $party['id'] ?? null, 'recipient' => $party['name'] ?? null];
                $add('summons', $context);
                $add('return', $context);
            }
        }
        foreach ($case['service_attempts'] ?? [] as $attempt) {
            $recordedHearing = collect($case['hearings'] ?? [])->firstWhere('id', $attempt['hearing_id'] ?? null);
            if ($recordedHearing && ($recordedHearing['workflow_status'] ?? $recordedHearing['status'] ?? '') === 'Cancelled') {
                continue;
            }
            $add('return', ['hearing_id' => $attempt['hearing_id'] ?? null, 'party_id' => $attempt['party_id'] ?? null, 'service_id' => $attempt['id'] ?? null]);
        }
        $settled = ($case['resolution']['successful_settlement'] ?? false) === true;
        if ($settled) {
            $add('settlement');
        }
        $reviews = collect($case['certificate_reviews'] ?? []);
        $forms = collect($case['certificate_forms'] ?? []);
        $eligibility = $case['certificate_eligibility'] ?? [];
        $conciliation = $hearings->where('type', 'Conciliation');
        $unresolved = ! empty($case['outcomes']) || (($case['resolution']['successful_settlement'] ?? null) === false);
        foreach (CfaEligibilityService::TYPES as $type => $label) {
            $review = $reviews->first(fn (array $review): bool => ($review['type'] ?? '') === $type && ($review['verified'] ?? false) === true);
            $eligible = ($eligibility[$type]['eligible_for_review'] ?? $forms->firstWhere('type', $type)['eligible'] ?? false) === true;
            $supported = match ($type) {
                'repudiated_settlement' => $settled && $review && filled($review['basis_details'] ?? null),
                'respondent_nonappearance' => $review && filled($review['basis_details'] ?? null)
                    && $conciliation->contains(fn (array $hearing): bool => ($hearing['workflow_status'] ?? $hearing['status'] ?? '') === 'No-show'),
                'unsuccessful_conciliation' => ! $settled && $unresolved && $conciliation->contains(fn (array $hearing): bool => in_array($hearing['workflow_status'] ?? $hearing['status'] ?? '', ['Completed', 'Under Conciliation', 'For Documentation'], true))
                    && (($eligibility[$type]['final_conciliation_recorded'] ?? false) === true || $review),
                default => false,
            };
            if ($supported && ($eligible || $review)) {
                $add($type);
            }
        }

        return $contexts;
    }

    private function key(string $type, array $entry): string
    {
        $key = CaseDocument::seriesKey($type, $entry['hearing_id'] ?? null, $entry['party_id'] ?? null, $entry['service_id'] ?? null);

        return empty($entry['party_id']) && in_array($type, ['summons', 'return'], true) && filled($entry['recipient'] ?? null)
            ? $key.'|'.$entry['recipient'] : $key;
    }

    public function preview(array $case, array $packet, array $document, string $language): string
    {
        if (! empty($document['captured_html'])) {
            $html = gzinflate(base64_decode($document['captured_html']));
            if ($html !== '') {
                return $html;
            }
        }
        if (! empty($document['preview_html'])) {
            return $document['preview_html'];
        }
        if (! empty($document['preview_compressed'])) {
            return gzinflate(base64_decode($document['preview_compressed']));
        }
        if (! array_key_exists($document['type'], app(CaseDocumentDrafts::class)->types())) {
            return '<!doctype html><html><body><h1>'.e($document['label']).'</h1><p>Saved template content was not captured in this packet.</p><p>'.e($case['case_number'] ?? '').'</p><p>'.e($case['title'] ?? '').'</p></body></html>';
        }
        if (! empty($document['draft_payload'])) {
            $payload = json_decode(gzinflate(base64_decode($document['draft_payload'])), true, flags: JSON_THROW_ON_ERROR);
        } else {
            $parties = fn (string $role): array => array_map(fn (array $party): array => ['full_name' => $party['name'] ?? '', 'address' => $party['address'] ?? '', 'capacity' => ''], array_values(array_filter($case['parties'] ?? [], fn (array $party): bool => $party['role'] === $role)));
            $hearing = collect($case['hearings'] ?? [])->firstWhere('id', $document['hearing_id'] ?? 0);
            $party = collect($case['parties'] ?? [])->firstWhere('id', $document['party_id'] ?? 0);
            $service = collect($case['service_attempts'] ?? [])->firstWhere('id', $document['service_id'] ?? 0);
            $payload = ['case_number' => $case['case_number'] ?? '', 'subject' => $case['title'] ?? '', 'complaint_date' => $case['complaint_date'] ?? null, 'received_at' => null, 'prepared_date' => null,
                'hearing_at' => $hearing['date'] ?? null, 'recipient' => $document['recipient'] ?? $party['name'] ?? '', 'recipient_address' => $party['address'] ?? '',
                'complainants' => $parties('complainant'), 'respondents' => $parties('respondent'), 'complaint' => $case['complaint_description'] ?? '', 'relief' => $case['requested_relief'] ?? '',
                'terms' => $case['resolution']['settlement_agreement'] ?? '', 'settlement_date' => $case['resolution']['settlement_date'] ?? null,
                'barangay' => $packet['barangay']['name'] ?? '', 'province' => $packet['barangay']['province'] ?? '', 'city' => $packet['barangay']['city'] ?? '',
                'official_name' => $packet['barangay']['official_name'] ?? '', 'official_title' => $packet['barangay']['official_title'] ?? '', 'pangkat_chairperson_name' => '', 'paper' => 'A4', 'service' => isset($service['status']) ? $service : null];
        }
        $payload['document_language'] = $language;
        if (isset(CaseDocumentService::TYPES[$document['type']])) {
            if ($language === 'ceb' && isset($payload['wording_ceb'])) {
                $payload['wording'] = $payload['wording_ceb'];
            } elseif (! isset($payload['wording']) || $language === 'ceb') {
                $payload['wording'] = ['common' => config('case_document_templates.common_defaults.'.$language), 'template' => config('case_document_templates.templates.'.$document['type'].'.defaults.'.$language)];
            }
        } else {
            $template = app(CfaEligibilityService::class)->draftTemplate($document['type']);
            $template = preg_replace('/^\d+\..*$/m', '________________________________________', $template);
            foreach (['case_number' => $payload['case_number'], 'complaint_title' => $payload['subject'], 'province' => $payload['province'], 'city' => $payload['city'], 'barangay_name' => $payload['barangay'], 'complainant_name' => collect($payload['complainants'])->pluck('full_name')->implode("\n"), 'respondent_details' => collect($payload['respondents'])->pluck('full_name')->implode("\n"), 'form_number' => match ($document['type']) {
                'repudiated_settlement' => 'KP Form No. 20', 'respondent_nonappearance' => 'KP Form No. 20-B', default => 'KP Form No. 20-A'
            }] as $key => $value) {
                $template = str_replace('{{'.$key.'}}', $value, $template);
            }
            $payload['certificate_text'] ??= preg_replace('/\{\{[^}]+\}\}/', '________', $template);
        }
        $html = app(CaseDocumentDrafts::class)->renderPayload($document['type'], $payload);
        if (! empty($document['id'])) {
            $html = str_replace('AUTO-FILLED DRAFT:', 'Saved original content was not captured in this older packet. Snapshot reconstruction only. AUTO-FILLED DRAFT:', $html);
        }

        return $html;
    }
}
