<?php

namespace App\Http\Controllers;

use App\Models\CaseModel;
use App\Models\CaseReferral;
use App\Models\CaseUpdate;
use App\Services\CaseStatusService;
use App\Services\CfaEligibilityService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class CaseReferralController extends Controller
{
    public function store(Request $request, CaseModel $case, CfaEligibilityService $eligibilityService)
    {
        $administrativeReferral = $case->isRejected();
        abort_unless($administrativeReferral ? Gate::allows('referRejectedComplaint', $case) : Auth::user()?->canAccess('manage_cases'), 403);

        if ($case->closed_at || $case->status === 'Closed') {
            return redirect()->route('cases.show', $case)->with('error', 'Closed cases cannot receive referrals.');
        }
        if (! $administrativeReferral && $case->status !== 'Unresolved') {
            return redirect()->route('cases.show', $case)
                ->with('error', 'Referrals can only be recorded for unresolved cases.');
        }
        if (! $administrativeReferral && ! $eligibilityService->review($case)['eligible_for_review']) {
            return redirect()->route('cases.show', $case)
                ->with('error', 'Record the non-settlement outcome and applicable final conciliation proceedings before recording a referral.');
        }

        $validated = $request->validate([
            'receiving_office' => ['required', 'string', 'max:255'],
            'referral_date' => ['required', 'date_format:Y-m-d'],
            'reference_number' => ['nullable', 'string', 'max:255'],
            'remarks' => ['nullable', 'string', 'max:5000'],
        ]);

        $referral = DB::transaction(function () use ($case, $validated): ?CaseReferral {
            $case = CaseModel::query()->lockForUpdate()->findOrFail($case->id);
            if ($case->closed_at || $case->status === 'Closed' || (! $case->isRejected() && $case->status !== 'Unresolved')) {
                throw ValidationException::withMessages([
                    'case_id' => 'The case is no longer eligible for a referral.',
                ]);
            }

            $existingReferral = $case->referrals()
                ->where('receiving_office', $validated['receiving_office'])
                ->whereDate('referral_date', $validated['referral_date'])
                ->where('reference_number', $validated['reference_number'] ?? null)
                ->where('remarks', $validated['remarks'] ?? null)
                ->first();

            if ($existingReferral) {
                return null;
            }

            $referral = $case->referrals()->create([
                ...$validated,
                'status' => 'Pending',
                'recorded_by' => Auth::id(),
            ]);

            CaseUpdate::create([
                'case_id' => $case->id,
                'user_id' => Auth::id(),
                'type' => 'referral',
                'message' => 'Referral recorded for '.$validated['receiving_office'].' on '.$validated['referral_date'].'. Status: Pending.',
            ]);

            return $referral;
        });

        if (! $referral) {
            return redirect()->route('cases.show', $case)
                ->with('info', 'This referral is already recorded; no duplicate was created.');
        }

        return redirect()->route($case->approval_status === CaseModel::ACCEPTED ? 'cases.open' : 'cases.show', $case)
            ->with('success', 'Referral recorded as pending.');
    }

    public function complete(CaseModel $case, CaseReferral $referral, CaseStatusService $statusService)
    {
        abort_unless($case->isRejected() ? Gate::allows('referRejectedComplaint', $case) : Auth::user()?->canAccess('manage_cases'), 403);

        if ($case->closed_at || $case->status === 'Closed') {
            return redirect()->route('cases.show', $case)->with('error', 'Closed cases cannot have referrals updated.');
        }

        if ($referral->status !== 'Pending') {
            return back()->withErrors(['referral' => 'Only pending referrals can be completed.']);
        }

        $completed = DB::transaction(function () use ($case, $referral, $statusService): bool {
            $case = CaseModel::query()->lockForUpdate()->findOrFail($case->id);
            $referral = $case->referrals()->lockForUpdate()->findOrFail($referral->id);
            if ($case->closed_at || $case->status === 'Closed' || $referral->status !== 'Pending') {
                return false;
            }

            $referral->update([
                'status' => 'Completed',
                'completed_by' => Auth::id(),
                'completed_at' => now(),
            ]);

            if (! $case->isRejected() && ! $case->referrals()->where('status', 'Pending')->exists()
                && $statusService->canTransition($case, 'Referred')) {
                $statusService->transition($case, 'Referred', 'Authorized referral marked completed.');
            }

            CaseUpdate::create([
                'case_id' => $case->id,
                'user_id' => Auth::id(),
                'type' => 'referral',
                'message' => 'Referral to '.$referral->receiving_office.' marked completed.',
            ]);

            return true;
        });

        if (! $completed) {
            return back()->withErrors(['referral' => 'Only pending referrals on an open case can be completed.']);
        }

        return ($case->approval_status === CaseModel::ACCEPTED ? redirect()->route('cases.open', $case) : back())
            ->with('success', 'Referral marked completed.');
    }
}
