@extends('layouts.app')

@section('content')
<div class="space-y-4">
    @component('layouts.module-header', ['title' => 'Historical rejection details'])
        @slot('titleDetails')
            @include('cases._approval-badge')
        @endslot
        @slot('actions')
            <a href="{{ route('cases.index') }}" class="module-header-secondary">Back to cases</a>
        @endslot
    @endcomponent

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

    @if($case->isRejected())
        <section class="space-y-3 rounded-2xl border border-red-200 bg-red-50 p-4 sm:p-5" aria-labelledby="rejection-title">
            <h2 id="rejection-title" class="text-lg font-semibold text-red-950">KP review decision</h2>
            <dl class="grid gap-3 text-sm sm:grid-cols-2">
                <div><dt class="font-semibold">Rejection reason</dt><dd class="mt-1 whitespace-pre-wrap wrap-anywhere">{{ $case->rejection_reason }}</dd></div>
                <div><dt class="font-semibold">Recommended action or referral</dt><dd class="mt-1 whitespace-pre-wrap wrap-anywhere">{{ $case->recommended_action ?: 'None recorded' }}</dd></div>
                <div><dt class="font-semibold">Decision recorded by</dt><dd>{{ $case->approvalReviewer?->name ?? 'Former user' }}</dd></div>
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
