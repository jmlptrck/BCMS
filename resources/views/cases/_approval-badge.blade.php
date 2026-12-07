@if($case->approval_status)
    <span @class([
        'inline-flex rounded-full px-2.5 py-1 text-xs font-semibold whitespace-nowrap',
        'bg-amber-100 text-amber-900' => $case->isAwaitingApproval(),
        'bg-emerald-100 text-emerald-800' => $case->approval_status === \App\Models\CaseModel::ACCEPTED,
        'bg-red-100 text-red-800' => $case->isRejected(),
    ])>{{ $case->approval_status }}</span>
@endif
