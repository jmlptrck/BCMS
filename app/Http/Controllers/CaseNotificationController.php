<?php

namespace App\Http\Controllers;

use App\Models\CaseModel;
use App\Models\CaseUpdate;
use App\Models\User;
use App\Services\CaseWorkflowNavigation;
use App\Services\ComplaintApproval;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class CaseNotificationController extends Controller
{
    public function index(Request $request, ComplaintApproval $approval): View
    {
        $approval->syncPendingNotifications($request->user());
        $notifications = $this->entries($request->user())->paginate(12);

        return view('cases.notifications', compact('notifications'));
    }

    public function feed(Request $request, ComplaintApproval $approval): JsonResponse
    {
        $user = $request->user();
        $approval->syncPendingNotifications($user);

        return response()->json([
            'unread' => $this->entries($user)->whereNull('case_notifications.read_at')->count(),
            'preview' => view('cases._notification-items', ['notifications' => $this->entries($user)->limit(5)->get()])->render(),
        ])->header('Cache-Control', 'no-store');
    }

    public function read(Request $request, int $notification): RedirectResponse
    {
        $entry = $this->owned($request->user())->find($notification);
        abort_unless($entry, 404);
        $this->markRead($request->user(), $notification);

        return back();
    }

    public function readAll(Request $request, ComplaintApproval $approval): RedirectResponse
    {
        $approval->syncPendingNotifications($request->user());
        $this->owned($request->user())->whereNull('read_at')->update(['read_at' => now()]);

        return back();
    }

    public function open(Request $request, int $notification, CaseWorkflowNavigation $navigation): RedirectResponse
    {
        $entry = $this->owned($request->user())->find($notification);
        abort_unless($entry, 404);
        $case = CaseModel::findOrFail($entry->case_id);
        Gate::authorize('view', $case);
        $this->markRead($request->user(), $notification);

        if ($entry->event === ComplaintApproval::REGISTERED) {
            return redirect()->route('cases.show', $case);
        }

        return redirect()->to($navigation->destination($case, $request->user())['url']);
    }

    private function markRead(User $user, int $notification): void
    {
        $this->owned($user)->where('id', $notification)->whereNull('read_at')->update(['read_at' => now()]);
    }

    private function owned(User $user): Builder
    {
        abort_if($user->status !== 'Active', 403);

        return DB::table('case_notifications')->where('user_id', $user->id);
    }

    private function entries(User $user): Builder
    {
        return $this->owned($user)
            ->join('cases', 'cases.id', '=', 'case_notifications.case_id')
            ->leftJoin('case_categories', 'case_categories.id', '=', 'cases.category_id')
            ->whereNull('cases.deleted_at')
            ->select('case_notifications.*', 'cases.case_number', 'cases.approval_status', 'case_categories.name as category')
            ->selectRaw('CASE WHEN event = ? THEN cases.approval_remarks WHEN event = ? THEN coalesce(cases.recommended_action, cases.rejection_reason) END AS review_note', [CaseUpdate::COMPLAINT_ACCEPTED, CaseUpdate::COMPLAINT_REJECTED])
            ->orderByDesc('case_notifications.created_at')->orderByDesc('case_notifications.id');
    }
}
