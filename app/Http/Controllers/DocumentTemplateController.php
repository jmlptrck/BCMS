<?php

namespace App\Http\Controllers;

use App\Services\CaseDocumentService;
use App\Services\CaseDocumentWording;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DocumentTemplateController extends Controller
{
    public function index(Request $request, CaseDocumentWording $wording): View
    {
        $this->authorizeTemplateAccess($request);

        $selection = $request->validate([
            'type' => ['nullable', Rule::in(array_keys(CaseDocumentService::TYPES))],
            'language' => ['nullable', Rule::in(array_keys($wording->languages()))],
        ]);
        $type = $selection['type'] ?? 'reklamo';
        $language = $selection['language'] ?? 'en';
        $fields = $wording->fields($type, $language);

        return view('settings.document-templates', [
            'documentTypes' => CaseDocumentService::TYPES,
            'languages' => $wording->languages(),
            'selectedType' => $type,
            'selectedLanguage' => $language,
            'fields' => $fields,
        ]);
    }

    public function update(Request $request, CaseDocumentWording $wording): RedirectResponse
    {
        $this->authorizeTemplateAccess($request);

        [$type, $language] = $this->selection($request, $wording);
        $validated = $request->validate($this->wordingRules($type, $language, $wording));
        $wording->save($type, $language, $validated['common'], $validated['wording']);

        return redirect()->route('settings.document-templates.index', [
            'type' => $type,
            'language' => $language,
        ])->with('success', 'Document template wording saved. Existing prepared documents were not changed.');
    }

    public function preview(Request $request, CaseDocumentWording $wording): View
    {
        $this->authorizeTemplateAccess($request);

        [$type, $language] = $this->selection($request, $wording);
        $validated = $request->validate($this->wordingRules($type, $language, $wording));
        $snapshot = $this->sampleSnapshot(
            $type,
            $language,
            $wording->resolve($type, $language, [
                'common' => $validated['common'],
                'template' => $validated['wording'],
            ]),
        );

        return view('cases.documents.paper', ['s' => $snapshot, 'type' => $type]);
    }

    private function authorizeTemplateAccess(Request $request): void
    {
        abort_unless($request->user()?->canAccess('manage_document_templates') ?? false, 403);
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function selection(Request $request, CaseDocumentWording $wording): array
    {
        $selection = $request->validate([
            'type' => ['required', Rule::in(array_keys(CaseDocumentService::TYPES))],
            'language' => ['required', Rule::in(array_keys($wording->languages()))],
        ]);

        return [$selection['type'], $selection['language']];
    }

    private function wordingRules(string $type, string $language, CaseDocumentWording $wording): array
    {
        $fields = $wording->fields($type, $language);
        $commonKeys = array_keys($fields['common']);
        $wordingKeys = array_keys($fields['wording']);
        $rules = [
            'common' => ['required', 'array:'.implode(',', $commonKeys)],
            'wording' => ['required', 'array:'.implode(',', $wordingKeys)],
        ];

        foreach ($commonKeys as $key) {
            $rules['common.'.$key] = ['required', 'string', 'max:2000'];
        }

        foreach ($wordingKeys as $key) {
            $rules['wording.'.$key] = ['required', 'string', 'max:2000'];
        }

        if ($type === 'return') {
            foreach (['method_dwelling', 'method_office'] as $key) {
                $rules['wording.'.$key][] = function (string $attribute, mixed $value, \Closure $fail): void {
                    if (! is_string($value) || ! str_contains($value, ':recipient')) {
                        $fail('Keep the :recipient placeholder so the service recipient remains in the document.');
                    }
                };
            }
        }

        return $rules;
    }

    private function sampleSnapshot(string $type, string $language, array $wording): array
    {
        return [
            'case_number' => 'PREVIEW-001',
            'subject' => 'Sample dispute',
            'category' => 'Sample category',
            'complainants' => [[
                'full_name' => 'Sample Complainant',
                'address' => 'Sample Address 1',
                'capacity' => '',
            ]],
            'respondents' => [[
                'full_name' => 'Sample Respondent',
                'address' => 'Sample Address 2',
                'capacity' => '',
            ]],
            'complaint' => 'Sample complaint details for preview only.',
            'relief' => 'Sample requested relief for preview only.',
            'complaint_date' => '2026-01-15',
            'received_at' => '2026-01-15 10:00:00',
            'prepared_date' => '2026-01-15',
            'hearing_at' => '2026-02-20 09:00:00',
            'hearing_location' => 'Sample Barangay Hall',
            'hearing_type' => $type === 'conciliation_notice' ? 'Conciliation' : 'Mediation',
            'recipient' => 'Sample Respondent',
            'recipient_address' => 'Sample Address 2',
            'service' => [
                'status' => 'Completed',
                'method' => 'dwelling',
                'recipient' => 'Sample Household Member',
                'officer' => 'Sample Service Officer',
                'attempted_at' => '2026-02-10 09:00:00',
                'acknowledgment' => 'Sample acknowledgment for preview only.',
                'remarks' => 'Sample service remarks for preview only.',
            ],
            'terms' => 'Sample settlement terms for preview only.',
            'settlement_date' => '2026-02-20',
            'follow_up' => 'Sample follow-up details.',
            'barangay' => 'Sample Barangay',
            'province' => 'Sample Province',
            'city' => 'Sample City',
            'official_name' => 'Sample Official',
            'official_title' => 'Lupon Chairperson',
            'paper' => 'A4',
            'template_version' => $type === 'summons' ? 5 : 1,
            'document_language' => $language,
            'document_language_confirmed' => true,
            'settlement_language' => $language,
            'settlement_language_confirmed' => true,
            'settlement_attestor_name' => 'Sample Attesting Chair',
            'settlement_attestor_role' => 'lupon_chairperson',
            'pangkat_chairperson_name' => 'Sample Pangkat Chairperson',
            'receipt' => [
                'actual_at' => '2026-01-15 10:00:00',
                'details' => 'Sample recipient confirmation.',
            ],
            'wording' => $wording,
        ];
    }
}
