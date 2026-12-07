<?php

namespace App\Http\Controllers;

use App\Models\CaseAssessment;
use App\Models\CaseCategory;
use App\Models\CaseModel;
use App\Models\CaseUpdate;
use App\Models\Label;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\CaseClosureReadinessService;
use App\Services\CaseStatusService;
use App\Services\CaseWorkflowNavigation;
use App\Services\CfaEligibilityService;
use App\Services\ComplaintApproval;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class CaseController extends Controller
{
    public function index(Request $request)
    {
        Gate::authorize('viewAny', CaseModel::class);
        // The page opens on Active Cases. A direct search without a selected tab searches the full register,
        // while the page's own search form always carries the selected scope forward.
        $captain = $request->user()->canAuthenticateCases();
        $scope = $request->has('scope') ? $request->input('scope') : ($request->filled('search') ? 'all' : ($captain ? 'pending-review' : 'active'));
        $query = CaseModel::with(['complainant', 'category', 'respondents', 'resolution', 'labels', 'mediationSessions' => fn ($q) => $q->whereNotIn('status', ['Completed', 'Cancelled'])->orderBy('scheduled_at')])
            ->when($scope !== 'all', fn ($q) => $q->whereNull('deleted_at'));

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('case_number', 'like', "%{$search}%")
                    ->orWhere('title', 'like', "%{$search}%")
                    ->orWhere('complainant_name', 'like', "%{$search}%")
                    ->orWhere('respondent_name', 'like', "%{$search}%")
                    ->orWhereHas('complainant', fn ($sub) => $sub->where('full_name', 'like', "%{$search}%"))
                    ->orWhereHas('respondents', fn ($sub) => $sub->where('full_name', 'like', "%{$search}%"));
            });
        }

        if ($scope === 'active') {
            $query->whereNull('archived_at')->whereNull('closed_at')->where('status', '!=', 'Closed')
                ->where(fn ($approval) => $approval->whereNull('approval_status')->orWhere('approval_status', '!=', CaseModel::REJECTED));
        } elseif (in_array($scope, ['resolved', 'completed'], true)) {
            $query->whereNull('archived_at')->where(fn ($q) => $q->whereNotNull('closed_at')->orWhere('status', 'Closed'));
        } elseif ($scope === 'archived') {
            $query->whereNotNull('archived_at');
        } elseif ($scope === 'pending-review') {
            $query->where('approval_status', CaseModel::PENDING_APPROVAL);
        } elseif ($scope === 'rejected') {
            $query->where('approval_status', CaseModel::REJECTED);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('category_id')) {
            $query->where('category_id', $request->category_id);
        }

        if ($request->filled('label_id')) {
            $query->whereHas('labels', fn ($q) => $q->whereKey($request->integer('label_id')));
        }

        if ($request->filled('from_date')) {
            $query->whereDate('complaint_date', '>=', $request->from_date);
        }

        if ($request->filled('to_date')) {
            $query->whereDate('complaint_date', '<=', $request->to_date);
        }

        if ($captain) {
            $query->withExists(['reviewViewers as viewed_by_captain' => fn ($viewers) => $viewers->where('users.id', $request->user()->id)])
                ->orderByRaw('CASE WHEN approval_status = ? THEN 0 ELSE 1 END', [CaseModel::PENDING_APPROVAL])
                ->orderBy('viewed_by_captain');
        }
        $cases = $query->latest()->orderByDesc('id')->paginate(5)->withQueryString();
        $categories = CaseCategory::orderBy('name')->get();
        $labels = Label::withCount('cases')->orderBy('name')->get();
        $counts = [
            'active' => CaseModel::whereNull('archived_at')->whereNull('closed_at')->where('status', '!=', 'Closed')
                ->where(fn ($approval) => $approval->whereNull('approval_status')->orWhere('approval_status', '!=', CaseModel::REJECTED))->count(),
            'resolved' => CaseModel::whereNull('archived_at')->where(fn ($q) => $q->whereNotNull('closed_at')->orWhere('status', 'Closed'))->count(),
            'archived' => CaseModel::whereNotNull('archived_at')->count(),
            'all' => CaseModel::count(),
            'pending-review' => CaseModel::where('approval_status', CaseModel::PENDING_APPROVAL)->count(),
            'rejected' => CaseModel::where('approval_status', CaseModel::REJECTED)->count(),
        ];

        return view('cases.index', compact('cases', 'categories', 'labels', 'counts', 'scope'));
    }

    public function bulkLabels(Request $request)
    {
        abort_unless(Auth::user()?->canAccess('manage_cases'), 403);
        $data = $request->validate([
            'case_ids' => ['required', 'array', 'min:1'],
            'case_ids.*' => ['integer', 'exists:cases,id'],
            'label_ids' => ['required', 'array', 'min:1'],
            'label_ids.*' => ['integer', 'exists:labels,id'],
            'action' => ['required', 'in:apply,remove'],
        ]);

        DB::transaction(function () use ($data): void {
            $cases = CaseModel::whereIn('id', $data['case_ids'])->lockForUpdate()->get();
            $labels = Label::whereIn('id', $data['label_ids'])->get();
            foreach ($cases as $case) {
                Gate::authorize('process', $case);
                if ($case->closed_at || $case->status === 'Closed') {
                    throw ValidationException::withMessages([
                        'case_ids' => 'This case is already closed and can only be viewed. Labels were not changed.',
                    ]);
                }
                if ($data['action'] === 'apply') {
                    $case->labels()->syncWithoutDetaching($labels->mapWithKeys(fn ($label) => [$label->id => ['assigned_by' => Auth::id()]])->all());
                    CaseUpdate::create(['case_id' => $case->id, 'user_id' => Auth::id(), 'type' => 'label', 'message' => 'Labels assigned: '.$labels->pluck('name')->join(', ').'.']);
                } else {
                    $case->labels()->detach($labels->modelKeys());
                    CaseUpdate::create(['case_id' => $case->id, 'user_id' => Auth::id(), 'type' => 'label', 'message' => 'Labels removed: '.$labels->pluck('name')->join(', ').'.']);
                }
            }
        });

        return back()->with('success', 'Selected case labels updated.');
    }

    public function bulkArchive(Request $request, CaseClosureReadinessService $closureReadinessService)
    {
        abort_unless(Auth::user()?->canAccess('manage_cases'), 403);
        $data = $request->validate(['case_ids' => ['required', 'array', 'min:1'], 'case_ids.*' => ['integer', 'exists:cases,id']]);
        $blocked = [];
        DB::transaction(function () use ($data, $closureReadinessService, &$blocked): void {
            $cases = CaseModel::whereIn('id', $data['case_ids'])->with(['mediationSessions', 'referrals', 'certificates', 'resolution'])->lockForUpdate()->get();
            foreach ($cases as $case) {
                Gate::authorize('process', $case);
                $review = $this->archiveReview($case, $closureReadinessService);
                if (! $review['eligible']) {
                    $blocked[$case->case_number] = $review['reason'];

                    continue;
                }
                $case->update(['archived_at' => now(), 'archived_by' => Auth::id()]);
                CaseUpdate::create(['case_id' => $case->id, 'user_id' => Auth::id(), 'type' => 'archive', 'message' => 'Case archived. Official status and case history were preserved.']);
            }
        });
        if ($blocked) {
            return back()->with('error', 'Some cases were not archived: '.collect($blocked)->map(fn ($reason, $number) => $number.' — '.$reason)->join(' '));
        }

        return back()->with('success', 'Selected cases archived.');
    }

    public function archive(CaseModel $case, CaseClosureReadinessService $closureReadinessService)
    {
        abort_unless(Auth::user()?->canAccess('manage_cases'), 403);
        $review = $this->archiveReview($case, $closureReadinessService);
        if (! $review['eligible']) {
            return back()->with('error', $review['reason']);
        }
        DB::transaction(function () use ($case): void {
            $case->update(['archived_at' => now(), 'archived_by' => Auth::id()]);
            CaseUpdate::create(['case_id' => $case->id, 'user_id' => Auth::id(), 'type' => 'archive', 'message' => 'Case archived. Official status and case history were preserved.']);
        });

        return back()->with('success', 'Case archived.');
    }

    public function restore(CaseModel $case)
    {
        abort_unless(Auth::user()?->canAccess('manage_cases'), 403);
        DB::transaction(function () use ($case): void {
            $case->update(['archived_at' => null, 'archived_by' => null]);
            CaseUpdate::create(['case_id' => $case->id, 'user_id' => Auth::id(), 'type' => 'archive', 'message' => 'Case restored to its appropriate workflow section. Official status was preserved.']);
        });

        return back()->with('success', 'Case restored.');
    }

    public function bulkRestore(Request $request)
    {
        abort_unless(Auth::user()?->canAccess('manage_cases'), 403);
        $data = $request->validate(['case_ids' => ['required', 'array', 'min:1'], 'case_ids.*' => ['integer', 'exists:cases,id']]);
        DB::transaction(function () use ($data): void {
            foreach (CaseModel::whereIn('id', $data['case_ids'])->lockForUpdate()->get() as $case) {
                Gate::authorize('process', $case);
                if (! $case->archived_at) {
                    continue;
                }
                $case->update(['archived_at' => null, 'archived_by' => null]);
                CaseUpdate::create(['case_id' => $case->id, 'user_id' => Auth::id(), 'type' => 'archive', 'message' => 'Case restored to its appropriate workflow section. Official status was preserved.']);
            }
        });

        return back()->with('success', 'Selected cases restored.');
    }

    private function archiveReview(CaseModel $case, CaseClosureReadinessService $closureReadinessService): array
    {
        if ($case->archived_at) {
            return ['eligible' => false, 'reason' => 'The case is already archived.'];
        }
        if ($case->mediationSessions()->whereIn('status', ['Scheduled', 'Under Mediation', 'Pending'])->exists()) {
            return ['eligible' => false, 'reason' => 'A hearing is still pending.'];
        }
        if ($case->referrals()->where('status', 'Pending')->exists()) {
            return ['eligible' => false, 'reason' => 'A referral is still pending.'];
        }
        if ($case->certificates()->whereIn('status', ['Draft', 'Approved'])->exists()) {
            return ['eligible' => false, 'reason' => 'A certificate activity is still unfinished.'];
        }
        if ($case->closed_at || $case->status === 'Closed') {
            return ['eligible' => true, 'reason' => null];
        }
        $review = $closureReadinessService->review($case);
        if (! $review['eligible']) {
            return ['eligible' => false, 'reason' => implode(' ', $review['reasons'])];
        }

        return ['eligible' => true, 'reason' => null];
    }

    public function create()
    {
        Gate::authorize('create', CaseModel::class);
        $categories = CaseCategory::where('is_active', true)->orderBy('name')->get();

        return view('cases.create', compact('categories'));
    }

    public function store(Request $request, ComplaintApproval $approval): RedirectResponse
    {
        Gate::authorize('create', CaseModel::class);
        $registrar = $request->user();
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'complainant_name' => ['required', 'string', 'max:255', 'regex:/\S/u'],
            'respondent_name' => ['required', 'string', 'max:255', 'regex:/\S/u'],
            'complainant_contact' => ['nullable', 'string', 'max:50'],
            'respondent_contact' => ['nullable', 'string', 'max:50'],
            'category_id' => ['required', 'exists:case_categories,id'],
            'incident_date' => ['required', 'date'],
            'complaint_date' => ['required', 'date'],
            'incident_location' => ['nullable', 'string', 'max:255'],
            'complaint_description' => ['required', 'string'],
            ...$this->partyRules(),
            'supporting_document' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,doc,docx'],
        ]);

        if ($request->hasFile('supporting_document')) {
            $validated['supporting_document_path'] = $request->file('supporting_document')->store('cases');
        }

        $case = DB::transaction(function () use ($validated, $approval, $registrar): CaseModel {
            $partyData = $validated;
            $validated = $this->caseFields($validated);
            $validated['case_number'] = CaseModel::generateCaseNumber();
            $validated['created_by'] = $registrar->id;
            $validated['status'] = 'Received';
            $validated['case_outcome'] = 'Pending';
            $validated['received_at'] = Carbon::parse($validated['complaint_date'])->startOfDay();

            $case = new CaseModel($validated);
            $case->approval_status = CaseModel::PENDING_APPROVAL;
            $case->save();
            $this->saveParties($case, $partyData);
            CaseUpdate::create([
                'case_id' => $case->id,
                'user_id' => $registrar->id,
                'type' => 'created',
                'message' => 'Case registered and assigned reference number '.$case->case_number.'.',
            ]);
            $approval->recordRegistration($case, $registrar);

            return $case;
        });

        if ($registrar->canAutoAcceptRegisteredCases()) {
            return redirect()->route('cases.open', $case)->with('success', 'Complaint registered and accepted. You can now schedule mediation.');
        }

        return redirect()->route('cases.show', $case)->with('success', 'Case created successfully.');
    }

    public function open(Request $request, CaseModel $case, CaseWorkflowNavigation $navigation): RedirectResponse
    {
        Gate::authorize('view', $case);
        $request->session()->keep(['success', 'info', 'error']);

        return redirect()->to($navigation->destination($case, $request->user())['url']);
    }

    public function show(
        CaseModel $case,
        CaseStatusService $statusService,
        CfaEligibilityService $cfaEligibilityService,
        CaseClosureReadinessService $closureReadinessService,
        ComplaintApproval $approval,
        CaseWorkflowNavigation $navigation,
    ) {
        Gate::authorize('view', $case);
        if (! $case->permitsCaseProcessing()) {
            $approval->markViewed($case, Auth::user());
            $case->load(['category', 'creator', 'parties', 'approvalReviewer', 'referrals']);
            $reviewReminder = $case->isAwaitingApproval() ? $approval->reviewReminder($case) : null;
            $captainAvailable = ! $case->isAwaitingApproval() || User::where('role', 'Barangay Captain')->where('status', 'Active')->exists();

            return view('cases.complaint-review', compact('case', 'reviewReminder', 'captainAvailable'));
        }
        $reviewableUpdateId = $case->updates()->where('requires_captain_review', true)->max('id');
        $case->refresh();
        $schema = Schema::connection($case->getConnectionName() ?: config('database.default'));
        $hasDocumentsTable = $schema->hasTable('case_documents');
        $hasSummonsServicesTable = $schema->hasTable('summons_services');
        $relationships = [
            'complainant',
            'category',
            'respondents',
            'creator',
            'mediationSessions',
            'resolution',
            'assessments.assessor',
            'parties.resident',
            'closer',
        ];
        if ($hasDocumentsTable) {
            $relationships[] = 'documents';
        }
        $case->load($relationships);
        if (! $hasDocumentsTable) {
            $case->setRelation('documents', collect());
        }
        $case->setRelation('updates', $case->updates()->with('user')->orderBy('created_at')->orderBy('id')->get());
        $reviewableUpdate = $case->updates->firstWhere('id', '===', $reviewableUpdateId);
        $authenticationDecision = $reviewableUpdate
            ? $case->updates->firstWhere('reviewed_through_update_id', '===', $reviewableUpdate->id)
            : null;
        $serviceAttempts = $hasSummonsServicesTable
            ? DB::table('summons_services')->where('case_id', $case->id)->orderByDesc('id')->get()
            : collect();
        $case->setRelation('outcomes', $case->outcomes()->with('recorder')->latest('outcome_date')->get());
        $case->setRelation('referrals', $case->referrals()->with(['recorder', 'completer'])->latest('referral_date')->get());
        $case->setRelation('certificates', $case->certificates()
            ->with(['eligibilityVerifier', 'preparer', 'approver', 'issuer'])
            ->latest()
            ->get());
        $cfaTemplateApproved = $cfaEligibilityService->hasApprovedTemplate();
        $canScheduleHearing = $statusService->canScheduleHearing($case);
        $hearingIneligibilityMessage = $canScheduleHearing
            ? null
            : $statusService->hearingIneligibilityMessage($case);
        $canRecordResolution = $case->resolution
            ? false
            : $statusService->isEligibleForResolution($case);
        $resolutionIneligibilityMessage = $canRecordResolution || $case->resolution
            ? null
            : $statusService->resolutionIneligibilityMessage($case, false);
        $resolutionFormCases = collect();
        if ($canRecordResolution) {
            $resolutionFormCases = collect([[
                'case' => $case,
                'can_settle' => $statusService->canRecordResolution($case, true),
                'can_be_unresolved' => $statusService->canRecordResolution($case, false),
                'settlement_message' => $statusService->resolutionIneligibilityMessage($case, true),
                'unresolved_message' => $statusService->resolutionIneligibilityMessage($case, false),
            ]]);
        }
        $canRecordAssessment = in_array($case->status, ['Received', 'Under Assessment', 'Scheduled'], true)
            && ! $case->closed_at
            && $case->status !== 'Closed';
        $documentOfficialConfigured = filled(SystemSetting::value('document_official_name'))
            && filled(SystemSetting::value('document_official_title'));
        $cfaEligibility = $cfaEligibilityService->review($case);
        $closureReadiness = $closureReadinessService->review($case);
        $latestCertificate = $case->certificates->sortByDesc('id')->first();
        $pendingReferral = $case->referrals->firstWhere('status', 'Pending');
        $nextAction = $navigation->destination($case, Auth::user());
        $overviewUrl = route('cases.show', $case);
        $nextAction['url'] = str_starts_with($nextAction['url'], $overviewUrl.'#')
            ? substr($nextAction['url'], strlen($overviewUrl))
            : ($nextAction['url'] === $overviewUrl ? null : $nextAction['url']);

        return view('cases.show', compact(
            'case',
            'reviewableUpdate',
            'authenticationDecision',
            'serviceAttempts',
            'cfaTemplateApproved',
            'canScheduleHearing',
            'hearingIneligibilityMessage',
            'canRecordResolution',
            'resolutionIneligibilityMessage',
            'resolutionFormCases',
            'canRecordAssessment',
            'documentOfficialConfigured',
            'cfaEligibility',
            'closureReadiness',
            'latestCertificate',
            'pendingReferral',
            'nextAction',
            'statusService',
        ));
    }

    public function edit(CaseModel $case)
    {
        abort_unless(Auth::user()?->canAccess('manage_cases'), 403);
        if ($case->closed_at || $case->status === 'Closed') {
            return redirect()->route('cases.show', $case)
                ->with('error', 'Closed cases are viewable but cannot be edited.');
        }

        $categories = CaseCategory::where('is_active', true)->orderBy('name')->get();

        return view('cases.edit', compact('case', 'categories'));
    }

    public function update(Request $request, CaseModel $case)
    {
        abort_unless(Auth::user()?->canAccess('manage_cases'), 403);
        if ($case->closed_at || $case->status === 'Closed') {
            return redirect()->route('cases.show', $case)
                ->with('error', 'Closed cases are viewable but cannot be edited.');
        }

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'complainant_name' => ['required', 'string', 'max:255', 'regex:/\S/u'],
            'respondent_name' => ['required', 'string', 'max:255', 'regex:/\S/u'],
            'complainant_contact' => ['nullable', 'string', 'max:50'],
            'respondent_contact' => ['nullable', 'string', 'max:50'],
            'category_id' => ['required', 'exists:case_categories,id'],
            'incident_date' => ['required', 'date'],
            'complaint_date' => ['required', 'date'],
            'incident_location' => ['nullable', 'string', 'max:255'],
            'complaint_description' => ['required', 'string'],
            ...$this->partyRules(),
            'supporting_document' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,doc,docx'],
        ]);

        if ($request->hasFile('supporting_document')) {
            if ($case->supporting_document_path && Storage::exists($case->supporting_document_path)) {
                Storage::delete($case->supporting_document_path);
            }
            $validated['supporting_document_path'] = $request->file('supporting_document')->store('cases');
        }

        DB::transaction(function () use ($case, $validated): void {
            $case = CaseModel::query()->lockForUpdate()->findOrFail($case->id);
            if ($case->closed_at || $case->status === 'Closed') {
                throw ValidationException::withMessages([
                    'case' => 'This case is already closed and can only be viewed.',
                ]);
            }
            $partyData = $validated;
            $validated = $this->caseFields($validated);
            unset($validated['supporting_document']);
            unset($validated['respondent_ids']);
            $case->update($validated);
            $this->saveParties($case, $partyData);
            CaseUpdate::create([
                'case_id' => $case->id,
                'user_id' => Auth::id(),
                'type' => 'case',
                'message' => 'Case information updated.',
            ]);
        });

        return redirect()->route($case->approval_status === CaseModel::ACCEPTED ? 'cases.open' : 'cases.show', $case)
            ->with('success', 'Case updated successfully.');
    }

    public function destroy(CaseModel $case)
    {
        abort(403, 'Official case records cannot be deleted.');
    }

    private function partyRules(): array
    {
        $rules = ['requested_relief' => ['nullable', 'string', 'max:50000']];
        foreach (['complainant', 'respondent'] as $role) {
            $rules[$role.'_address'] = ['nullable', 'string', 'max:2000'];
            $rules[$role.'_capacity'] = ['nullable', 'string', 'max:255'];
            $rules[$role.'s'] = ['nullable', 'array', 'max:49'];
            $rules[$role.'s.*'] = ['array:id,full_name,address,contact_number,capacity'];
            $rules[$role.'s.*.id'] = ['nullable', 'integer'];
            $rules[$role.'s.*.full_name'] = ['required', 'string', 'max:255', 'regex:/\S/u'];
            $rules[$role.'s.*.address'] = ['nullable', 'string', 'max:2000'];
            $rules[$role.'s.*.contact_number'] = ['nullable', 'string', 'max:50'];
            $rules[$role.'s.*.capacity'] = ['nullable', 'string', 'max:255'];
        }

        return $rules;
    }

    private function caseFields(array $data): array
    {
        foreach (['complainant', 'respondent'] as $role) {
            $names = collect([$data[$role.'_name']])->merge(collect($data[$role.'s'] ?? [])->pluck('full_name'));
            $data[$role.'_name'] = $names->implode(', ');
            unset($data[$role.'s'], $data[$role.'_address'], $data[$role.'_capacity']);
        }

        return $data;
    }

    private function saveParties(CaseModel $case, array $data): void
    {
        foreach (['complainant', 'respondent'] as $role) {
            $existing = $case->parties()->where('role', $role)->where('active', true)->get();
            $primary = $existing->firstWhere('is_primary', true) ?? $existing->first();
            $rows = [[
                'id' => $primary?->id, 'full_name' => $data[$role.'_name'],
                'address' => $data[$role.'_address'] ?? null,
                'contact_number' => $data[$role.'_contact'] ?? null,
                'capacity' => $data[$role.'_capacity'] ?? null,
            ], ...($data[$role.'s'] ?? [])];
            $kept = [];
            foreach ($rows as $index => $row) {
                $party = filled($row['id'] ?? null) ? $existing->firstWhere('id', $row['id']) : null;
                if (filled($row['id'] ?? null) && (! $party || in_array($party->id, $kept, true))) {
                    throw ValidationException::withMessages([$role.'s' => 'A party reference is invalid or repeated. Reload the case and try again.']);
                }
                unset($row['id']);
                $values = [...$row, 'role' => $role, 'active' => true, 'is_primary' => $index === 0];
                if ($party) {
                    $party->update($values);
                } else {
                    $party = $case->parties()->create([...$values, 'added_by' => Auth::id()]);
                }
                $kept[] = $party->id;
            }
            $case->parties()->where('role', $role)->whereNotIn('id', $kept)->update(['active' => false]);
        }
    }

    public function updateStatus(Request $request, CaseModel $case)
    {
        if (! Auth::user()?->canAccess('manage_cases')) {
            abort(403);
        }

        return back()->withErrors([
            'status' => 'Case statuses are updated by recording the corresponding assessment, hearing, outcome, referral, or closure activity.',
        ]);
    }

    public function markUnresolved(Request $request, CaseModel $case, CaseStatusService $statusService)
    {
        if (! Auth::user()?->canAccess('manage_cases')) {
            abort(403);
        }

        if (! $statusService->canRecordResolution($case, false)) {
            return back()->withErrors([
                'status' => $statusService->resolutionIneligibilityMessage($case, false),
            ])->withInput();
        }

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:5000'],
            'outcome_date' => ['required', 'date_format:Y-m-d'],
        ]);

        try {
            DB::transaction(function () use ($case, $validated, $statusService): void {
                $case = CaseModel::query()->lockForUpdate()->findOrFail($case->id);
                $outcome = $case->outcomes()->latest('outcome_date')->first();

                if ($case->status !== 'Unresolved') {
                    $statusService->transition(
                        $case,
                        'Unresolved',
                        'Non-settlement reason: '.$validated['reason'],
                    );
                }

                $outcomeData = [
                    'reason' => $validated['reason'],
                    'outcome_date' => $validated['outcome_date'],
                    'recorded_by' => Auth::id(),
                ];
                if ($outcome) {
                    if ($outcome->reason === $outcomeData['reason']
                        && $outcome->outcome_date?->toDateString() === $outcomeData['outcome_date']) {
                        return;
                    }

                    $outcome->update($outcomeData);
                } else {
                    $case->outcomes()->create($outcomeData);
                }

                CaseUpdate::create([
                    'case_id' => $case->id,
                    'user_id' => Auth::id(),
                    'type' => 'outcome',
                    'message' => ($outcome ? 'Non-settlement outcome updated after recorded proceedings for ' : 'Non-settlement outcome recorded for ')
                        .$validated['outcome_date'].': '.$validated['reason'],
                ]);
            });
        } catch (InvalidArgumentException $exception) {
            return back()->withErrors(['status' => $exception->getMessage()]);
        }

        return redirect()->route($case->approval_status === CaseModel::ACCEPTED ? 'cases.open' : 'cases.show', $case)
            ->with('success', 'Non-settlement outcome recorded. The case remains open.');
    }

    public function close(Request $request, CaseModel $case, CaseClosureReadinessService $closureReadinessService)
    {
        if (! Auth::user()?->canAccess('manage_cases')) {
            abort(403);
        }

        if ($case->closed_at || $case->status === 'Closed') {
            return back()->withErrors(['closure_reason' => 'This case is already closed.']);
        }

        $validated = $request->validate([
            'closure_reason' => ['required', 'string', 'max:5000'],
            'closure_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'closure_remarks' => ['nullable', 'string', 'max:5000'],
        ]);

        $closureReview = $closureReadinessService->review($case);
        if (! $closureReview['eligible']) {
            return back()->withErrors([
                'closure_reason' => implode(' ', $closureReview['reasons']),
            ])->withInput();
        }

        DB::transaction(function () use ($case, $validated, $closureReadinessService): void {
            $case = CaseModel::query()->lockForUpdate()->findOrFail($case->id);
            $closureReview = $closureReadinessService->review($case);
            if (! $closureReview['eligible']) {
                throw ValidationException::withMessages([
                    'closure_reason' => implode(' ', $closureReview['reasons']),
                ]);
            }

            $previousStatus = $case->status;
            $closureReason = $validated['closure_reason'];
            if (filled($validated['closure_remarks'] ?? null)) {
                $closureReason .= "\n\nAdditional remarks:\n".$validated['closure_remarks'];
            }
            $closedAt = Carbon::createFromFormat('Y-m-d', $validated['closure_date'])->startOfDay();
            $case->update([
                'status' => 'Closed',
                'closed_at' => $closedAt,
                'closed_by' => Auth::id(),
                'closure_reason' => $closureReason,
            ]);

            CaseUpdate::create([
                'case_id' => $case->id,
                'user_id' => Auth::id(),
                'type' => 'closure',
                'message' => 'Case closed from '.$previousStatus.' on '.$validated['closure_date'].'. Reason: '.$validated['closure_reason'].(filled($validated['closure_remarks'] ?? null) ? ' Remarks: '.$validated['closure_remarks'] : ''),
            ]);
        });

        return redirect()->route('cases.show', $case)->with('success', 'Case closed. The case record and history remain available.');
    }

    public function storeAssessment(Request $request, CaseModel $case, CaseStatusService $statusService)
    {
        if (! Auth::user()?->canAccess('manage_cases') || Auth::user()?->hasRole('Barangay Secretary')) {
            abort(403);
        }

        if ($case->closed_at || $case->status === 'Closed') {
            return redirect()->route('cases.show', $case)->with('error', 'Closed cases cannot be reassessed.');
        }

        if (! in_array($case->status, ['Received', 'Under Assessment', 'Scheduled'], true)) {
            return redirect()->route('cases.show', $case)
                ->with('error', "An initial assessment cannot be recorded while this case is {$case->status}.");
        }

        $validated = $request->validate([
            'eligible_for_kp' => ['required', 'boolean'],
            'proper_venue' => ['required', 'boolean'],
            'assessment_result' => [
                'required',
                'in:Pending Assessment,Accepted for KP Proceedings,Not Within KP Jurisdiction,Wrong Venue,Referred to Appropriate Authority,Requires Further Review',
            ],
            'assessment_date' => ['required', 'date'],
            'remarks' => ['nullable', 'string'],
            'referral_reason' => ['nullable', 'string'],
            'supporting_document' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,doc,docx', 'max:10240'],
        ]);

        if ($request->hasFile('supporting_document')) {
            $validated['supporting_document_path'] = $request->file('supporting_document')->store('assessments');
        }

        try {
            DB::transaction(function () use ($case, $validated, $statusService): void {
                CaseAssessment::create([
                    ...$validated,
                    'case_id' => $case->id,
                    'assessed_by' => Auth::id(),
                ]);

                $status = match ($validated['assessment_result']) {
                    'Accepted for KP Proceedings' => 'Pending Mediation',
                    'Not Within KP Jurisdiction',
                    'Wrong Venue',
                    'Referred to Appropriate Authority' => 'Referred',
                    'Requires Further Review' => 'Under Assessment',
                    default => 'Under Assessment',
                };

                if ($case->status !== $status) {
                    $statusService->transition($case, $status, 'Initial assessment recorded.');
                }

                $case->updates()->create([
                    'user_id' => Auth::id(),
                    'type' => 'assessment',
                    'message' => 'Initial assessment recorded: '.$validated['assessment_result'].'.',
                ]);
            });
        } catch (InvalidArgumentException $exception) {
            return back()->withErrors(['assessment_result' => $exception->getMessage()])->withInput();
        }

        return redirect()->route($case->approval_status === CaseModel::ACCEPTED ? 'cases.open' : 'cases.show', $case)
            ->with('success', 'Assessment recorded successfully.');
    }
}
