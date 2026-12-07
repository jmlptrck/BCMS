<?php

namespace App\Http\Controllers;

use App\Models\AnnualCasePresentation;
use App\Services\BuildAnnualCasePresentation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AnnualCasePresentationController extends Controller
{
    public function index(): View
    {
        $presentations = AnnualCasePresentation::query()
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
        ]);

        $year = (int) $data['assessment_year'];
        $presentation = DB::transaction(fn (): AnnualCasePresentation => AnnualCasePresentation::query()->create([
            'assessment_year' => $year,
            'title' => filled($data['title'] ?? null) ? $data['title'] : 'LTIA Annual Case Presentation — '.$year,
            'performance_highlights' => $data['performance_highlights'] ?? null,
            'snapshot' => $builder->forYear($year),
            'prepared_by' => $request->user()->id,
        ]));

        return redirect()->route('annual-presentations.show', $presentation)
            ->with('success', 'The annual presentation packet has been saved. Its case records are a snapshot from the time it was created.');
    }

    public function show(AnnualCasePresentation $presentation): View
    {
        $presentation->load('preparer');

        return view('annual-presentations.show', compact('presentation'));
    }
}
