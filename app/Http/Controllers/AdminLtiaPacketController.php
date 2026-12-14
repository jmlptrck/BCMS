<?php

namespace App\Http\Controllers;

use App\Models\AnnualCasePresentation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AdminLtiaPacketController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('manageRecords', AnnualCasePresentation::class);
        $data = $request->validate(['tab' => ['sometimes', Rule::in(['active', 'deleted'])], 'search' => ['nullable', 'string', 'max:255'], 'year' => ['nullable', 'integer', 'between:2000,9999']]);
        $tab = $data['tab'] ?? 'active';
        $query = $tab === 'deleted' ? AnnualCasePresentation::onlyTrashed() : AnnualCasePresentation::query();
        $query->select(['id', 'title', 'assessment_year', 'prepared_by', 'created_at', 'deleted_at', 'deleted_by_name', 'deletion_reason', 'snapshot->summary->total_cases as total_cases'])->with('preparer');
        if (filled($data['search'] ?? null)) {
            $search = '%'.trim($data['search']).'%';
            $query->where(fn ($query) => $query->where('title', 'like', $search)->orWhere('assessment_year', 'like', $search)->orWhereHas('preparer', fn ($query) => $query->where('name', 'like', $search)));
        }
        $query->when(filled($data['year'] ?? null), fn ($query) => $query->where('assessment_year', $data['year']));
        $page = min(max(1, filter_var($request->query('page', 1), FILTER_VALIDATE_INT) ?: 1), max(1, (int) ceil((clone $query)->count() / 10)));
        $packets = $query->orderByDesc($tab === 'deleted' ? 'deleted_at' : 'created_at')->orderByDesc('id')->paginate(10, ['*'], 'page', $page)->withQueryString();
        $counts = ['total' => AnnualCasePresentation::withTrashed()->count(), 'active' => AnnualCasePresentation::count(), 'deleted' => AnnualCasePresentation::onlyTrashed()->count()];
        $years = AnnualCasePresentation::withTrashed()->select('assessment_year')->distinct()->orderByDesc('assessment_year')->pluck('assessment_year');

        return view('annual-presentations.manage', compact('packets', 'counts', 'years', 'tab'));
    }

    public function destroy(Request $request, AnnualCasePresentation $managedPacket): RedirectResponse
    {
        Gate::authorize('delete', $managedPacket);
        $data = $request->validate(['reason' => ['required', 'string', 'max:120', 'regex:/\S/u']]);
        DB::transaction(function () use ($managedPacket, $request, $data): void {
            $packet = AnnualCasePresentation::withTrashed()->lockForUpdate()->findOrFail($managedPacket->id);
            abort_if($packet->trashed(), 409, 'This packet is already deleted.');
            $reason = trim($data['reason']);
            $packet->forceFill(['deleted_by' => $request->user()->id, 'deleted_by_name' => $request->user()->name, 'deletion_reason' => $reason])->save();
            $packet->delete();
            $this->audit($request, $packet, 'deleted', $reason);
        }, attempts: 3);

        return $this->back($request)->with('success', 'Packet moved to Recently Deleted. Its snapshot and the underlying complaint records are preserved.');
    }

    public function restore(Request $request, AnnualCasePresentation $managedPacket): RedirectResponse
    {
        Gate::authorize('restore', $managedPacket);
        DB::transaction(function () use ($managedPacket, $request): void {
            $packet = AnnualCasePresentation::withTrashed()->lockForUpdate()->findOrFail($managedPacket->id);
            abort_unless($packet->trashed(), 409, 'This packet is already active.');
            $reason = (string) $packet->deletion_reason;
            $packet->restore();
            $this->audit($request, $packet, 'restored', $reason);
        }, attempts: 3);

        return $this->back($request)->with('success', 'Packet restored with its original snapshot and creation details.');
    }

    private function audit(Request $request, AnnualCasePresentation $packet, string $action, string $reason): void
    {
        DB::table('maintenance_activities')->insert(['user_id' => $request->user()->id, 'event' => 'LTIA packet '.$action,
            'description' => 'LTIA packet '.$action.' #'.$packet->id.' | '.$packet->assessment_year.' | '.mb_substr($packet->title, 0, 255).' | Reason: '.$reason,
            'created_at' => now()]);
    }

    private function back(Request $request): RedirectResponse
    {
        return redirect()->route('admin.ltia-packets.index', $request->only(['tab', 'search', 'year', 'page']));
    }
}
