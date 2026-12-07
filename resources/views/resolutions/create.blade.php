@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-3xl space-y-4">
    @include('layouts.module-header', ['title' => 'Record resolution'])
    @if($caseUnavailableReason)
        <p role="status" class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ $caseUnavailableReason }}</p>
    @endif
    @if($cases->isEmpty())
        <p class="rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-600">No cases are currently eligible for a new resolution. Cases must reach an eligible mediation or conciliation status first.</p>
    @endif
    @include('resolutions._form')
</div>
@endsection
