@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-3xl space-y-4">
    @component('layouts.module-header', ['title' => 'Resolution record'])
        @slot('actions')
            @if($resolution->successful_settlement && auth()->user()->canAccess('manage_resolutions'))
                <a href="{{ route('cases.show', $resolution->case_id) }}#tab-documents" class="module-header-secondary">Prepare Malinawong Kasabutan</a>
            @endif
            @if(auth()->user()->canAccess('manage_resolutions') && ! $resolution->case?->closed_at && $resolution->case?->status !== 'Closed')
                <a href="{{ route('resolutions.edit', $resolution) }}" class="module-header-action">Edit resolution</a>
            @endif
        @endslot
    @endcomponent

    <div class="space-y-4 rounded-2xl border border-slate-200 bg-white p-6 text-sm shadow-sm">
        <p class="text-slate-600">Complainant: {{ $resolution->case?->complainant_display_name }} · Respondent: {{ $resolution->case?->respondent_display_name }}</p>
        <div class="flex justify-between border-b border-slate-200 pb-2"><span class="text-slate-500">Case</span><span class="font-medium">{{ $resolution->case?->case_number }}</span></div>
        <div class="flex justify-between border-b border-slate-200 pb-2"><span class="text-slate-500">Outcome</span><span class="font-medium">{{ $resolution->successful_settlement ? 'Settled' : 'Unresolved' }}</span></div>
        <div class="flex justify-between border-b border-slate-200 pb-2"><span class="text-slate-500">Settlement date</span><span class="font-medium">{{ $resolution->settlement_date?->format('M d, Y') ?: '—' }}</span></div>
        <div><span class="text-slate-500">Settlement agreement</span><p class="mt-2 text-slate-700">{{ $resolution->settlement_agreement ?: 'Not provided.' }}</p></div>
        <div><span class="text-slate-500">Final resolution</span><p class="mt-2 text-slate-700">{{ $resolution->final_resolution }}</p></div>
        <div><span class="text-slate-500">Referral details</span><p class="mt-2 text-slate-700">{{ $resolution->referral_details ?: 'None.' }}</p></div>
        <div><span class="text-slate-500">Unresolved reason</span><p class="mt-2 text-slate-700">{{ $resolution->unresolved_reason ?: 'None.' }}</p></div>
        <div><span class="text-slate-500">Remarks</span><p class="mt-2 text-slate-700">{{ $resolution->remarks ?: 'None.' }}</p></div>
    </div>
</div>
@endsection
