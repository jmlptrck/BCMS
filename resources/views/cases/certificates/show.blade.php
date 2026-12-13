@extends('layouts.app')

@section('content')
<div class="space-y-4">
    @component('layouts.module-header', [
        'title' => $case->case_number.' · CFA #'.$caseCertificate->id,
        'description' => 'Certificate record · '.$caseCertificate->status,
        'headerClass' => 'print:hidden',
    ])
        @slot('actions')
            <a href="{{ route('cases.show', $case) }}#tab-referral" class="module-header-secondary">Back to case</a>
            @if($caseCertificate->prepared_at)
                <a href="#certificate-preview" class="module-header-secondary">Preview certificate</a>
            @endif
            @if(auth()->user()->canManageCertificates() && $caseCertificate->prepared_at)
                <form method="POST" action="{{ route('cases.certificates.print', [$case, $caseCertificate]) }}" data-confirm="Send this certificate to the default local printer? This will not record it as issued.">
                    @csrf
                    <button type="submit" class="module-header-secondary">Print CFA</button>
                </form>
                <form method="POST" action="{{ route('cases.certificates.pdf', [$case, $caseCertificate]) }}">
                    @csrf
                    <button type="submit" class="module-header-action">Save CFA as PDF</button>
                </form>
                <button type="button" onclick="document.getElementById('certificate-paper').contentWindow.print()" class="module-header-secondary">Print preview</button>
            @endif
        @endslot
    @endcomponent

    @if($caseCertificate->prepared_at && ! $templateApproved)
        <div class="rounded-xl border border-amber-300 bg-amber-50 p-3 text-sm text-amber-950 print:hidden">
            This draft uses a template that has not been confirmed by an authorized certificate manager. You can still edit the draft; template confirmation is required before approval or issuance.
        </div>
    @endif

    @if($caseCertificate->status === 'Eligibility Reviewed')
        <section class="rounded-xl border border-slate-200 bg-white p-4 print:hidden">
            <h2 class="font-semibold text-slate-900">Eligibility review recorded</h2>
            <p class="mt-1 text-sm text-slate-600">This review does not itself establish legal eligibility. Prepare a draft only after confirming the applicable requirements and recorded proceedings.</p>
            <div class="mt-3 rounded-lg border border-slate-200 bg-slate-50 p-3 text-sm text-slate-700">
                <p><strong>Selected CFA form:</strong> {{ $certificateType }}</p>
                @if(filled($basisDetails))
                    <p class="mt-1 whitespace-pre-line"><strong>Supporting facts:</strong> {{ $basisDetails }}</p>
                @endif
            </div>
            @if($canPrepare)
                <form method="POST" action="{{ route('cases.certificates.store', $case) }}" class="mt-3 space-y-2" data-confirm="Prepare the selected CFA draft using the recorded case details?">
                    @csrf
                    <p class="text-xs leading-5 text-slate-600">Case information is filled in automatically. Review the generated draft and supporting facts before approval or printing.</p>
                    <button type="submit" class="rounded-lg bg-[#800000] px-3 py-2 text-sm font-semibold text-white">Prepare selected CFA</button>
                </form>
            @endif
        </section>
    @endif

    @if($caseCertificate->prepared_at)
        <div class="rounded-xl border border-blue-200 bg-blue-50 p-3 text-sm text-blue-950 print:hidden">
            <p class="font-semibold">{{ $certificateType }}</p>
            <p class="mt-1">The preview is filled from this case’s recorded details. Check the names, dates, conciliation record, and grounds before saving or printing.</p>
        </div>
        @if($caseCertificate->status === 'Draft' && auth()->user()->canManageCertificates() && ! $case->closed_at && $case->status !== 'Closed')
            <form method="POST" action="{{ route('cases.certificates.store', $case) }}" class="rounded-xl border border-amber-200 bg-amber-50 p-4 print:hidden" data-confirm="Refresh this draft from the current CFA template and case records? This will replace any manual edits in the draft.">
                @csrf
                <input type="hidden" name="refresh_draft" value="1">
                <p class="text-sm text-amber-950">This saved draft keeps the wording it had when first prepared. Refresh it to apply the latest CFA template.</p>
                <button type="submit" class="mt-3 rounded-lg border border-amber-300 bg-white px-3 py-2 text-sm font-semibold text-amber-950">Refresh draft from current template</button>
            </form>
        @endif
        <section id="certificate-preview" class="scroll-mt-24">
            <iframe id="certificate-paper" title="Certificate to File Action print preview" sandbox="allow-same-origin allow-modals"
                srcdoc="{{ view('cases.certificates.document', compact('case', 'caseCertificate', 'paperSize', 'templateApproved'))->render() }}"
                class="h-[min(75vh,70rem)] min-h-96 w-full rounded-xl border border-slate-300 bg-white"></iframe>
        </section>
    @endif

    @if($caseCertificate->status === 'Draft' && auth()->user()->canManageCertificates() && ! $case->closed_at && $case->status !== 'Closed')
        <form method="POST" action="{{ route('cases.certificates.update', [$case, $caseCertificate]) }}" class="rounded-xl border border-slate-200 bg-white p-4 print:hidden">
            @csrf
            @method('PUT')
            <label for="rendered-text" class="block text-sm font-semibold text-slate-800">Edit draft content</label>
            <textarea id="rendered-text" name="rendered_text" rows="16" maxlength="30000" required @class(['mt-2 w-full rounded-lg border px-3 py-2 font-mono text-sm leading-6', 'border-red-500' => $errors->has('rendered_text'), 'border-slate-300' => ! $errors->has('rendered_text')])>{{ old('rendered_text', $caseCertificate->rendered_text) }}</textarea>
            @error('rendered_text')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
            <button type="submit" class="mt-3 rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold text-slate-700">Save draft edits</button>
        </form>
    @endif

    <section class="rounded-xl border border-slate-200 bg-white p-4 print:hidden">
        <h2 class="text-base font-semibold text-slate-900">Certificate history</h2>
        <dl class="mt-3 grid gap-3 text-sm sm:grid-cols-2">
            <div><dt class="text-xs text-slate-500">Eligibility reviewed</dt><dd class="mt-1 text-slate-800">{{ $caseCertificate->eligibility_verified_at?->format('M d, Y h:i A') ?? 'Not recorded' }} by {{ $caseCertificate->eligibilityVerifier?->name ?? 'Former user' }}</dd></div>
            <div><dt class="text-xs text-slate-500">Prepared</dt><dd class="mt-1 text-slate-800">{{ $caseCertificate->prepared_at?->format('M d, Y h:i A') ?? 'Not recorded' }} by {{ $caseCertificate->preparer?->name ?? 'Former user' }}</dd></div>
            <div><dt class="text-xs text-slate-500">Approved</dt><dd class="mt-1 text-slate-800">{{ $caseCertificate->approved_at?->format('M d, Y h:i A') ?? 'Not approved' }}@if($caseCertificate->approver) by {{ $caseCertificate->approver->name }}@endif</dd></div>
            <div><dt class="text-xs text-slate-500">Issued</dt><dd class="mt-1 text-slate-800">{{ $caseCertificate->issued_at?->format('M d, Y h:i A') ?? 'Not issued' }}@if($caseCertificate->issuer) by {{ $caseCertificate->issuer->name }}@endif</dd></div>
        </dl>

        @if(auth()->user()->canManageCertificates() && ! $case->closed_at && $case->status !== 'Closed')
            <div class="mt-4 flex flex-wrap gap-2">
                @if($caseCertificate->status === 'Draft' && $approvalAvailable)
                    <form method="POST" action="{{ route('cases.certificates.approve', [$case, $caseCertificate]) }}" data-confirm="Approve this CFA draft using the currently configured template?">
                        @csrf
                        <button type="submit" class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold text-slate-700">Approve certificate</button>
                    </form>
                @elseif($caseCertificate->status === 'Draft')
                    <p class="text-sm text-amber-900">Approval is unavailable until an authorized certificate manager confirms this exact template in Settings.</p>
                @elseif($caseCertificate->status === 'Approved')
                    <form method="POST" action="{{ route('cases.certificates.issue', [$case, $caseCertificate]) }}" data-confirm="Record that this approved CFA has actually been issued?">
                        @csrf
                        <button type="submit" class="rounded-lg bg-[#800000] px-3 py-2 text-sm font-semibold text-white">Record certificate issuance</button>
                    </form>
                @endif
            </div>
        @endif
    </section>
</div>
@endsection

