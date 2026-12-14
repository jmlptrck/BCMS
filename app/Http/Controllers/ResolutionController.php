<?php

namespace App\Http\Controllers;

use App\Models\CaseModel;
use App\Models\Resolution;
use App\Services\CaseStatusService;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;
use RuntimeException;

class ResolutionController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', CaseModel::class);
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:255'], 'outcome' => ['nullable', Rule::in(['Resolved', 'Unresolved'])]]);
        $resolutions = Resolution::whereHas('case', fn ($query) => $query->when($filters['search'] ?? null, fn ($query, $search) => $query->where(fn ($query) => $query->where('case_number', 'like', '%'.$search.'%')->orWhere('title', 'like', '%'.$search.'%'))))
            ->when($filters['outcome'] ?? null, fn ($query, $outcome) => $query->where('successful_settlement', $outcome === 'Resolved'))
            ->with(['case.complainant', 'recorder'])->latest()->orderByDesc('id')->paginate(12)->withQueryString();

        return view('resolutions.index', compact('resolutions'));
    }

    public function create(Request $request, CaseStatusService $statusService): View
    {
        if (! Auth::user()?->canAccess('manage_resolutions')) {
            abort(403);
        }

        $caseId = $request->query('case_id');
        $selectedOutcome = in_array($request->query('successful_settlement'), ['0', '1'], true)
            ? $request->query('successful_settlement')
            : '1';
        $candidateCases = CaseModel::query()
            ->whereNull('closed_at')
            ->whereDoesntHave('resolution')
            ->with('complainant')
            ->orderBy('case_number')
            ->get();
        $cases = $candidateCases
            ->filter(fn (CaseModel $case): bool => $statusService->isEligibleForResolution($case))
            ->map(fn (CaseModel $case): array => [
                'case' => $case,
                'can_settle' => $statusService->canRecordResolution($case, true),
                'can_be_unresolved' => $statusService->canRecordResolution($case, false),
                'settlement_message' => $statusService->resolutionIneligibilityMessage($case, true),
                'unresolved_message' => $statusService->resolutionIneligibilityMessage($case, false),
            ])
            ->values();
        $requestedCase = $caseId ? CaseModel::find($caseId) : null;
        $caseUnavailableReason = $requestedCase && ! $statusService->isEligibleForResolution($requestedCase)
            ? $statusService->resolutionIneligibilityMessage($requestedCase, true)
            : null;
        if ($requestedCase?->resolution) {
            $caseUnavailableReason = 'This case already has a resolution. Edit its existing resolution instead.';
        }

        return view('resolutions.create', compact('cases', 'caseId', 'caseUnavailableReason', 'selectedOutcome'));
    }

    public function store(Request $request, CaseStatusService $statusService): RedirectResponse
    {
        if (! Auth::user()?->canAccess('manage_resolutions')) {
            abort(403);
        }

        $validated = $request->validate([
            'case_id' => ['required', 'exists:cases,id', Rule::unique('resolutions', 'case_id')],
            'settlement_agreement' => ['exclude_unless:successful_settlement,1', 'nullable', 'string'],
            'final_resolution' => ['required', 'string'],
            'settlement_date' => ['required', 'date_format:Y-m-d'],
            'successful_settlement' => ['required', 'boolean'],
            'referral_details' => ['exclude_unless:successful_settlement,0', 'nullable', 'string'],
            'unresolved_reason' => ['exclude_unless:successful_settlement,0', 'required', 'string', 'max:5000'],
            'signed_document' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,doc,docx'],
        ], [
            'case_id.unique' => 'This case already has a resolution. Edit its existing resolution instead.',
            'final_resolution.required' => 'Enter the final resolution before saving.',
            'settlement_date.required' => 'Enter a settlement or outcome date.',
            'settlement_date.date_format' => 'Enter a valid settlement or outcome date.',
            'unresolved_reason.required' => 'Enter a reason for the unresolved outcome.',
        ]);

        $case = CaseModel::findOrFail($validated['case_id']);

        $successfulSettlement = $request->boolean('successful_settlement');
        if (! $statusService->canRecordResolution($case, $successfulSettlement)) {
            return back()->withErrors([
                'case_id' => $statusService->resolutionIneligibilityMessage($case, $successfulSettlement),
            ])->withInput();
        }

        if ($successfulSettlement && $case->outcomes()->exists()) {
            return back()->withErrors([
                'successful_settlement' => 'A non-settlement outcome is already recorded for this case.',
            ])->withInput();
        }

        $signedDocumentPath = null;
        if ($request->hasFile('signed_document')) {
            $signedDocumentPath = $request->file('signed_document')->store('resolutions');
            if ($signedDocumentPath === false) {
                throw new RuntimeException('The signed resolution document could not be stored.');
            }
        }

        unset($validated['signed_document']);
        if ($signedDocumentPath !== null) {
            $validated['signed_document_path'] = $signedDocumentPath;
        }
        $validated['recorded_by'] = Auth::id();

        try {
            $resolution = DB::transaction(function () use ($case, $successfulSettlement, $statusService, $validated): Resolution {
                $currentCase = CaseModel::query()->lockForUpdate()->findOrFail($case->id);

                if (! $statusService->canRecordResolution($currentCase, $successfulSettlement)) {
                    throw ValidationException::withMessages([
                        'case_id' => $statusService->resolutionIneligibilityMessage($currentCase, $successfulSettlement),
                    ]);
                }

                if ($successfulSettlement && $currentCase->outcomes()->exists()) {
                    throw ValidationException::withMessages([
                        'successful_settlement' => 'A non-settlement outcome is already recorded for this case.',
                    ]);
                }

                $resolution = Resolution::create($validated);

                if ($successfulSettlement) {
                    $statusService->transition($currentCase, 'Settled', 'Settlement outcome recorded.');

                    $currentCase->updates()->create([
                        'user_id' => Auth::id(),
                        'type' => 'resolution',
                        'message' => 'Settlement outcome recorded for '.$validated['settlement_date'].'.',
                    ]);

                    return $resolution;
                }

                if (! in_array($currentCase->status, ['Unresolved', 'Referred'], true)) {
                    $statusService->transition($currentCase, 'Unresolved', 'Non-settlement reason: '.$validated['unresolved_reason']);
                } elseif ($currentCase->case_outcome !== 'Unresolved') {
                    $currentCase->update(['case_outcome' => 'Unresolved']);
                }

                $outcome = $currentCase->outcomes()->first();

                if ($outcome) {
                    $outcome->update([
                        'reason' => $validated['unresolved_reason'],
                        'outcome_date' => $validated['settlement_date'],
                    ]);
                } else {
                    $currentCase->outcomes()->create([
                        'reason' => $validated['unresolved_reason'],
                        'outcome_date' => $validated['settlement_date'],
                        'recorded_by' => Auth::id(),
                    ]);
                }

                $currentCase->updates()->create([
                    'user_id' => Auth::id(),
                    'type' => 'resolution',
                    'message' => 'Non-settlement resolution recorded for '.$validated['settlement_date'].': '.$validated['unresolved_reason'],
                ]);

                return $resolution;
            });
        } catch (QueryException $exception) {
            if (! str_contains($exception->getMessage(), 'UNIQUE constraint failed: resolutions.case_id')) {
                throw $exception;
            }

            if ($signedDocumentPath !== null) {
                Storage::delete($signedDocumentPath);
            }

            return back()->withErrors([
                'case_id' => 'This case already has a resolution. Edit its existing resolution instead.',
            ])->withInput();
        } catch (ValidationException $exception) {
            if ($signedDocumentPath !== null) {
                Storage::delete($signedDocumentPath);
            }

            throw $exception;
        } catch (InvalidArgumentException $exception) {
            if ($signedDocumentPath !== null) {
                Storage::delete($signedDocumentPath);
            }

            return back()->withErrors(['case_id' => $exception->getMessage()])->withInput();
        }

        return ($case->permitsCaseProcessing()
            ? redirect()->route('cases.open', $case) : redirect()->route('resolutions.index'))
            ->with('success', 'Resolution recorded successfully.');
    }

    public function edit(Resolution $resolution): View
    {
        if (! Auth::user()?->canAccess('manage_resolutions')) {
            abort(403);
        }

        $resolution->load('case.complainant');
        if (! $resolution->case) {
            abort(404);
        }
        if ($resolution->case->closed_at || $resolution->case->status === 'Closed') {
            return redirect()->route('cases.show', $resolution->case)
                ->with('error', 'Closed cases cannot receive resolution updates.');
        }

        return view('resolutions.edit', compact('resolution'));
    }

    public function update(Request $request, Resolution $resolution, CaseStatusService $statusService): RedirectResponse
    {
        if (! Auth::user()?->canAccess('manage_resolutions')) {
            abort(403);
        }

        $case = $resolution->case()->firstOrFail();
        if ($case->closed_at || $case->status === 'Closed') {
            return redirect()->route('cases.show', $case)
                ->with('error', 'Closed cases cannot receive resolution updates.');
        }

        $validated = $request->validate([
            'settlement_agreement' => ['exclude_unless:successful_settlement,1', 'nullable', 'string'],
            'final_resolution' => ['required', 'string'],
            'settlement_date' => ['required', 'date_format:Y-m-d'],
            'successful_settlement' => ['required', 'boolean'],
            'referral_details' => ['exclude_unless:successful_settlement,0', 'nullable', 'string'],
            'unresolved_reason' => ['exclude_unless:successful_settlement,0', 'required', 'string', 'max:5000'],
            'signed_document' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,doc,docx'],
        ], [
            'final_resolution.required' => 'Enter the final resolution before saving.',
            'settlement_date.required' => 'Enter a settlement or outcome date.',
            'settlement_date.date_format' => 'Enter a valid settlement or outcome date.',
            'unresolved_reason.required' => 'Enter a reason for the unresolved outcome.',
        ]);

        $successfulSettlement = $request->boolean('successful_settlement');

        if ($successfulSettlement !== $resolution->successful_settlement) {
            return back()->withErrors([
                'successful_settlement' => 'The outcome type cannot be changed after it has been recorded.',
            ])->withInput();
        }

        $canUpdateCaseStatus = $case->status === 'Archived'
            || $statusService->canRecordResolution($case, $successfulSettlement);

        if (! $canUpdateCaseStatus) {
            return back()->withErrors([
                'case_id' => $statusService->resolutionIneligibilityMessage($case, $successfulSettlement),
            ])->withInput();
        }

        $previousDocumentPath = $resolution->signed_document_path;
        $signedDocumentPath = null;
        if ($request->hasFile('signed_document')) {
            $signedDocumentPath = $request->file('signed_document')->store('resolutions');
            if ($signedDocumentPath === false) {
                throw new RuntimeException('The signed resolution document could not be stored.');
            }
        }

        unset($validated['signed_document']);
        if ($signedDocumentPath !== null) {
            $validated['signed_document_path'] = $signedDocumentPath;
        }

        try {
            $updated = DB::transaction(function () use ($resolution, $validated, $successfulSettlement, $statusService): bool {
                $currentResolution = Resolution::query()->findOrFail($resolution->id);
                $currentCase = CaseModel::query()
                    ->lockForUpdate()
                    ->findOrFail($currentResolution->case_id);

                if ($currentResolution->successful_settlement !== $successfulSettlement) {
                    throw ValidationException::withMessages([
                        'successful_settlement' => 'The outcome type cannot be changed after it has been recorded.',
                    ]);
                }
                if ($currentCase->closed_at || $currentCase->status === 'Closed') {
                    throw ValidationException::withMessages([
                        'final_resolution' => 'Closed cases cannot receive resolution updates.',
                    ]);
                }

                $canUpdateStatus = $currentCase->status === 'Archived'
                    || $statusService->canRecordResolution($currentCase, $successfulSettlement);
                if (! $canUpdateStatus) {
                    throw ValidationException::withMessages([
                        'final_resolution' => $statusService->resolutionIneligibilityMessage($currentCase, $successfulSettlement),
                    ]);
                }

                $currentResolution->fill($validated);
                $outcome = $successfulSettlement ? null : $currentCase->outcomes()->first();
                $outcomeNeedsUpdate = ! $successfulSettlement && (
                    ! $outcome
                    || $outcome->reason !== $validated['unresolved_reason']
                    || $outcome->outcome_date?->toDateString() !== $validated['settlement_date']
                );
                $targetStatus = $successfulSettlement ? 'Settled' : 'Unresolved';
                $targetOutcome = $targetStatus;
                $preserveReferredStatus = $currentCase->status === 'Referred' && ! $successfulSettlement;
                $caseNeedsUpdate = ($currentCase->status !== 'Archived'
                    && ! $preserveReferredStatus
                    && $currentCase->status !== $targetStatus)
                    || $currentCase->case_outcome !== $targetOutcome;

                if (! $currentResolution->isDirty() && ! $outcomeNeedsUpdate && ! $caseNeedsUpdate) {
                    return false;
                }

                $currentResolution->save();

                if ($successfulSettlement) {
                    if ($currentCase->status !== 'Settled' && $currentCase->status !== 'Archived') {
                        $statusService->transition($currentCase, 'Settled', 'Resolution updated.');
                    } elseif ($currentCase->case_outcome !== 'Settled') {
                        $currentCase->update(['case_outcome' => 'Settled']);
                    }
                } else {
                    if (! in_array($currentCase->status, ['Unresolved', 'Referred', 'Archived'], true)) {
                        $statusService->transition($currentCase, 'Unresolved', 'Resolution updated.');
                    } elseif ($currentCase->case_outcome !== 'Unresolved') {
                        $currentCase->update(['case_outcome' => 'Unresolved']);
                    }

                    if ($outcome) {
                        $outcome->update([
                            'reason' => $validated['unresolved_reason'],
                            'outcome_date' => $validated['settlement_date'],
                        ]);
                    } else {
                        $currentCase->outcomes()->create([
                            'reason' => $validated['unresolved_reason'],
                            'outcome_date' => $validated['settlement_date'],
                            'recorded_by' => Auth::id(),
                        ]);
                    }
                }

                $currentCase->updates()->create([
                    'user_id' => Auth::id(),
                    'type' => 'resolution',
                    'message' => 'Resolution details updated.',
                ]);

                return true;
            });
        } catch (InvalidArgumentException $exception) {
            if ($signedDocumentPath !== null) {
                Storage::delete($signedDocumentPath);
            }

            return back()->withErrors(['case_id' => $exception->getMessage()])->withInput();
        } catch (ValidationException $exception) {
            if ($signedDocumentPath !== null) {
                Storage::delete($signedDocumentPath);
            }

            throw $exception;
        }

        if ($updated && $signedDocumentPath !== null && $previousDocumentPath !== null) {
            Storage::delete($previousDocumentPath);
        }

        return ($case->permitsCaseProcessing()
            ? redirect()->route('cases.open', $case) : redirect()->route('resolutions.show', $resolution))
            ->with('success', $updated ? 'Resolution updated successfully.' : 'No resolution changes were needed.');
    }

    public function show(Resolution $resolution): View
    {
        $resolution->load(['case.complainant', 'case.respondents', 'recorder']);

        return view('resolutions.show', compact('resolution'));
    }
}
