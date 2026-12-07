@extends('layouts.app')

@section('content')
<div class="space-y-4">
    @component('layouts.module-header', ['title' => $case->isRejected() ? 'Rejection details' : 'Case overview'])
        @slot('titleDetails')
            @include('cases._approval-badge')
        @endslot
        @slot('actions')
            <a href="{{ route('cases.index') }}" class="module-header-secondary">Back to cases</a>
        @endslot
    @endcomponent

    @if($case->isAwaitingApproval())
        <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-950">
            <p class="font-semibold">{{ \App\Models\CaseModel::AWAITING_APPROVAL_MESSAGE }}</p>
            @unless($captainAvailable)
                <p class="mt-1">Ask an Administrator to create an active Barangay Captain account in Users so this complaint can be reviewed.</p>
            @endunless
            @if(auth()->user()->canAuthenticateCases())
                <p class="mt-1">
                    @if(now('Asia/Manila')->toDateString() >= $reviewReminder->toDateString())
                        <strong>Urgent review.</strong>
                    @endif
                    Estimated next working day after receipt is {{ $reviewReminder->format('M j, Y') }}. Verify local holidays and office closures. For complaints within KP authority, Section 410(b) ties the summons and notice timeline to receipt.
                </p>
            @endif
        </div>
    @endif

    <section aria-labelledby="complaint-heading" class="space-y-4 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
        <h2 id="complaint-heading" class="text-lg font-semibold text-slate-900">{{ $case->case_number }} <span class="font-medium text-slate-600">{{ $case->title }}</span></h2>
        <dl class="grid gap-3 text-sm sm:grid-cols-2 lg:grid-cols-4">
            <div><dt class="text-slate-500">Category</dt><dd class="font-medium">{{ $case->category?->name ?? 'General' }}</dd></div>
            <div><dt class="text-slate-500">Registered</dt><dd class="font-medium">{{ $case->created_at?->timezone('Asia/Manila')->format('M j, Y g:i A') }}</dd></div>
            <div><dt class="text-slate-500">Complaint received</dt><dd class="font-medium">{{ ($case->received_at ?? $case->complaint_date)?->format('M j, Y') }}</dd></div>
            <div><dt class="text-slate-500">Registered by</dt><dd class="font-medium">{{ $case->creator?->name ?? 'Former user' }}</dd></div>
        </dl>
        <div class="grid gap-3 sm:grid-cols-2">
            @foreach(['complainant' => 'Complainants', 'respondent' => 'Respondents'] as $role => $label)
                <div class="rounded-xl border border-slate-200 bg-slate-50 p-3 text-sm">
                    <h3 class="font-semibold">{{ $label }}</h3>
                    @forelse($case->parties->where('active', true)->where('role', $role) as $party)
                        <p class="mt-2 font-medium">{{ $party->full_name }}</p>
                        <p class="text-slate-600">{{ collect([$party->address, $party->contact_number, $party->capacity])->filter()->join(' · ') }}</p>
                    @empty
                        <p class="mt-2">{{ $role === 'complainant' ? $case->complainant_display_name : $case->respondent_display_name }}</p>
                    @endforelse
                </div>
            @endforeach
        </div>
        <dl class="grid gap-3 text-sm sm:grid-cols-2">
            <div><dt class="font-semibold">Complaint narrative</dt><dd class="mt-1 whitespace-pre-wrap wrap-anywhere text-slate-700">{{ $case->complaint_description }}</dd></div>
            <div><dt class="font-semibold">Requested relief or action</dt><dd class="mt-1 whitespace-pre-wrap wrap-anywhere text-slate-700">{{ $case->requested_relief ?: 'None recorded' }}</dd></div>
        </dl>
    </section>

    @can('decideComplaint', $case)
        @if($case->isAwaitingApproval())
            <section class="rounded-2xl border border-amber-200 bg-white p-4 shadow-sm sm:p-5" aria-labelledby="complaint-decision-title">
                <h2 id="complaint-decision-title" class="text-lg font-semibold">Complaint decision</h2>
                <p class="mt-1 text-sm text-slate-600">Record whether this complaint is accepted for KP proceedings or rejected. Add remarks or a recommended action when needed.</p>
                <form method="POST" action="{{ route('cases.authentication.complaint', $case) }}" data-confirm="Save this complaint decision? The registering user will receive a notification." class="mt-4 space-y-4">
                    @csrf
                    <div class="grid gap-3 sm:grid-cols-3">
                        <label class="text-sm font-medium">Review remarks<textarea name="remarks" rows="2" maxlength="2000" class="mt-1 block w-full rounded-lg border border-slate-300 p-2">{{ old('remarks') }}</textarea></label>
                        <label class="text-sm font-medium">Rejection reason <span class="font-normal text-slate-500">(required to reject)</span><textarea name="rejection_reason" rows="2" maxlength="2000" class="mt-1 block w-full rounded-lg border border-slate-300 p-2">{{ old('rejection_reason') }}</textarea></label>
                        <label class="text-sm font-medium">Recommended action or referral<textarea name="recommended_action" rows="2" maxlength="2000" class="mt-1 block w-full rounded-lg border border-slate-300 p-2">{{ old('recommended_action') }}</textarea></label>
                    </div>
                    <label class="flex items-center gap-2 text-sm"><input name="confirmed" value="1" type="checkbox" class="accent-[#800000]" required> I confirm that I am recording my eligibility decision.</label>
                    @foreach(['authentication', 'confirmed', 'rejection_reason', 'recommended_action', 'remarks'] as $field)
                        @error($field)<p class="text-sm text-red-700">{{ $message }}</p>@enderror
                    @endforeach
                    <div class="flex flex-wrap gap-2">
                        <button type="submit" name="decision" value="accept" class="rounded-lg bg-emerald-700 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-800">Accept case — Eligible for KP proceedings</button>
                        <button type="submit" name="decision" value="reject" class="rounded-lg border border-red-200 bg-red-50 px-4 py-2 text-sm font-semibold text-red-800 hover:bg-red-100">Reject case — Not eligible for KP proceedings</button>
                    </div>
                </form>
            </section>
        @endif
    @endcan

    @if($case->isRejected())
        <section class="space-y-3 rounded-2xl border border-red-200 bg-red-50 p-4 sm:p-5" aria-labelledby="rejection-title">
            <h2 id="rejection-title" class="text-lg font-semibold text-red-950">KP review decision</h2>
            <dl class="grid gap-3 text-sm sm:grid-cols-2">
                <div><dt class="font-semibold">Rejection reason</dt><dd class="mt-1 whitespace-pre-wrap wrap-anywhere">{{ $case->rejection_reason }}</dd></div>
                <div><dt class="font-semibold">Recommended action or referral</dt><dd class="mt-1 whitespace-pre-wrap wrap-anywhere">{{ $case->recommended_action ?: 'None recorded' }}</dd></div>
                <div><dt class="font-semibold">Reviewing Captain</dt><dd>{{ $case->approvalReviewer?->name ?? 'Former user' }}</dd></div>
                <div><dt class="font-semibold">Decision date and time</dt><dd>{{ $case->approval_reviewed_at?->timezone('Asia/Manila')->format('M j, Y g:i A') }}</dd></div>
                @if($case->approval_remarks)
                    <div class="sm:col-span-2"><dt class="font-semibold">Review remarks</dt><dd class="whitespace-pre-wrap wrap-anywhere">{{ $case->approval_remarks }}</dd></div>
                @endif
            </dl>
        </section>
        @include('cases._administrative-referrals')
    @endif
</div>
@endsection
