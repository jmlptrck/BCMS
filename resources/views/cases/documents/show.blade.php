@extends('layouts.app')
@section('content')
<div class="space-y-5">
    @include('layouts.module-header', [
        'title' => \App\Services\CaseDocumentService::TYPES[$document->type],
        'description' => $document->snapshot['case_number'].' · '.($canViewDocumentRevisions ? 'Revision '.$document->revision : 'Current document').' · '.$document->status.' · '.$document->snapshot['paper'],
        'actionLabel' => 'Back to case documents',
        'actionUrl' => route('cases.show', array_filter([$case, 'document' => $document->type, 'hearing_id' => $document->hearing_id, 'party_id' => $document->party_id, 'return_to_calendar' => request('return_to_calendar'), 'calendar_year' => request('calendar_year'), 'calendar_month' => request('calendar_month'), 'calendar_date' => request('calendar_date'), 'calendar_search' => request('calendar_search'), 'calendar_filter' => request('calendar_filter')])).'#tab-documents',
    ])
    @if(request()->boolean('return_to_calendar'))
        <a href="{{ route('hearings.index', array_filter(['calendar_year' => request('calendar_year'), 'calendar_month' => request('calendar_month'), 'calendar_date' => request('calendar_date'), 'calendar_search' => request('calendar_search'), 'calendar_filter' => request('calendar_filter'), 'hearing_id' => $document->hearing_id])) }}" class="inline-flex rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50 print:hidden">Back to hearing calendar</a>
    @endif
    @php
        $canManageDocument = auth()->user()->canAccess(\App\Services\CaseDocumentService::permissionForType($document->type));
    @endphp
    @if($pairedDocument)
        <nav aria-label="Document previews" class="flex flex-wrap gap-4 text-sm font-semibold text-[#800000] underline">
            <a href="{{ route('cases.documents.show', [$case, $document]) }}">This document</a>
            <a href="{{ route('cases.documents.show', [$case, $pairedDocument]) }}">{{ \App\Services\CaseDocumentService::TYPES[$pairedDocument->type] }}</a>
            <a href="{{ route('cases.documents.show', [$case, $document, 'paired' => 1]) }}">Preview Summons and Officer's Return together</a>
        </nav>
    @endif
    @if($canManageDocument)
    <form method="POST" action="{{ route('cases.documents.export', [$case, $document]) }}" class="flex flex-wrap items-center gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3">
        @csrf
        <p class="w-full text-sm text-slate-600">The desktop Print and Save as PDF actions are added to this document’s activity and the system activity log automatically. Printing or saving does not mark the document as issued.</p>
        <label class="text-sm">Print together with
            <select name="include_id" class="rounded-lg border border-slate-300 p-2"><option value="">This document only</option>
                @foreach($relatedDocuments as $related)<option value="{{ $related->id }}" @selected($previewTogether && $pairedDocument->is($related))>{{ \App\Services\CaseDocumentService::TYPES[$related->type] }}@if($canViewDocumentRevisions) r{{ $related->revision }}@endif · {{ $related->snapshot['recipient'] ?? '' }}</option>@endforeach
            </select>
        </label>
        <button name="action" value="print" class="rounded-lg bg-[#800000] px-4 py-2 text-white">{{ $document->type === 'summons' ? 'Print summons' : 'Print' }}</button>
        <button name="action" value="pdf" class="rounded-lg border border-slate-300 px-4 py-2">{{ $document->type === 'summons' ? 'Save summons as PDF' : 'Save as PDF' }}</button>
        <button type="button" onclick="document.getElementById('document-preview').contentWindow.print()" class="rounded-lg border border-slate-300 px-4 py-2">Browser print / PDF</button>
        @if($document->type === 'summons' && $document->status === 'Prepared' && ! $case->closed_at && $case->status !== 'Closed' && ! $case->archived_at)
            <a href="#record-document-event" class="text-sm font-semibold text-[#800000] underline">Record issuance</a>
        @endif
    </form>
    @endif
    @if($document->type === 'summons')
        @if(($document->snapshot['template_version'] ?? 1) < 5)
            <section class="rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-950 print:hidden">
                <h2 class="font-semibold">This summons uses an earlier layout</h2>
                <p class="mt-1">Prepared documents keep their original layout. Create an updated copy to use the current format; this saved document will remain available.</p>
                @if($canManageDocument && ! $case->closed_at && $case->status !== 'Closed' && ! $case->archived_at)
                    <a href="{{ route('cases.show', [$case, 'document' => 'summons', 'hearing_id' => $document->hearing_id, 'party_id' => $document->party_id]) }}#tab-documents" class="mt-3 inline-flex rounded-lg bg-[#800000] px-3 py-2 font-semibold text-white">Prepare updated summons</a>
                @endif
            </section>
        @else
            <section class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-950 print:hidden">
                <h2 class="font-semibold">Updated summons format is ready</h2>
                <p class="mt-1">Review the preview below. Select <strong>Save summons as PDF</strong> to choose where to save it, or <strong>Print summons</strong> to send it to the default printer. Saving or printing does not record issuance.</p>
            </section>
        @endif
    @endif
    <iframe id="document-preview" title="Document preview" sandbox="allow-same-origin allow-modals" srcdoc="{{ $previewHtml }}" class="w-full rounded-xl border border-slate-300 bg-white" style="height:950px"></iframe>
    @if($canManageDocument && ! $case->closed_at && $case->status !== 'Closed' && ! $case->archived_at)
    @php
        $next = $document->status === 'Prepared' ? (in_array($document->type, ['notice', 'conciliation_notice', 'summons'], true) ? 'Issued' : 'Signed') : (in_array($document->type, ['notice', 'conciliation_notice'], true) && $document->status === 'Issued' ? 'Received' : null);
    @endphp
    @if($next)
    <form id="record-document-event" method="POST" action="{{ route('cases.documents.events', [$case, $document]) }}" class="grid scroll-mt-28 gap-3 rounded-xl border border-slate-200 bg-white p-5 md:grid-cols-2">
        @csrf<input type="hidden" name="kind" value="{{ $next }}">
        <h2 class="font-semibold md:col-span-2">Record {{ strtolower($next) }} document</h2>
        <label>Actual date and time<input type="datetime-local" name="actual_at" required class="mt-1 w-full rounded-lg border border-slate-300 p-2"></label>
        <label>{{ $next === 'Received' ? ($document->type === 'conciliation_notice' ? 'Parties notified and receipt details' : 'Recipient and receipt details') : 'Confirmation details' }}<textarea name="details" required maxlength="5000" class="mt-1 w-full rounded-lg border border-slate-300 p-2"></textarea></label>
        <label class="text-sm md:col-span-2"><input type="checkbox" name="confirmed" value="1" required> I confirm this activity actually occurred and I am authorized to record it.</label>
        <button class="rounded-lg bg-[#800000] p-2 font-semibold text-white">Record {{ strtolower($next) }}</button>
    </form>
    @endif
    @if($document->type === 'summons' && $document->status === 'Issued')
    <form id="record-service" method="POST" action="{{ route('cases.documents.services', [$case, $document]) }}" class="grid scroll-mt-28 gap-3 rounded-xl border border-slate-200 bg-white p-5 md:grid-cols-2">
        @csrf<h2 class="font-semibold md:col-span-2">Record summons service attempt — {{ $document->snapshot['recipient'] }}</h2>
        <label>Status<select name="status" required class="mt-1 w-full rounded-lg border border-slate-300 p-2">@foreach(['Pending','Unsuccessful','Completed'] as $status)<option>{{ $status }}</option>@endforeach</select></label>
        <label>Actual attempt date and time<input type="datetime-local" name="attempted_at" class="mt-1 w-full rounded-lg border border-slate-300 p-2"></label>
        <label>Method<select name="method" class="mt-1 w-full rounded-lg border border-slate-300 p-2"><option value="">Not completed</option>@foreach(\App\Services\CaseDocumentService::METHODS as $key => $method)<option value="{{ $key }}">{{ $method }}</option>@endforeach</select></label>
        @foreach(['recipient' => 'Recipient or representative (for dwelling/office service)', 'officer' => 'Serving officer', 'acknowledgment' => 'Actual receipt or acknowledgment information (optional)'] as $field => $label)
        <label>{{ $label }}<textarea name="{{ $field }}" class="mt-1 w-full rounded-lg border border-slate-300 p-2"></textarea></label>
        @endforeach
        <button class="rounded-lg bg-[#800000] p-2 font-semibold text-white">Record attempt</button>
    </form>
    @endif
    @endif
    <div class="rounded-xl border border-slate-200 bg-white p-5"><h2 class="font-semibold">Document activity</h2>
        @forelse($events as $event)
        @php($details = json_decode($event->details, true))
        <div class="mt-3 border-t border-slate-200 pt-3 text-sm"><strong>{{ $event->kind }}</strong> · Recorded {{ $event->created_at }} · User #{{ $event->recorded_by }}
            @if($event->kind === 'Attachment')<a href="{{ route('cases.documents.scan', [$case, $document, $event->id]) }}" class="text-[#800000] underline">{{ $details['name'] }}</a>
            @else<p class="whitespace-pre-wrap">{{ $details['actual_at'] ?? '' }} — {{ $details['details'] ?? '' }}</p>@endif
        </div>
        @empty<p class="mt-2 text-sm text-slate-500">No issuance, receipt or signing has been recorded.</p>@endforelse
        @foreach($services as $attempt)<p class="mt-3 text-sm">Service attempt #{{ $attempt->id }} · {{ $attempt->status }} · {{ $attempt->attempted_at }} · {{ $attempt->officer }}<br>{{ $attempt->remarks }}<br>{{ $attempt->acknowledgment }}</p>@endforeach
    </div>
</div>
@endsection
