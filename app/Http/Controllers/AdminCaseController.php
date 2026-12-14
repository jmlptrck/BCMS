<?php

namespace App\Http\Controllers;

use App\Models\CaseCategory;
use App\Models\CaseModel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AdminCaseController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('manageRecords', CaseModel::class);
        $data = $request->validate(['tab' => ['sometimes', Rule::in(['active', 'deleted'])], 'search' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', Rule::in(array_keys(config('barangay.statuses')))], 'category_id' => ['nullable', 'integer', 'exists:case_categories,id']]);
        $tab = $data['tab'] ?? 'active';
        $query = $tab === 'deleted' ? CaseModel::onlyTrashed() : CaseModel::query();
        $query->with(['category', 'updates' => fn ($query) => $query->where('type', 'case_deleted')->with('user')->latest('id')]);
        if (filled($data['search'] ?? null)) {
            $term = '%'.trim($data['search']).'%';
            $query->where(fn ($query) => $query->where('case_number', 'like', $term)->orWhere('title', 'like', $term)
                ->orWhere('complainant_name', 'like', $term)->orWhere('respondent_name', 'like', $term)
                ->orWhereHas('parties', fn ($query) => $query->where('full_name', 'like', $term))
                ->orWhereHas('complainant', fn ($query) => $query->where('full_name', 'like', $term))
                ->orWhereHas('respondents', fn ($query) => $query->where('full_name', 'like', $term))
                ->orWhereHas('category', fn ($query) => $query->where('name', 'like', $term)));
        }
        $query->when(filled($data['status'] ?? null), fn ($query) => $query->where('status', $data['status']))
            ->when(filled($data['category_id'] ?? null), fn ($query) => $query->where('category_id', $data['category_id']));
        $page = filter_var($request->query('page', 1), FILTER_VALIDATE_INT) ?: 1;
        $page = min(max(1, $page), max(1, (int) ceil((clone $query)->count() / 10)));
        $cases = $query->orderByDesc($tab === 'deleted' ? 'deleted_at' : 'created_at')->orderByDesc('id')->paginate(10, ['*'], 'page', $page)->withQueryString();
        $counts = ['active' => CaseModel::count(), 'deleted' => CaseModel::onlyTrashed()->count()];
        $categories = CaseCategory::orderBy('name')->get();

        return view('cases.manage', compact('cases', 'counts', 'categories', 'tab'));
    }

    public function destroy(Request $request, CaseModel $managedCase): RedirectResponse
    {
        Gate::authorize('delete', $managedCase);
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000', 'regex:/\S/u']]);
        DB::transaction(function () use ($managedCase, $request, $data): void {
            $case = CaseModel::withTrashed()->lockForUpdate()->findOrFail($managedCase->id);
            abort_if($case->trashed(), 409, 'This case has already been deleted.');
            $case->updates()->create(['user_id' => $request->user()->id, 'type' => 'case_deleted', 'message' => json_encode([
                'actor_id' => $request->user()->id, 'actor_name' => $request->user()->name, 'case_id' => $case->id, 'case_number' => $case->case_number, 'previous_status' => $case->status, 'reason' => trim($data['reason']),
            ], JSON_THROW_ON_ERROR)]);
            $case->delete();
        }, attempts: 3);

        return $this->backToManagement($request)->with('success', 'Case moved to Recently Deleted. Its records and documents were preserved.');
    }

    public function restore(Request $request, CaseModel $managedCase): RedirectResponse
    {
        Gate::authorize('restore', $managedCase);
        DB::transaction(function () use ($managedCase, $request): void {
            $case = CaseModel::withTrashed()->lockForUpdate()->findOrFail($managedCase->id);
            abort_unless($case->trashed(), 409, 'This case is already active.');
            $deletion = $case->updates()->where('type', 'case_deleted')->latest('id')->first();
            $case->restore();
            $case->updates()->create(['user_id' => $request->user()->id, 'type' => 'case_restored', 'message' => json_encode([
                'actor_id' => $request->user()->id, 'actor_name' => $request->user()->name, 'case_id' => $case->id, 'case_number' => $case->case_number, 'previous_status' => $case->status, 'deletion_audit_id' => $deletion?->id,
                'reason' => json_decode($deletion?->message ?? '{}', true)['reason'] ?? null,
            ], JSON_THROW_ON_ERROR)]);
        }, attempts: 3);

        return $this->backToManagement($request)->with('success', 'Case restored with its original reference, status, and related records.');
    }

    private function backToManagement(Request $request): RedirectResponse
    {
        return redirect()->route('admin.cases.index', $request->only(['tab', 'search', 'status', 'category_id', 'page']));
    }
}
