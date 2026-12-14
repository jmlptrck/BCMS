<?php

namespace App\Http\Controllers;

use App\Models\CaseModel;
use App\Services\OfficialBookOfCases;
use App\Services\OfficialBookSpreadsheet;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Native\Desktop\Facades\System;
use Symfony\Component\HttpFoundation\Response;

class OfficialBookController extends Controller
{
    public function index(Request $request, OfficialBookOfCases $book): View
    {
        Gate::authorize('viewAny', CaseModel::class);
        $filters = $this->filters($request);
        $records = $book->records($filters);
        $pageValue = $request->query('page');
        $page = min(max(1, is_scalar($pageValue) ? (filter_var($pageValue, FILTER_VALIDATE_INT) ?: 1) : 1), max(1, (int) ceil($records->count() / 10)));
        $entries = new LengthAwarePaginator($records->forPage($page, 10)->values(), $records->count(), 10, $page, ['path' => $request->url(), 'query' => $filters, 'fragment' => 'register']);
        $summary = ['Matching cases' => $records->count(), 'Resolved' => $records->where('outcome', 'Resolved')->count(), 'Unresolved' => $records->where('outcome', 'Unresolved')->count(), 'Pending' => $records->where('outcome', 'Pending')->count()];

        return view('official-book.index', compact('entries', 'filters', 'summary'));
    }

    public function show(Request $request, CaseModel $registerCase, OfficialBookOfCases $book): View
    {
        Gate::authorize('view', $registerCase);

        $pageValue = $request->query('page');
        $registerUrl = route('official-book.index', [...$this->filters($request), 'page' => is_scalar($pageValue) ? max(1, (int) $pageValue) : 1]);

        return view('official-book.show', ['case' => $registerCase, 'entry' => $book->entry($registerCase), 'registerUrl' => $registerUrl]);
    }

    public function update(Request $request, CaseModel $registerCase): RedirectResponse
    {
        abort_unless($request->user()?->canAccess('manage_cases'), 403);
        Gate::authorize('view', $registerCase);
        $data = $request->validate([
            'receipt' => ['nullable', 'string', 'max:100'], 'nature' => ['nullable', Rule::in(['Criminal', 'Civil', 'Others'])],
            'remarks' => ['nullable', 'string', 'max:5000'], 'hearings' => ['nullable', 'array', 'max:500'], 'hearings.*' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'final_hearing_id' => ['nullable', 'integer'], 'actions' => ['nullable', 'array:'.implode(',', OfficialBookOfCases::MANUAL_ACTIONS)], 'actions.*' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'execution' => ['nullable', 'array:method,motion_filed,motion_hearing,execution_notice,compliance'], 'execution.method' => ['nullable', Rule::in(['Voluntary', 'By the Lupon'])],
            'execution.motion_filed' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'], 'execution.motion_hearing' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'execution.execution_notice' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'], 'execution.compliance' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'confirmed' => ['required', 'accepted'],
        ]);
        unset($data['confirmed']);
        DB::transaction(function () use ($registerCase, $data, $request): void {
            $case = CaseModel::query()->lockForUpdate()->findOrFail($registerCase->id);
            $ids = $case->mediationSessions()->where('status', 'Completed')->pluck('id')->all();
            foreach (array_filter($data['hearings'] ?? []) as $id => $date) {
                if (! ctype_digit((string) $id) || ! in_array((int) $id, $ids, true)) {
                    throw ValidationException::withMessages(['hearings' => 'Actual dates may only be recorded for this case’s completed hearings.']);
                }
            }
            if (! empty($data['final_hearing_id']) && (empty($data['hearings'][$data['final_hearing_id']]) || ! in_array((int) $data['final_hearing_id'], $ids, true))) {
                throw ValidationException::withMessages(['final_hearing_id' => 'Select a completed hearing with a confirmed actual date.']);
            }
            $before = $case->official_register ?? [];
            $metadata = array_replace($before, $data);
            $execution = array_filter($metadata['execution'] ?? []);
            $previousDate = null;
            foreach (['motion_filed', 'motion_hearing', 'execution_notice'] as $field) {
                if (! empty($execution[$field])) {
                    if ($previousDate && $execution[$field] < $previousDate) {
                        throw ValidationException::withMessages(['execution.'.$field => 'Execution proceeding dates must follow their recorded chronological order.']);
                    }
                    $previousDate = $execution[$field];
                }
            }
            if ($before !== $metadata) {
                $case->update(['official_register' => $metadata]);
                $case->updates()->create(['user_id' => $request->user()->id, 'type' => 'case', 'message' => 'Official Book of Cases information corrected: '.implode(', ', array_keys($data)).'.']);
                DB::table('maintenance_activities')->insert(['user_id' => $request->user()->id, 'event' => 'Official Book corrected', 'description' => 'Official Book corrected for '.$case->case_number.'; see case history.', 'created_at' => now()]);
            }
        });

        return back()->with('success', 'Official Book of Cases information saved.');
    }

    public function export(Request $request, OfficialBookOfCases $book, OfficialBookSpreadsheet $spreadsheet): Response
    {
        Gate::authorize('viewAny', CaseModel::class);
        $filters = $this->filters($request);
        $format = $request->validate(['format' => ['required', Rule::in(['print', 'xlsx', 'pdf'])]])['format'];
        $entries = $book->records($filters);
        if ($format === 'xlsx') {
            return response($spreadsheet->contents($entries->all(), $filters), 200, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'Content-Disposition' => 'attachment; filename="official-book-of-cases.xlsx"', 'Cache-Control' => 'private, no-store']);
        }
        $html = view('official-book.print', compact('entries', 'filters'))->render();
        if ($format === 'pdf' && config('nativephp.running')) {
            try {
                $pdf = base64_decode(System::printToPDF($html, ['landscape' => true, 'printBackground' => true, 'preferCSSPageSize' => true]), true);
            } catch (\Throwable $exception) {
                report($exception);

                return response('PDF generation is unavailable. Open Print register and choose Save as PDF.', 503)->header('Cache-Control', 'private, no-store');
            }
            abort_unless(is_string($pdf) && str_starts_with($pdf, '%PDF-'), 503, 'PDF generation failed. Please try printing the register.');

            return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="official-book-of-cases.pdf"', 'Cache-Control' => 'private, no-store']);
        }

        return response($html)->header('Cache-Control', 'private, no-store');
    }

    /** @return array<string, mixed> */
    private function filters(Request $request): array
    {
        return $request->validate(['search' => ['nullable', 'string', 'max:255'], 'year' => ['nullable', 'integer', 'between:1900,2200'], 'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', ...($request->filled('from') ? ['after_or_equal:from'] : [])], 'nature' => ['nullable', Rule::in(['Criminal', 'Civil', 'Others'])], 'action' => ['nullable', Rule::in(OfficialBookOfCases::ACTIONS)], 'outcome' => ['nullable', Rule::in(['Resolved', 'Unresolved', 'Pending'])], 'section' => ['nullable', Rule::in(['Case Information', 'Hearings and Actions', 'Execution', 'Complete Register'])]]);
    }
}
