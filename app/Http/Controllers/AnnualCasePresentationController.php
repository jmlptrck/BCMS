<?php

namespace App\Http\Controllers;

use App\Models\AnnualCasePresentation;
use App\Services\AnnualPacketDocuments;
use App\Services\BuildAnnualCasePresentation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AnnualCasePresentationController extends Controller
{
    public function index(): View
    {
        $presentations = AnnualCasePresentation::query()
            ->select(['id', 'assessment_year', 'title', 'prepared_by', 'created_at', 'snapshot->summary->total_cases as total_cases'])
            ->with('preparer')
            ->orderByDesc('assessment_year')
            ->orderByDesc('id')
            ->get();

        return view('annual-presentations.index', [
            'presentations' => $presentations,
            'currentYear' => now()->year,
        ]);
    }

    public function store(Request $request, BuildAnnualCasePresentation $builder): RedirectResponse
    {
        $data = $request->validate([
            'assessment_year' => ['required', 'integer', 'min:2000', 'max:'.now()->year],
            'title' => ['nullable', 'string', 'max:160'],
            'performance_highlights' => ['nullable', 'string', 'max:10000'],
            'include_official_book' => ['sometimes', 'boolean'],
        ]);

        $year = (int) $data['assessment_year'];
        $presentation = DB::transaction(fn (): AnnualCasePresentation => AnnualCasePresentation::query()->create([
            'assessment_year' => $year,
            'title' => filled($data['title'] ?? null) ? $data['title'] : 'LTIA Annual Case Presentation — '.$year,
            'performance_highlights' => $data['performance_highlights'] ?? null,
            'snapshot' => $builder->forYear($year, $request->boolean('include_official_book')),
            'prepared_by' => $request->user()->id,
        ]));

        return redirect()->route('annual-presentations.show', $presentation)
            ->with('success', 'The annual presentation packet has been saved. Its case records are a snapshot from the time it was created.');
    }

    public function document(Request $request, AnnualCasePresentation $presentation, int $caseIndex, int $documentIndex, AnnualPacketDocuments $documents): Response
    {
        $data = $request->validate(['document_language' => ['sometimes', Rule::in(['en', 'ceb'])]]);
        $packet = $presentation->snapshot;
        $case = $packet['cases'][$caseIndex] ?? null;
        abort_unless(is_array($case), 404);
        $catalog = $documents->catalog($case);
        abort_unless(isset($catalog[$documentIndex]), 404);

        return response($documents->preview($case, $packet, $catalog[$documentIndex], $data['document_language'] ?? 'en'))
            ->header('Content-Type', 'text/html; charset=UTF-8')->header('Cache-Control', 'no-store, private');
    }

    public function show(Request $request, AnnualCasePresentation $presentation): View
    {
        $presentation->load('preparer');

        $snapshot = $presentation->snapshot;
        $cases = $snapshot['cases'] ?? [];
        $printPacket = $request->boolean('print');
        $perPage = 5;
        $requestedPage = $request->query('page', 1);
        $validatedPage = filter_var($requestedPage, FILTER_VALIDATE_INT);
        $page = is_int($validatedPage) && $validatedPage > 0 ? $validatedPage : 1;
        $lastPage = max(1, (int) ceil(count($cases) / $perPage));
        $page = min($page, $lastPage);
        $offset = $printPacket ? 0 : ($page - 1) * $perPage;
        $visibleCases = $printPacket ? $cases : array_slice($cases, $offset, $perPage);
        $query = $request->query();
        unset($query['page']);
        $caseCount = count($cases);
        $requestedPosition = filter_var($request->query('case_position', 1), FILTER_VALIDATE_INT);
        $casePosition = $caseCount === 0 ? 0 : min(max(1, is_int($requestedPosition) ? $requestedPosition : 1), $caseCount);
        if ($casePosition > 0) {
            $query['case_position'] = $casePosition;
        } else {
            unset($query['case_position']);
        }
        $pages = (new LengthAwarePaginator($visibleCases, count($cases), $perPage, $page, ['path' => $request->url(), 'query' => $query]))
            ->fragment('case-register');
        $detailCases = $printPacket ? $cases : ($caseCount > 0 ? [$cases[$casePosition - 1]] : []);

        return view('annual-presentations.show', compact('presentation', 'snapshot', 'visibleCases', 'detailCases', 'offset', 'pages', 'printPacket', 'casePosition', 'caseCount'));
    }
}
