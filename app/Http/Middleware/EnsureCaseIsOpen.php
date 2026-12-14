<?php

namespace App\Http\Middleware;

use App\Models\CaseModel;
use App\Services\CaseStatusService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class EnsureCaseIsOpen
{
    public function __construct(private CaseStatusService $statusService) {}

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $routeName = $request->route()?->getName();
        $case = $request->route('case');
        if (! $case instanceof CaseModel) {
            $resource = $request->route('hearing')
                ?? $request->route('resolution')
                ?? $request->route('referral')
                ?? $request->route('certificate')
                ?? $request->route('document');
            $case = $resource && method_exists($resource, 'case') ? $resource->case : null;
            if ($resource && ! $case && isset($resource->case_id)) {
                abort_if(CaseModel::onlyTrashed()->whereKey($resource->case_id)->exists(), 404);
            }
        }
        if (! $case && in_array($routeName, ['hearings.create', 'hearings.store', 'resolutions.create', 'resolutions.store'], true)) {
            $caseId = $request->input('case_id', $request->query('case_id'));
            if (is_scalar($caseId) && ctype_digit((string) $caseId)) {
                $case = CaseModel::find($caseId);
            }
        }

        if ($case instanceof CaseModel && ! in_array($routeName, ['cases.show', 'cases.open'], true)) {
            if ($case->isRejected() && in_array($routeName, ['cases.referrals.store', 'cases.referrals.complete'], true)) {
                Gate::authorize('referRejectedComplaint', $case);
            } else {
                Gate::authorize('process', $case);
            }
        }

        if (in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true) || in_array($routeName, [
            'cases.archive', 'cases.restore', 'cases.close',
            'cases.documents.store', 'cases.documents.export', 'cases.certificates.print', 'cases.certificates.pdf',
            'hearings.store', 'resolutions.store',
        ], true)) {
            return $next($request);
        }

        if ($case instanceof CaseModel && $this->statusService->isClosed($case)) {
            throw ValidationException::withMessages([
                'case' => 'This case is already closed and can only be viewed.',
            ]);
        }

        return $next($request);
    }
}
