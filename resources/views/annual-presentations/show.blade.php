@extends('layouts.app')

@section('content')
    @php
        $snapshot = $presentation->snapshot;
        $summary = $snapshot['summary'] ?? [];
        $cases = $snapshot['cases'] ?? [];
    @endphp

    <style>
        @media print {
            @page { size: A4; margin: 14mm; }
            body { background: white !important; color: #172033 !important; }
            #app-topbar, .print-hidden { display: none !important; }
            main, main > div { max-width: none !important; padding: 0 !important; }
            .overflow-x-auto { overflow: visible !important; }
            .print-page-break { break-before: page; }
            .print-avoid-break { break-inside: avoid; }
            .print-shadow-none { box-shadow: none !important; }
        }
    </style>

    <div class="space-y-5">
        <div class="print-hidden flex flex-wrap items-center justify-between gap-3">
            <a href="{{ route('annual-presentations.index') }}" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">← Saved packets</a>
            <button type="button" onclick="window.print()" class="rounded-lg bg-[#800000] px-4 py-2.5 text-sm font-bold text-white shadow hover:bg-[#650000]">Print / Save as PDF</button>
        </div>

        <header class="rounded-2xl border border-rose-200 bg-gradient-to-r from-[#800000] to-[#a4103a] p-5 text-white shadow-lg print-shadow-none">
            <p class="text-center text-xs font-semibold tracking-[0.18em] text-amber-200">REPUBLIC OF THE PHILIPPINES · {{ $snapshot['barangay']['name'] ?? config('barangay.name') }}</p>
            <h1 class="mt-2 text-center text-2xl font-bold">{{ $presentation->title }}</h1>
            <p class="mt-1 text-center text-sm text-rose-100">Assessment year {{ $presentation->assessment_year }} · Prepared {{ $presentation->created_at->format('F d, Y g:i A') }}</p>
            <p class="text-center text-xs text-rose-100">Saved by {{ $presentation->preparer?->name ?? 'Account no longer available' }} · Records captured {{ isset($snapshot['generated_at']) ? date('F d, Y g:i A', strtotime($snapshot['generated_at'])) : 'at packet creation' }}</p>
        </header>

        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm print-shadow-none">
            <h2 class="text-lg font-bold text-slate-900">Annual case summary</h2>
            <p class="mt-1 text-sm text-slate-600">This summary counts complaints by BCMS complaint date for {{ $presentation->assessment_year }}.</p>
            <div class="mt-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                @foreach([
                    ['label' => 'Cases in packet', 'value' => $summary['total_cases'] ?? 0, 'tone' => 'border-slate-300 bg-slate-50'],
                    ['label' => 'Resolved', 'value' => $summary['resolved_cases'] ?? 0, 'tone' => 'border-emerald-200 bg-emerald-50'],
                    ['label' => 'Unresolved', 'value' => $summary['unresolved_cases'] ?? 0, 'tone' => 'border-red-200 bg-red-50'],
                    ['label' => 'No recorded outcome', 'value' => $summary['pending_or_in_progress_cases'] ?? 0, 'tone' => 'border-amber-200 bg-amber-50'],
                ] as $card)
                    <div class="rounded-xl border p-3 {{ $card['tone'] }} print-avoid-break">
                        <p class="text-xs font-semibold text-slate-600">{{ $card['label'] }}</p>
                        <p class="mt-1 text-2xl font-bold text-slate-900">{{ $card['value'] }}</p>
                    </div>
                @endforeach
            </div>

            @if(!empty($summary['categories']))
                <h3 class="mt-5 font-bold text-slate-900">Cases by category</h3>
                <div class="mt-2 grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach($summary['categories'] as $category => $count)
                        <div class="flex items-center justify-between rounded-lg border border-slate-200 px-3 py-2 text-sm"><span>{{ $category }}</span><strong>{{ $count }}</strong></div>
                    @endforeach
                </div>
            @endif
        </section>

        @if(filled($presentation->performance_highlights))
            <section class="rounded-2xl border border-amber-200 bg-amber-50 p-5 print-avoid-break print-shadow-none">
                <h2 class="font-bold text-amber-950">Performance highlights entered by the presenter</h2>
                <p class="mt-2 whitespace-pre-line text-sm leading-6 text-amber-950">{{ $presentation->performance_highlights }}</p>
            </section>
        @endif

        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm print-shadow-none">
            <div class="border-b border-slate-200 px-5 py-4">
                <h2 class="text-lg font-bold text-slate-900">List of cases</h2>
                <p class="mt-1 text-sm text-slate-600">BCMS record summary for the selected year. A blank or “Not recorded” field means the system has no value saved for it.</p>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[760px] border-collapse text-left text-sm">
                    <thead class="bg-rose-50 text-slate-700">
                        <tr><th class="px-3 py-2">No.</th><th class="px-3 py-2">Case number / title</th><th class="px-3 py-2">Category</th><th class="px-3 py-2">Complaint date</th><th class="px-3 py-2">Outcome</th><th class="px-3 py-2">Status</th></tr>
                    </thead>
                    <tbody>
                        @forelse($cases as $case)
                            <tr class="border-t border-slate-200 align-top">
                                <td class="px-3 py-2">{{ $loop->iteration }}</td>
                                <td class="px-3 py-2"><strong>{{ $case['case_number'] }}</strong><br>{{ $case['title'] }}</td>
                                <td class="px-3 py-2">{{ $case['category'] }}</td>
                                <td class="px-3 py-2">{{ $case['complaint_date'] ? date('M d, Y', strtotime($case['complaint_date'])) : 'Not recorded' }}</td>
                                <td class="px-3 py-2">{{ $case['outcome_label'] ?? 'No recorded outcome' }}</td>
                                <td class="px-3 py-2">{{ $case['case_status'] }}{{ $case['archived'] ? ' · Archived' : '' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-3 py-6 text-center text-slate-500">No cases were recorded for this year.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        @foreach($cases as $case)
            <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm print-page-break print-shadow-none">
                <div class="flex flex-wrap items-start justify-between gap-3 border-b border-slate-200 pb-3">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-wider text-[#800000]">Case file {{ $loop->iteration }}</p>
                        <h2 class="mt-1 text-xl font-bold text-slate-900">{{ $case['case_number'] }} — {{ $case['title'] }}</h2>
                        <p class="mt-1 text-sm text-slate-600">{{ $case['category'] }} · Filed {{ $case['complaint_date'] ? date('M d, Y', strtotime($case['complaint_date'])) : 'date not recorded' }}</p>
                    </div>
                    <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-700">{{ $case['outcome_label'] ?? $case['case_status'] }}</span>
                </div>

                <dl class="mt-4 grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
                    <div><dt class="font-semibold text-slate-600">Registered by</dt><dd>{{ $case['registered_by'] }}</dd></div>
                    <div><dt class="font-semibold text-slate-600">Approval</dt><dd>{{ $case['approval_status'] }}</dd></div>
                    <div><dt class="font-semibold text-slate-600">Incident date and place</dt><dd>{{ $case['incident_date'] ? date('M d, Y', strtotime($case['incident_date'])) : 'Not recorded' }} · {{ $case['incident_location'] ?: 'Location not recorded' }}</dd></div>
                    <div><dt class="font-semibold text-slate-600">First recorded hearing</dt><dd>{{ $case['first_recorded_hearing_at'] ? date('M d, Y g:i A', strtotime($case['first_recorded_hearing_at'])) : 'No hearing recorded' }} <span class="text-xs text-slate-500">(not a verified initial-confrontation date)</span></dd></div>
                    @if($case['closed_at'])
                        <div><dt class="font-semibold text-slate-600">Closed</dt><dd>{{ date('M d, Y g:i A', strtotime($case['closed_at'])) }}</dd></div>
                    @endif
                </dl>

                <div class="mt-4 grid gap-4 lg:grid-cols-2">
                    <section>
                        <h3 class="font-bold text-slate-900">Parties</h3>
                        <ul class="mt-2 space-y-1 text-sm">
                            @forelse($case['parties'] as $party)
                                <li><strong>{{ ucfirst($party['role']) }}:</strong> {{ $party['name'] }}</li>
                            @empty
                                <li class="text-slate-500">No party details recorded.</li>
                            @endforelse
                        </ul>
                    </section>
                    <section>
                        <h3 class="font-bold text-slate-900">Requested action</h3>
                        <p class="mt-2 whitespace-pre-line text-sm leading-6">{{ $case['requested_relief'] ?: 'No requested action recorded.' }}</p>
                    </section>
                </div>

                <section class="mt-4">
                    <h3 class="font-bold text-slate-900">Complaint summary</h3>
                    <p class="mt-2 whitespace-pre-line text-sm leading-6">{{ $case['complaint_description'] ?: 'No complaint narrative recorded.' }}</p>
                </section>

                @if(count($case['hearings']))
                    <section class="mt-4">
                        <h3 class="font-bold text-slate-900">Hearings and actions</h3>
                        <div class="mt-2 space-y-2">
                            @foreach($case['hearings'] as $hearing)
                                <div class="rounded-lg border border-slate-200 p-3 text-sm print-avoid-break"><strong>{{ $hearing['type'] }}</strong> · {{ $hearing['date'] ? date('M d, Y g:i A', strtotime($hearing['date'])) : 'Date not recorded' }}<br>{{ $hearing['location'] }} · {{ $hearing['status'] }}</div>
                            @endforeach
                        </div>
                    </section>
                @endif

                @if($case['resolution'])
                    <section class="mt-4 rounded-xl border border-emerald-200 bg-emerald-50 p-3 print-avoid-break">
                        <h3 class="font-bold text-emerald-950">Resolution record</h3>
                        <p class="mt-1 text-sm">{{ $case['resolution']['successful_settlement'] ? 'Settlement recorded' : 'Non-settlement / unresolved record' }}{{ $case['resolution']['settlement_date'] ? ' · '.$case['resolution']['settlement_date'] : '' }}</p>
                        @if(filled($case['resolution']['settlement_agreement']))<p class="mt-2 whitespace-pre-line text-sm"><strong>Agreement:</strong> {{ $case['resolution']['settlement_agreement'] }}</p>@endif
                        @if(filled($case['resolution']['final_resolution']))<p class="mt-2 whitespace-pre-line text-sm"><strong>Final record:</strong> {{ $case['resolution']['final_resolution'] }}</p>@endif
                        @if(filled($case['resolution']['unresolved_reason']))<p class="mt-2 whitespace-pre-line text-sm"><strong>Unresolved reason:</strong> {{ $case['resolution']['unresolved_reason'] }}</p>@endif
                        @if(filled($case['resolution']['remarks']))<p class="mt-2 whitespace-pre-line text-sm"><strong>Remarks:</strong> {{ $case['resolution']['remarks'] }}</p>@endif
                    </section>
                @endif

                @if(count($case['outcomes']))
                    <section class="mt-4 rounded-xl border border-slate-200 bg-slate-50 p-3 print-avoid-break">
                        <h3 class="font-bold text-slate-900">Recorded case outcomes</h3>
                        <ul class="mt-2 space-y-1 text-sm">
                            @foreach($case['outcomes'] as $outcome)
                                <li><strong>{{ $outcome['date'] ? date('M d, Y', strtotime($outcome['date'])) : 'Date not recorded' }}:</strong> {{ $outcome['reason'] }}</li>
                            @endforeach
                        </ul>
                    </section>
                @endif

                @if(count($case['referrals']))
                    <section class="mt-4">
                        <h3 class="font-bold text-slate-900">Referrals</h3>
                        @foreach($case['referrals'] as $referral)
                            <p class="mt-1 text-sm">{{ $referral['office'] }} · {{ $referral['date'] ?? 'Date not recorded' }} · {{ $referral['status'] }}{{ $referral['reference_number'] ? ' · Ref. '.$referral['reference_number'] : '' }}</p>
                            @if(filled($referral['remarks']))<p class="text-sm text-slate-600">{{ $referral['remarks'] }}</p>@endif
                        @endforeach
                    </section>
                @endif

                @if(auth()->user()->hasRole('Administrator'))
                <section class="mt-4">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h3 class="font-bold text-slate-900">Prepared documents</h3>
                        <a class="print-hidden text-sm font-semibold text-[#800000] underline" href="{{ route('cases.show', $case['case_id']) }}">Open live case record</a>
                    </div>
                    @if(count($case['documents']))
                        <ul class="mt-2 space-y-1 text-sm">
                            @foreach($case['documents'] as $document)
                                <li>{{ ucfirst(str_replace('_', ' ', $document['type'])) }} revision {{ $document['revision'] }} · {{ $document['status'] }} · {{ $document['prepared_at'] ? date('M d, Y', strtotime($document['prepared_at'])) : 'Date not recorded' }}
                                    <a class="print-hidden ml-1 font-semibold text-[#800000] underline" href="{{ route('cases.documents.show', [$case['case_id'], $document['id']]) }}">Open document</a>
                                </li>
                            @endforeach
                        </ul>
                    @else
                        <p class="mt-1 text-sm text-slate-500">No generated case documents are recorded.</p>
                    @endif
                </section>
                @endif

                @php($visibleHistory = collect($case['history'])->reject(fn ($event) => ! auth()->user()->hasRole('Administrator') && str_contains(strtolower($event['action']), ' revision '))->values())
                @if($visibleHistory->isNotEmpty())
                    <details open class="mt-4 rounded-lg border border-slate-200 p-3 print-avoid-break">
                        <summary class="cursor-pointer text-sm font-semibold text-slate-700">Case history · {{ $visibleHistory->count() }} entries</summary>
                        <ol class="mt-2 space-y-2 text-sm">
                            @foreach($visibleHistory as $event)
                                <li><strong>{{ $event['date'] ? date('M d, Y g:i A', strtotime($event['date'])) : '' }}</strong> · {{ $event['action'] }} <span class="text-slate-500">({{ $event['recorded_by'] }})</span></li>
                            @endforeach
                        </ol>
                    </details>
                @endif
            </article>
        @endforeach

        <aside class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-950 print-avoid-break print-shadow-none">
            <h2 class="font-bold">Bring any required supporting evidence not stored in BCMS</h2>
            <p class="mt-1">Depending on the current DILG checklist, this may include official entry forms, Lupon profile, meeting minutes and attendance, photos, proof of compliance with settlements, execution dates, transmittal letters, or other attachments. BCMS does not currently track settlement execution/compliance as a separate field. This packet does not claim outside evidence is present or that the submission is complete.</p>
        </aside>

        <footer class="border-t border-slate-200 py-3 text-center text-xs text-slate-500">BCMS saved presentation snapshot · Confidential case records · Confirm current DILG forms and requirements before submission</footer>
    </div>
@endsection
