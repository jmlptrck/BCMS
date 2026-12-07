<?php

namespace App\Http\Controllers;

use App\Models\CaseModel;
use App\Models\CaseUpdate;
use App\Services\ComplaintApproval;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CaseAuthenticationController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->canViewCaseAuthenticationQueue(), 403);

        $state = $request->query('state') === 'returned' ? 'returned' : 'pending';
        $cases = CaseModel::query()
            ->where(fn (Builder $query) => $query->whereNull('approval_status')->orWhere('approval_status', CaseModel::ACCEPTED))
            ->whereHas('latestReviewableUpdate', function (Builder $update) use ($state): void {
                if ($state === 'returned') {
                    $update->whereHas('authenticationDecision', fn (Builder $decision) => $decision->where('type', CaseUpdate::AUTHENTICATION_RETURNED));

                    return;
                }

                $update->doesntHave('authenticationDecision');
            })
            ->with(['category:id,name', 'latestReviewableUpdate.user:id,name', 'latestReviewableUpdate.authenticationDecision.user:id,name'])
            ->orderByDesc('id')
            ->paginate(5)
            ->withQueryString();

        return view('cases.authentication', compact('cases', 'state'));
    }

    public function store(Request $request, CaseModel $case): RedirectResponse
    {
        $captain = $request->user();
        abort_unless($captain->canAuthenticateCases(), 403);
        abort_unless($case->permitsCaseProcessing(), 403);

        $validated = $request->validate([
            'update_id' => ['required', 'integer', 'min:1'],
            'decision' => ['required', Rule::in(['authenticate', 'return'])],
            'reason' => ['required_if:decision,return', 'nullable', 'string', 'max:2000'],
        ]);

        $returnForCorrection = $validated['decision'] === 'return';

        DB::transaction(function () use ($case, $captain, $validated, $returnForCorrection): void {
            $case = CaseModel::query()->lockForUpdate()->findOrFail($case->id);
            $reviewableUpdate = $case->latestReviewableUpdate()->with('authenticationDecision')->first();

            if (! $reviewableUpdate || $reviewableUpdate->id !== (int) $validated['update_id'] || $reviewableUpdate->authenticationDecision) {
                throw ValidationException::withMessages(['authentication' => 'This case has changed or has already been reviewed. Check the current record before deciding.']);
            }

            $lastAuthenticatedUpdate = $case->updates()
                ->whereIn('type', [CaseUpdate::AUTHENTICATED, CaseUpdate::COMPLAINT_ACCEPTED])
                ->max('reviewed_through_update_id') ?? 0;

            $enteredByCaptain = $case->updates()
                ->where('requires_captain_review', true)
                ->where('id', '>', $lastAuthenticatedUpdate)
                ->where('id', '<=', $reviewableUpdate->id)
                ->where('user_id', $captain->id)
                ->exists();

            if ($enteredByCaptain) {
                throw ValidationException::withMessages(['authentication' => 'A different Captain account must review changes you entered.']);
            }

            $decision = $case->updates()->make([
                'user_id' => $captain->id,
                'type' => $returnForCorrection ? CaseUpdate::AUTHENTICATION_RETURNED : CaseUpdate::AUTHENTICATED,
                'message' => $returnForCorrection
                    ? 'Returned for correction: '.$validated['reason']
                    : 'Case changes authenticated by the Barangay Captain.',
            ]);
            $decision->reviewed_through_update_id = $reviewableUpdate->id;
            $decision->save();
        }, attempts: 3);

        return redirect()->to(route('cases.show', $case).'#case-authentication')
            ->with('success', $returnForCorrection ? 'Case returned for correction.' : 'Case changes authenticated.');
    }

    public function decideComplaint(Request $request, CaseModel $case, ComplaintApproval $approval): RedirectResponse
    {
        Gate::authorize('decideComplaint', $case);

        $review = $request->validate([
            'decision' => ['required', Rule::in(['accept', 'reject'])],
            'confirmed' => ['accepted'],
            'remarks' => ['nullable', 'string', 'max:2000'],
            'rejection_reason' => ['required_if:decision,reject', 'nullable', 'string', 'max:2000'],
            'recommended_action' => ['nullable', 'string', 'max:2000'],
        ]);
        $approval->decide($case, $request->user(), $review);

        return redirect()->route('cases.open', $case)->with('success', $review['decision'] === 'accept'
            ? 'Complaint accepted. The registering user can now schedule mediation.'
            : 'Complaint rejected. The decision has been recorded.');
    }

    public function correctClosedCase(Request $request, CaseModel $case): RedirectResponse
    {
        abort_unless($request->user()->canAccess('manage_cases'), 403);

        $validated = $request->validate([
            'update_id' => ['required', 'integer', 'min:1'],
            'correction' => ['required', 'string', 'max:2000'],
        ]);

        DB::transaction(function () use ($case, $request, $validated): void {
            $case = CaseModel::query()->lockForUpdate()->findOrFail($case->id);
            $update = $case->latestReviewableUpdate()->with('authenticationDecision')->first();

            if ((! $case->closed_at && $case->status !== 'Closed')
                || $update?->id !== (int) $validated['update_id']
                || $update->authenticationDecision?->type !== CaseUpdate::AUTHENTICATION_RETURNED) {
                throw ValidationException::withMessages(['authentication' => 'This correction is available when the Captain returns a closed case. Check the current record before submitting.']);
            }

            $case->updates()->create([
                'user_id' => $request->user()->id,
                'type' => CaseUpdate::CLOSED_CASE_CORRECTION,
                'message' => $validated['correction'],
            ]);
        }, attempts: 3);

        return redirect()->to(route('cases.show', $case).'#case-authentication')
            ->with('success', 'Correction note submitted for authentication.');
    }
}
