<?php

namespace App\Services;

use App\Models\CaseDocument;
use App\Models\CaseModel;
use App\Models\SystemSetting;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CaseDocumentService
{
    public const TYPES = [
        'reklamo' => 'Reklamo',
        'notice' => 'Pahibalo sa Husay',
        'summons' => 'Summons',
        'return' => "Officer's Return",
        'settlement' => 'Malinawong Kasabutan',
    ];

    public const METHODS = [
        'personal' => 'Personally delivered to the respondent',
        'refused' => 'Personally offered but refused by the respondent',
        'dwelling' => 'Left at the respondent’s dwelling with an appropriate person',
        'office' => 'Left at the respondent’s office or place of business with an appropriate person',
    ];

    public function __construct(private CaseDocumentWording $wording) {}

    public static function permissionForType(string $type): string
    {
        return match ($type) {
            'notice', 'summons', 'return' => 'manage_hearings',
            'settlement' => 'manage_resolutions',
            default => 'manage_cases',
        };
    }

    public function prepare(CaseModel $case, array $data): CaseDocument
    {
        return DB::transaction(function () use ($case, $data): CaseDocument {
            $case = CaseModel::query()->lockForUpdate()->findOrFail($case->id);
            if (! $case->permitsCaseProcessing() || $case->status === 'Closed' || $case->closed_at || $case->archived_at) {
                throw ValidationException::withMessages(['document' => 'Closed or archived cases retain their documents but cannot receive new drafts.']);
            }
            $case->load(['category', 'parties', 'resolution']);
            $type = $data['type'];
            $hearing = null;
            $party = null;
            $service = null;
            $source = null;
            if (in_array($type, ['notice', 'summons'], true)) {
                $hearing = $case->mediationSessions()->findOrFail($data['hearing_id'] ?? 0);
                if ($hearing->status === 'Cancelled') {
                    throw ValidationException::withMessages(['hearing_id' => 'Select a hearing that has not been cancelled.']);
                }
            }
            if ($type === 'summons') {
                $party = $case->parties()->where('active', true)->where('role', 'respondent')->findOrFail($data['party_id'] ?? 0);
            }
            if ($type === 'return') {
                $service = DB::table('summons_services')->where('case_id', $case->id)->find($data['service_id'] ?? 0);
                if (! $service) {
                    throw ValidationException::withMessages(['service_id' => 'Select a recorded summons service attempt.']);
                }
                $source = $case->documents()->findOrFail($service->case_document_id);
                $hearing = $case->mediationSessions()->findOrFail($service->hearing_id);
                $party = $case->parties()->findOrFail($service->party_id);
            }
            if ($type === 'settlement' && (! $case->resolution?->successful_settlement || blank($case->resolution->settlement_agreement))) {
                throw ValidationException::withMessages(['document' => 'Record the actual agreement through the authorized resolution workflow first.']);
            }
            $settings = SystemSetting::query()->pluck('value', 'key');
            $get = fn (string $key, string $default = '') => (string) ($settings[$key] ?? $default);
            if (blank($get('document_official_name')) || blank($get('document_official_title'))) {
                throw ValidationException::withMessages(['document' => 'Configure the authorized document official name and title in Settings first.']);
            }
            $paper = $get('document_paper_size', 'A4');
            $snapshot = [
                'case_number' => $case->case_number,
                'subject' => $case->title,
                'category' => $case->category?->name,
                'complainants' => $this->parties($case, 'complainant'),
                'respondents' => $this->parties($case, 'respondent'),
                'complaint' => $case->complaint_description,
                'relief' => $case->requested_relief,
                'complaint_date' => $case->complaint_date?->toDateString(),
                'received_at' => $case->received_at?->toDateTimeString(),
                'prepared_date' => $data['prepared_date'],
                'hearing_at' => $hearing?->scheduled_at?->toDateTimeString(),
                'hearing_location' => $hearing?->location,
                'hearing_type' => $hearing?->hearing_type,
                'recipient' => $party?->full_name,
                'recipient_address' => $party?->address,
                'service' => $service ? (array) $service : null,
                'terms' => $case->resolution?->settlement_agreement,
                'settlement_date' => $case->resolution?->settlement_date?->toDateString(),
                'follow_up' => $case->resolution?->remarks,
                'barangay' => filled($get('document_barangay_name'))
                    ? $get('document_barangay_name')
                    : $get('barangay_name', config('barangay.name')),
                'province' => $get('document_province', 'Davao del Sur'),
                'city' => $get('document_city', 'Digos'),
                'official_name' => $get('document_official_name'),
                'official_title' => $get('document_official_title'),
                'paper' => in_array($paper, ['A4', 'Letter', 'Legal', 'Folio'], true) ? $paper : 'A4',
                'template_version' => $type === 'summons' ? 5 : 1,
            ];
            $snapshot['document_language'] = $data['document_language'];
            $snapshot['document_language_confirmed'] = true;
            if ($type === 'settlement') {
                $snapshot['settlement_language'] = $data['document_language'];
                $snapshot['settlement_language_confirmed'] = true;
                $snapshot['settlement_attestor_name'] = $data['settlement_attestor_name'];
                $snapshot['settlement_attestor_role'] = $data['settlement_attestor_role'];
            }
            $snapshot['wording'] = $this->wording->resolve($type, $data['document_language']);
            if ($source) {
                $snapshot['recipient'] = $source->snapshot['recipient'];
                $snapshot['case_number'] = $source->snapshot['case_number'];
                $snapshot['source_summons_id'] = $source->id;
            }
            $revision = (int) $case->documents()->where('type', $type)->max('revision') + 1;
            $document = $case->documents()->create([
                'hearing_id' => $hearing?->id, 'party_id' => $party?->id,
                'type' => $type, 'revision' => $revision, 'snapshot' => $snapshot,
                'status' => 'Prepared', 'prepared_by' => Auth::id(),
                'html' => view('cases.documents.paper', ['s' => $snapshot, 'type' => $type])->render(),
            ]);
            $case->updates()->create([
                'user_id' => Auth::id(), 'type' => 'document',
                'message' => self::TYPES[$type].' revision '.$revision.' prepared. No case or service status was changed.',
            ]);

            return $document;
        });
    }

    private function parties(CaseModel $case, string $role): array
    {
        $parties = $case->parties->where('active', true)->where('role', $role)->values();
        if ($parties->isEmpty()) {
            return [['full_name' => $case->{$role.'_display_name'}, 'address' => '', 'capacity' => '']];
        }

        return $parties->map(fn ($party) => $party->only(['id', 'full_name', 'address', 'capacity']))->all();
    }
}
