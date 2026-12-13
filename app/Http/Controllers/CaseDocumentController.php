<?php

namespace App\Http\Controllers;

use App\Models\CaseDocument;
use App\Models\CaseModel;
use App\Services\CaseDocumentDrafts;
use App\Services\CaseDocumentService;
use App\Services\CaseDocumentWording;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Native\Desktop\Dialog;
use Native\Desktop\Facades\System;
use RuntimeException;
use Throwable;

class CaseDocumentController extends Controller
{
    public function draft(Request $request, CaseModel $case, CaseDocumentDrafts $drafts): Response
    {
        Gate::authorize('view', $case);
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys($drafts->types()))],
            'document_language' => ['sometimes', Rule::in(array_keys(config('case_document_templates.languages', [])))],
            'hearing_id' => ['nullable', 'integer'], 'party_id' => ['nullable', 'integer'], 'service_id' => ['nullable', 'integer'],
        ]);
        $defaults = $drafts->instances($case, $data['type']);
        $context = array_intersect_key($data, array_flip(['hearing_id', 'party_id', 'service_id']));
        if ($context === []) {
            $context = $defaults[array_key_last($defaults)];
        }

        return response($drafts->render($case, $data['type'], $context, $data['document_language'] ?? 'en'))
            ->header('Content-Type', 'text/html; charset=UTF-8')
            ->header('Cache-Control', 'no-store, private');
    }

    public function store(Request $request, CaseModel $case, CaseDocumentService $service)
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(CaseDocumentService::TYPES))],
            'prepared_date' => ['required', 'date_format:Y-m-d'],
            'document_language' => ['required', Rule::in(array_keys(config('case_document_templates.languages', [])))],
            'document_language_confirmed' => ['accepted'],
            'settlement_attestor_role' => ['exclude_unless:type,settlement', 'required', Rule::in(['lupon_chairperson', 'pangkat_chairperson'])],
            'settlement_attestor_name' => ['exclude_unless:type,settlement', 'required', 'string', 'max:255'],
            'pangkat_chairperson_name' => ['exclude_unless:type,conciliation_notice', 'required', 'string', 'max:255'],
            'hearing_id' => ['nullable', 'integer'],
            'party_id' => ['nullable', 'integer'],
            'service_id' => ['nullable', 'integer'],
            'return_to_calendar' => ['nullable', 'boolean'],
            'calendar_year' => ['nullable', 'integer'],
            'calendar_month' => ['nullable', 'integer', 'between:1,12'],
            'calendar_date' => ['nullable', 'date_format:Y-m-d'],
            'calendar_search' => ['nullable', 'string', 'max:255'],
            'calendar_filter' => ['nullable', Rule::in(['all', 'upcoming', 'pending', 'overdue', 'resolved', 'unresolved', 'completed'])],
        ]);
        $this->authorizeType($data['type']);
        $document = $service->prepare($case, $data);

        return redirect()->route('cases.documents.show', array_filter([
            $case,
            $document,
            'return_to_calendar' => $data['return_to_calendar'] ?? null,
            'calendar_year' => $data['calendar_year'] ?? null,
            'calendar_month' => $data['calendar_month'] ?? null,
            'calendar_date' => $data['calendar_date'] ?? null,
            'calendar_search' => $data['calendar_search'] ?? null,
            'calendar_filter' => $data['calendar_filter'] ?? null,
        ]));
    }

    public function show(Request $request, CaseModel $case, CaseDocument $document)
    {
        $this->authorizePreview($document->type);
        $this->authorizeRevision($case, $document);
        $events = DB::table('document_events')->where('case_document_id', $document->id)->orderBy('id')->get();
        $services = DB::table('summons_services')->where('case_document_id', $document->id)->orderBy('id')->get();
        $relatedDocuments = $case->documents()->whereIn('type', ['reklamo', 'summons', 'return', 'conciliation_notice'])
            ->latest('id')->get(['id', 'case_id', 'type', 'revision', 'hearing_id', 'party_id', 'snapshot']);
        $canViewDocumentRevisions = Auth::user()?->hasRole('Administrator') ?? false;
        if (! $canViewDocumentRevisions) {
            $relatedDocuments = $relatedDocuments
                ->sortByDesc('revision')
                ->unique(fn (CaseDocument $related): string => $related->revisionSeriesKey())
                ->values();
        }

        $relatedDocuments = $relatedDocuments->reject(fn (CaseDocument $candidate): bool => $candidate->is($document));
        $relatedDocuments = $relatedDocuments->filter(fn (CaseDocument $candidate): bool => match (true) {
            $document->type === 'summons' && $candidate->type === 'return' => ($candidate->snapshot['source_summons_id'] ?? null) === $document->id,
            $document->type === 'return' && $candidate->type === 'summons' => ($document->snapshot['source_summons_id'] ?? null) === $candidate->id,
            default => true,
        });
        $matchingReturns = $relatedDocuments->where('type', 'return');
        $pairedDocument = match ($document->type) {
            'summons' => $matchingReturns->first(fn (CaseDocument $candidate): bool => empty($candidate->snapshot['service'])) ?? $matchingReturns->first(),
            'return' => $relatedDocuments->firstWhere('id', $document->snapshot['source_summons_id'] ?? 0),
            default => null,
        };
        $previewTogether = $pairedDocument && $request->boolean('paired');
        if ($previewTogether) {
            $pairedDocument->refresh();
        }
        $previewHtml = $previewTogether
            ? view('cases.documents.bundle', ['documents' => $document->type === 'summons' ? [$document, $pairedDocument] : [$pairedDocument, $document]])->render()
            : $document->html;

        return view('cases.documents.show', compact('pairedDocument', 'previewTogether', 'previewHtml', 'case', 'document', 'events', 'services', 'relatedDocuments', 'canViewDocumentRevisions'));
    }

    public function event(Request $request, CaseModel $case, CaseDocument $document, CaseDocumentWording $wording)
    {
        $this->authorizeType($document->type);
        $this->authorizeRevision($case, $document);
        $this->assertOpen($case);
        $data = $request->validate([
            'kind' => ['required', 'in:Issued,Received,Signed'],
            'actual_at' => ['required', 'date', 'before_or_equal:now'],
            'details' => ['required', 'string', 'max:5000'],
            'confirmed' => ['required', 'accepted'],
        ]);
        $result = DB::transaction(function () use ($case, $document, $data, $wording): CaseDocument {
            $case = CaseModel::query()->lockForUpdate()->findOrFail($case->id);
            $this->assertOpen($case);
            $document = $case->documents()->lockForUpdate()->findOrFail($document->id);
            $allowed = match ($data['kind']) {
                'Issued' => in_array($document->type, ['summons', 'notice', 'conciliation_notice'], true) && $document->status === 'Prepared',
                'Received' => in_array($document->type, ['notice', 'conciliation_notice'], true) && $document->status === 'Issued',
                'Signed' => in_array($document->type, ['reklamo', 'return', 'settlement'], true) && $document->status === 'Prepared',
            };
            if (! $allowed) {
                throw ValidationException::withMessages(['document' => 'This action is not available at the document’s current stage.']);
            }
            $this->recordEvent($document, $data['kind'], $data);
            $document->update(['status' => $data['kind']]);
            $case->updates()->create(['user_id' => Auth::id(), 'type' => 'document', 'message' => CaseDocumentService::TYPES[$document->type].' revision '.$document->revision.': '.$data['kind'].' explicitly recorded.']);
            if ($data['kind'] === 'Received') {
                $snapshot = [...$document->snapshot, 'receipt' => $data];
                $snapshot['wording'] ??= $wording->resolve($document->type, $snapshot['document_language'] ?? 'en');
                $received = $case->documents()->create([
                    'hearing_id' => $document->hearing_id, 'party_id' => $document->party_id,
                    'type' => $document->type, 'revision' => (int) $case->documents()->where('type', $document->type)->max('revision') + 1,
                    'status' => 'Received', 'snapshot' => $snapshot, 'prepared_by' => Auth::id(),
                    'html' => view('cases.documents.paper', ['s' => $snapshot, 'type' => $document->type])->render(),
                ]);
                $this->recordEvent($received, 'Received', [...$data, 'source_revision' => $document->revision]);

                return $received;
            }

            return $document;
        });

        return ($case->permitsCaseProcessing()
            ? redirect()->route('cases.open', $case) : redirect()->route('cases.documents.show', [$case, $result]))
            ->with('success', 'Document activity recorded.');
    }

    public function service(Request $request, CaseModel $case, CaseDocument $document)
    {
        $this->authorizeType('summons');
        $this->authorizeRevision($case, $document);
        $this->assertOpen($case);
        abort_unless($document->type === 'summons', 422);
        if ($document->status !== 'Issued') {
            throw ValidationException::withMessages(['service' => 'Explicitly confirm summons issuance before recording service attempts.']);
        }
        $data = $request->validate([
            'status' => ['required', 'in:Pending,Unsuccessful,Completed'],
            'attempted_at' => ['nullable', 'required_unless:status,Pending', 'date', 'before_or_equal:now'],
            'method' => ['nullable', 'required_if:status,Completed', Rule::in(array_keys(CaseDocumentService::METHODS))],
            'recipient' => ['nullable', 'required_if:method,dwelling,office', 'string', 'max:255'],
            'officer' => ['nullable', 'required_unless:status,Pending', 'string', 'max:255'],
            'acknowledgment' => ['nullable', 'string', 'max:5000'],
        ]);
        DB::transaction(function () use ($case, $document, $data): void {
            DB::table('summons_services')->insert([
                ...$data, 'case_document_id' => $document->id, 'case_id' => $case->id,
                'hearing_id' => $document->hearing_id, 'party_id' => $document->party_id,
                'recorded_by' => Auth::id(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $case->updates()->create(['user_id' => Auth::id(), 'type' => 'service', 'message' => 'Summons service attempt recorded: '.$data['status'].'. No legal validity was determined.']);
        });

        return ($case->permitsCaseProcessing() ? redirect()->route('cases.open', $case) : back())
            ->with('success', 'Service attempt recorded.');
    }

    public function scan(CaseModel $case, CaseDocument $document, int $event)
    {
        $this->authorizePreview($document->type);
        $this->authorizeRevision($case, $document);
        $record = DB::table('document_events')->where('case_document_id', $document->id)->where('kind', 'Attachment')->find($event);
        abort_unless($record, 404);
        $details = json_decode($record->details, true, flags: JSON_THROW_ON_ERROR);

        return Storage::disk('local')->download($details['path'], $details['name']);
    }

    public function export(Request $request, CaseModel $case, CaseDocument $document)
    {
        $this->authorizeType($document->type);
        $this->authorizeRevision($case, $document);
        $data = $request->validate(['action' => ['required', 'in:print,pdf'], 'include_id' => ['nullable', 'integer', 'not_in:'.$document->id]]);
        if (! config('nativephp.running')) {
            return back()->with('error', 'Use the desktop app for native printing and PDF saving, or use the preview’s browser print dialog.');
        }
        $html = $document->html;
        $exportedDocuments = collect([$document]);
        if (! empty($data['include_id'])) {
            $related = $case->documents()->findOrFail($data['include_id']);
            $this->authorizeType($related->type);
            $this->authorizeRevision($case, $related);
            $pair = [$document, $related];
            if (in_array('return', [$document->type, $related->type], true) && in_array('summons', [$document->type, $related->type], true)) {
                [$summons, $return] = $document->type === 'summons' ? $pair : array_reverse($pair);
                abort_unless(($return->snapshot['source_summons_id'] ?? null) === $summons->id, 422);
                $pair = [$summons, $return];
            }
            $html = view('cases.documents.bundle', ['documents' => $pair])->render();
            $exportedDocuments->push($related);
        }
        $temporary = null;
        try {
            $paper = $document->snapshot['paper'];
            $options = ['printBackground' => true, 'preferCSSPageSize' => true];
            $options['pageSize'] = $paper === 'Folio' ? ['width' => 8.5, 'height' => 13] : $paper;
            $encoded = System::printToPDF($html, $options);
            $pdf = base64_decode($encoded, true);
            if ($pdf === false || ! str_starts_with($pdf, '%PDF-')) {
                throw new RuntimeException('Invalid native PDF response.');
            }
            if ($data['action'] === 'print') {
                $temporary = storage_path('app/document-'.Str::uuid().'.pdf');
                if ($temporary === false || file_put_contents($temporary, $pdf, LOCK_EX) !== strlen($pdf) || ! System::printFile($temporary)) {
                    throw new RuntimeException('Printing failed.');
                }
            } else {
                $filename = $document->type.'-'.preg_replace('/[^A-Za-z0-9._-]/', '-', $document->snapshot['case_number']).'-r'.$document->revision.'.pdf';
                $destination = Dialog::new()->title('Save document as PDF')->defaultPath($filename)->filter('PDF documents', ['pdf'])->save();
                if (! is_string($destination) || $destination === '') {
                    return back()->with('info', 'PDF saving cancelled.');
                }
                $temporary = tempnam(dirname($destination), '.document-');
                if ($temporary === false || file_put_contents($temporary, $pdf, LOCK_EX) !== strlen($pdf) || ! rename($temporary, $destination)) {
                    throw new RuntimeException('Saving failed.');
                }
                $temporary = null;
            }
        } catch (Throwable $exception) {
            report($exception);

            return back()->with('error', 'The document could not be printed or saved. Check the printer or selected folder and try again.');
        } finally {
            if (is_string($temporary) && is_file($temporary)) {
                unlink($temporary);
            }
        }

        $eventKind = $data['action'] === 'print' ? 'Printed' : 'Saved as PDF';
        $eventMessage = $data['action'] === 'print' ? 'printed.' : 'saved as PDF.';

        try {
            DB::transaction(function () use ($case, $document, $exportedDocuments, $eventKind, $eventMessage): void {
                foreach ($exportedDocuments as $exportedDocument) {
                    $this->recordEvent($exportedDocument, $eventKind, [
                        'action' => $eventKind,
                        'revision' => $exportedDocument->revision,
                        'printed_with_document_id' => $exportedDocument->id !== $document->id ? $document->id : null,
                    ]);
                    $case->updates()->create([
                        'user_id' => Auth::id(),
                        'type' => 'document_export',
                        'message' => CaseDocumentService::TYPES[$exportedDocument->type].' revision '.$exportedDocument->revision.' '.$eventMessage,
                    ]);
                }
            });
        } catch (Throwable $exception) {
            report($exception);

            return back()->with('warning', 'The document was '.($data['action'] === 'print' ? 'sent to the printer' : 'saved as PDF').', but the activity record could not be saved.');
        }

        return back()->with('success', 'Document '.($data['action'] === 'print' ? 'printed' : 'saved as PDF').' and recorded in activity. No issuance or case status was changed.');
    }

    private function authorizeType(string $type): void
    {
        $permission = CaseDocumentService::permissionForType($type);
        abort_unless(Auth::user()?->status === 'Active' && Auth::user()?->canAccess($permission), 403);
    }

    private function authorizePreview(string $type): void
    {
        if (! Auth::user()?->canAccess('manage_cases')) {
            $this->authorizeType($type);
        }
    }

    private function authorizeRevision(CaseModel $case, CaseDocument $document): void
    {
        if (Auth::user()?->hasRole('Administrator')) {
            return;
        }

        $latestRevision = $case->documents()
            ->where('type', $document->type)
            ->where('hearing_id', $document->hearing_id)
            ->where('party_id', $document->party_id)
            ->get(['type', 'hearing_id', 'party_id', 'revision', 'snapshot'])
            ->filter(fn (CaseDocument $candidate): bool => $candidate->revisionSeriesKey() === $document->revisionSeriesKey())
            ->max('revision');
        abort_unless((int) $document->revision === (int) $latestRevision, 403);
    }

    private function assertOpen(CaseModel $case): void
    {
        abort_if(! $case->permitsCaseProcessing() || $case->status === 'Closed' || $case->closed_at || $case->archived_at, 422, 'This case is restricted, closed, or archived.');
    }

    private function recordEvent(CaseDocument $document, string $kind, array $details): void
    {
        DB::table('document_events')->insert([
            'case_document_id' => $document->id, 'kind' => $kind,
            'details' => json_encode($details, JSON_THROW_ON_ERROR),
            'recorded_by' => Auth::id(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
