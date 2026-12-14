@extends('layouts.app')

@section('content')
    @php
        $summary = $snapshot['summary'] ?? [];
    @endphp

    <style>
        @media print {
            @page {
                size: A4; margin: 15mm 12mm 17mm;
                @top-left { content: "Barangay Colorado  /  LTIA {{ (int) $presentation->assessment_year }}"; font: 9pt sans-serif; color: #475569; }
                @bottom-right { content: "Page " counter(page) " of " counter(pages); font: 9pt sans-serif; color: #475569; }
            }
            body > div, main, .ltia-packet .grid { display: block !important; }
            .ltia-packet { font: 10pt/1.4 Arial, sans-serif; overflow-wrap: anywhere; }
            .ltia-packet .overflow-hidden, .ltia-packet .overflow-x-auto { overflow: visible !important; }
            .ltia-packet table { table-layout: fixed; width: 100%; min-width: 0; }
            .ltia-packet th, .ltia-packet td { padding: 2mm; font-size: 8.5pt; border-bottom: 1px solid #cbd5e1; }
            .ltia-packet th:first-child { width: 6%; }
            .ltia-packet th:nth-child(2) { width: 23%; }
            .ltia-packet thead { display: table-header-group; }
            .ltia-packet tr { break-inside: avoid; }
            .ltia-packet h2, .ltia-packet h3, .ltia-packet h4 { break-after: avoid; }
            .ltia-packet article, .ltia-packet article section, .ltia-packet details { break-inside: auto; }
            .ltia-packet details::details-content { display: block; content-visibility: visible; }
            .ltia-packet p { orphans: 2; widows: 2; }
            .ltia-packet .inline-flex { display: inline; }
            .ltia-packet .case-detail-summary, .ltia-packet .case-detail-pair { display: grid !important; grid-template-columns: repeat(2, minmax(0, 1fr)); }
            body { background: white !important; color: #172033 !important; }
            #app-topbar, .print-hidden { display: none !important; }
            main, main > div { max-width: none !important; padding: 0 !important; }
            .overflow-x-auto { overflow: visible !important; }
            .print-page-break { break-before: page; }
            .print-avoid-break { break-inside: avoid; }
            .print-shadow-none { box-shadow: none !important; }
            .print-border { border-color: #cbd5e1 !important; }
            .print-no-gradient { background: #fff !important; color: #172033 !important; }
            .print-no-gradient * { color: #172033 !important; }
            details > summary { list-style: none; }
            details > summary::-webkit-details-marker { display: none; }
        }
    </style>

    <div class="ltia-packet space-y-5 wrap-anywhere" data-document-workspace>
        <dialog data-draft-dialog class="print-hidden m-auto h-[90vh] w-[min(70rem,96vw)] rounded-xl bg-white p-3 shadow-xl backdrop:bg-slate-900/40">
            <div class="flex flex-wrap items-center gap-2 pb-3"><h3 data-draft-heading class="mr-auto text-sm font-semibold">Saved packet preview</h3><select data-draft-instance aria-label="Document instance" class="max-w-56 text-xs"></select><select data-draft-language aria-label="Draft language" class="text-xs"><option value="en">English</option><option value="ceb">Cebuano</option></select><button type="button" data-draft-print class="rounded-lg bg-[#800000] px-3 py-1 text-xs text-white">Print</button><button type="button" data-document-close class="rounded-lg border px-3 py-1 text-xs">Close</button></div>
            <iframe data-draft-frame title="Saved LTIA document preview" class="h-[calc(100%_-_4rem)] min-h-96 w-full border" sandbox="allow-same-origin allow-modals"></iframe>
        </dialog>

        <div class="print-hidden flex flex-wrap items-center justify-between gap-3">
            <a href="{{ route('official-book.index', ['year' => $presentation->assessment_year]) }}" class="rounded-lg border bg-white px-3 py-2 text-sm">View current year's Official Book</a>
            <a href="{{ route('annual-presentations.index') }}" class="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm font-semibold text-slate-700 transition hover:border-rose-300 hover:bg-rose-50 hover:text-[#800000]">
                <svg aria-hidden="true" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m15 18-6-6 6-6M9 12h11" /></svg>
                All packets
            </a>
            <a href="{{ route('annual-presentations.show', [$presentation, 'print' => 1]) }}" @if($printPacket) onclick="window.print(); return false;" @endif class="inline-flex items-center gap-2 rounded-lg bg-[#800000] px-4 py-2.5 text-sm font-bold text-white shadow-sm transition hover:bg-[#650000]">
                <svg aria-hidden="true" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M7 8V3h10v5M7 17H5a2 2 0 0 1-2-2v-4a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v4a2 2 0 0 1-2 2h-2M7 14h10v7H7z" /></svg>
                Print / Save as PDF
            </a>
        </div>

        <header class="overflow-hidden rounded-2xl border border-rose-200 bg-white shadow-sm print-shadow-none print-border">
            <div class="bg-gradient-to-r from-[#4c001c] via-[#800000] to-[#a4103a] px-5 py-6 text-white print-no-gradient sm:px-7">
                <p class="text-center text-xs font-bold uppercase tracking-[0.18em] text-amber-200">{{ $snapshot['barangay']['name'] ?? config('barangay.name') }}</p>
                <h1 class="mt-2 text-center text-2xl font-bold sm:text-3xl">{{ $presentation->title }}</h1>
                <p class="mt-2 text-center text-sm text-rose-100">LTIA annual case presentation &middot; Assessment year {{ $presentation->assessment_year }}</p>
            </div>
            <div class="grid gap-3 border-t border-rose-100 bg-rose-50/50 p-4 sm:grid-cols-3 sm:px-7">
                <div><p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Prepared by</p><p class="mt-1 text-sm font-semibold text-slate-900">{{ $presentation->preparer?->name ?? 'Account no longer available' }}</p></div>
                <div><p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Packet saved</p><p class="mt-1 text-sm font-semibold text-slate-900">{{ $presentation->created_at->format('F d, Y g:i A') }}</p></div>
                <div><p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Records captured</p><p class="mt-1 text-sm font-semibold text-slate-900">{{ isset($snapshot['generated_at']) ? date('F d, Y g:i A', strtotime($snapshot['generated_at'])) : 'At packet creation' }}</p></div>
            </div>
        </header>

        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm print-shadow-none print-border">
            <div class="flex flex-wrap items-end justify-between gap-2">
                <div>
                    <p class="text-xs font-bold uppercase tracking-[0.16em] text-[#800000]">At a glance</p>
                    <h2 class="mt-1 text-xl font-bold text-slate-900">Annual case summary</h2>
                </div>
                <p class="text-xs text-slate-500">Complaints filed January 1 through December 31, {{ $presentation->assessment_year }}</p>
            </div>
            <div class="mt-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                @foreach([
                    ['label' => 'Cases in packet', 'value' => $summary['total_cases'] ?? 0, 'tone' => 'border-slate-200 bg-slate-50', 'dot' => 'bg-slate-500'],
                    ['label' => 'Resolved', 'value' => $summary['resolved_cases'] ?? 0, 'tone' => 'border-emerald-200 bg-emerald-50', 'dot' => 'bg-emerald-600'],
                    ['label' => 'Unresolved', 'value' => $summary['unresolved_cases'] ?? 0, 'tone' => 'border-red-200 bg-red-50', 'dot' => 'bg-red-600'],
                    ['label' => 'No recorded outcome', 'value' => $summary['pending_or_in_progress_cases'] ?? 0, 'tone' => 'border-amber-200 bg-amber-50', 'dot' => 'bg-amber-500'],
                ] as $card)
                    <div class="flex items-center justify-between gap-3 rounded-xl border p-4 {{ $card['tone'] }} print-avoid-break">
                        <div><p class="text-xs font-semibold text-slate-600">{{ $card['label'] }}</p><p class="mt-1 text-3xl font-extrabold tracking-tight text-slate-900">{{ $card['value'] }}</p></div>
                        <span class="grid size-9 place-items-center rounded-full bg-white"><span class="size-3 rounded-full {{ $card['dot'] }}"></span></span>
                    </div>
                @endforeach
            </div>

            @if(!empty($summary['categories']))
                <div class="mt-5 border-t border-slate-100 pt-4">
                    <h3 class="text-sm font-bold text-slate-900">Cases by category</h3>
                    <div class="mt-2 flex flex-wrap gap-2">
                        @foreach($summary['categories'] as $category => $count)
                            <span class="inline-flex items-center gap-2 rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm text-slate-700"><span>{{ $category }}</span><strong class="rounded-md bg-rose-50 px-1.5 py-0.5 text-xs text-[#800000]">{{ $count }}</strong></span>
                        @endforeach
                    </div>
                </div>
            @endif
        </section>

        @if(filled($presentation->performance_highlights))
            <section class="rounded-2xl border border-amber-200 bg-amber-50 p-5 print-avoid-break print-shadow-none">
                <div class="flex items-start gap-3">
                    <span class="grid size-9 shrink-0 place-items-center rounded-xl bg-white text-amber-700">
                        <svg aria-hidden="true" class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m12 3 2.8 5.7 6.2.9-4.5 4.4 1.1 6.2-5.6-3-5.6 3 1.1-6.2L3 9.6l6.2-.9L12 3Z" /></svg>
                    </span>
                    <div><h2 class="font-bold text-amber-950">Performance highlights</h2><p class="mt-2 whitespace-pre-line text-sm leading-6 text-amber-950">{{ $presentation->performance_highlights }}</p></div>
                </div>
            </section>
        @endif

        <section id="case-register" class="scroll-mt-24 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm print-shadow-none print-border">
            <div class="flex flex-wrap items-end justify-between gap-2 border-b border-slate-200 px-5 py-4">
                <div><p class="text-xs font-bold uppercase tracking-[0.16em] text-[#800000]">Register</p><h2 class="mt-1 text-xl font-bold text-slate-900">List of cases</h2></div>
                <p class="text-xs text-slate-500">{{ $pages->total() }} {{ \Illuminate\Support\Str::plural('case', $pages->total()) }} in this snapshot</p>
            </div>
            @unless($printPacket)
                <nav aria-label="Case register pages" class="print-hidden flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 px-4 py-2.5">
                    <p class="text-xs text-slate-600">Showing {{ $pages->firstItem() ?? 0 }}–{{ $pages->lastItem() ?? 0 }} of {{ $pages->total() }} cases</p>
                    <div class="flex items-center gap-1">
                        @if($pages->onFirstPage())<span aria-disabled="true" aria-label="Previous page" class="rounded border px-2.5 py-1 text-xs text-slate-400">←</span>@else<a href="{{ $pages->previousPageUrl() }}" aria-label="Previous page" class="rounded border px-2.5 py-1 text-xs text-[#800000]">←</a>@endif
                        @foreach($pages->getUrlRange(max(1, $pages->currentPage() - 2), min($pages->lastPage(), $pages->currentPage() + 2)) as $number => $url)
                            @if($number === $pages->currentPage())<span aria-current="page" class="rounded bg-[#800000] px-2.5 py-1 text-xs font-semibold text-white">{{ $number }}</span>@else<a href="{{ $url }}" class="rounded border px-2.5 py-1 text-xs text-slate-700">{{ $number }}</a>@endif
                        @endforeach
                        @if($pages->hasMorePages())<a href="{{ $pages->nextPageUrl() }}" aria-label="Next page" class="rounded border px-2.5 py-1 text-xs text-[#800000]">→</a>@else<span aria-disabled="true" aria-label="Next page" class="rounded border px-2.5 py-1 text-xs text-slate-400">→</span>@endif
                    </div>
                </nav>
            @endunless
            <div class="overflow-x-auto">
                <table class="w-full min-w-[900px] border-collapse text-left text-sm">
                    <thead class="bg-rose-50 text-xs uppercase tracking-wide text-slate-600">
                        <tr><th class="px-4 py-3">No.</th><th class="px-4 py-3">Case</th><th class="px-4 py-3">Category</th><th class="px-4 py-3">Complaint date</th><th class="px-4 py-3">Outcome</th><th class="px-4 py-3">Outcome date</th><th class="px-4 py-3">Status</th></tr>
                    </thead>
                    <tbody>
                        @forelse($visibleCases as $case)
                            <tr class="border-t border-slate-100 align-top even:bg-slate-50/60">
                                <td class="px-4 py-3 text-slate-500">{{ str_pad((string) ($offset + $loop->iteration), 2, '0', STR_PAD_LEFT) }}</td>
                                <td class="px-4 py-3"><a href="{{ route('annual-presentations.show', [$presentation, 'page' => $pages->currentPage(), 'case_position' => $offset + $loop->iteration]) }}#case-details" @if($casePosition === $offset + $loop->iteration) aria-current="true" @endif class="font-semibold text-[#800000] hover:underline">{{ $case['case_number'] }}</a><span class="mt-0.5 block font-medium text-slate-800">{{ $case['title'] }}</span></td>
                                <td class="px-4 py-3">{{ $case['category'] }}</td>
                                <td class="px-4 py-3">{{ $case['complaint_date'] ? date('M d, Y', strtotime($case['complaint_date'])) : 'Not recorded' }}</td>
                                <td class="px-4 py-3">{{ $case['outcome_label'] ?? 'No recorded outcome' }}</td>
                                <td class="px-4 py-3">{{ !empty($case['outcome_date']) ? date('M d, Y', strtotime($case['outcome_date'])) : 'Not recorded' }}</td>
                                <td class="px-4 py-3"><span class="inline-flex rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-700">{{ $case['case_status'] }}{{ $case['archived'] ? ' &middot; Archived' : '' }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="px-4 py-10 text-center text-slate-500">No cases were recorded for this year.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
        <div class="flex items-center gap-3 px-1 pt-1">
            <span class="grid size-8 place-items-center rounded-lg bg-[#800000] text-xs font-extrabold text-white">FILES</span>
            <div><h2 class="font-bold text-slate-900">Case details</h2><p class="text-xs text-slate-600">Recorded information and supporting activity for each case in this packet.</p></div>
        </div>

        @unless($printPacket)
            @if($caseCount > 0)
                <nav aria-label="Case document navigation" class="print-hidden flex items-center justify-between rounded-xl border border-slate-200 bg-white p-3">
                    @if($casePosition > 1)<a rel="prev" href="{{ route('annual-presentations.show', [$presentation, 'page' => $pages->currentPage(), 'case_position' => $casePosition - 1]) }}#case-details" aria-label="Previous case" class="rounded-lg border px-3 py-2 text-lg text-[#800000]">←</a>@else<span aria-disabled="true" aria-label="Previous case" class="rounded-lg border px-3 py-2 text-lg text-slate-300">←</span>@endif
                    <span class="text-sm font-semibold text-slate-700">Case {{ $casePosition }} of {{ $caseCount }} <span class="font-normal">· {{ $detailCases[0]['case_number'] }} · {{ $detailCases[0]['title'] }} · {{ $detailCases[0]['category'] }} · {{ $detailCases[0]['outcome_label'] ?? $detailCases[0]['case_status'] }}</span></span>
                    @if($casePosition < $caseCount)<a rel="next" href="{{ route('annual-presentations.show', [$presentation, 'page' => $pages->currentPage(), 'case_position' => $casePosition + 1]) }}#case-details" aria-label="Next case" class="rounded-lg border px-3 py-2 text-lg text-[#800000]">→</a>@else<span aria-disabled="true" aria-label="Next case" class="rounded-lg border px-3 py-2 text-lg text-slate-300">→</span>@endif
                </nav>
            @endif
        @endunless
        <div id="case-details"></div>
        @foreach($detailCases as $case)
            @php
$visibleHistory = collect($case['history'])->reject(fn ($event) => ! auth()->user()->hasRole('Administrator') && str_contains(strtolower($event['action']), ' revision '))->values();
@endphp
            @php
$visibleDocuments = collect($case['documents']);
@endphp
            @unless(auth()->user()->hasRole('Administrator'))
                @php
$visibleDocuments = $visibleDocuments->sortByDesc('revision')->unique(fn ($document) => $document['revision_series'] ?? $document['type'])->sortBy(fn ($document) => $document['type'])->values();
@endphp
            @endunless
            <article class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm print-page-break print-shadow-none print-border">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-rose-100 bg-rose-50/60 px-5 py-4">
                    <div class="flex min-w-0 items-start gap-3">
                        <span data-packet-case-number class="grid size-10 shrink-0 place-items-center rounded-xl bg-[#800000] text-xs font-bold text-white">{{ str_pad((string) ($printPacket ? $loop->iteration : $casePosition), 2, '0', STR_PAD_LEFT) }}</span>
                        <div class="min-w-0">
                            <p class="text-xs font-bold uppercase tracking-[0.14em] text-[#800000]">{{ $case['case_number'] }}</p>
                            <h3 class="mt-0.5 text-lg font-bold leading-snug text-slate-900">{{ $case['title'] }}</h3>
                            <p class="mt-1 text-sm text-slate-600">{{ $case['category'] }} &middot; Filed {{ $case['complaint_date'] ? date('M d, Y', strtotime($case['complaint_date'])) : 'date not recorded' }}</p>
                        </div>
                    </div>
                    <span class="rounded-full border border-slate-200 bg-white px-3 py-1.5 text-xs font-bold text-slate-700">{{ $case['outcome_label'] ?? $case['case_status'] }}</span>
                </div>

                <div class="space-y-5 p-5">
                    <section class="case-detail-summary grid gap-3 sm:grid-cols-2">
                        @foreach([
                            ['label' => 'Registered by', 'value' => $case['registered_by']],
                            ['label' => 'Incident date', 'value' => $case['incident_date'] ? date('M d, Y', strtotime($case['incident_date'])) : 'Not recorded'],
                        ] as $detail)
                            <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-3"><p class="text-xs font-semibold uppercase tracking-wide text-slate-500">{{ $detail['label'] }}</p><p class="mt-1 text-sm font-semibold text-slate-900">{{ $detail['value'] }}</p></div>
                        @endforeach
                        <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-3">
                            <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">First recorded hearing</p>
                            <p class="mt-1 text-sm font-semibold text-slate-900">{{ $case['first_recorded_hearing_at'] ? date('M d, Y g:i A', strtotime($case['first_recorded_hearing_at'])) : 'No hearing recorded' }}</p>
                            <p class="mt-1 text-xs text-slate-500">This is the first hearing in BCMS and may not be the official initial-confrontation date.</p>
                        </div>
                        @php
                            $latestRecordedHearing = collect($case['hearings'] ?? [])->pluck('date')->filter()->sort()->last();
                        @endphp
                        <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-3">
                            <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Latest recorded hearing</p>
                            <p class="mt-1 text-sm font-semibold text-slate-900">{{ $latestRecordedHearing ? date('M d, Y g:i A', strtotime($latestRecordedHearing)) : 'No hearing recorded' }}</p>
                            <p class="mt-1 text-xs text-slate-500">Latest hearing entry in this snapshot; this does not confirm the final hearing.</p>
                        </div>
                        @if($case['closed_at'])
                            <p class="text-xs text-slate-500 sm:col-span-2">Closed {{ date('M d, Y g:i A', strtotime($case['closed_at'])) }}</p>
                        @endif
                    </section>

                    <div class="case-detail-pair grid gap-3 sm:grid-cols-2">
                        <section class="rounded-xl border border-slate-200 p-4">
                            <h4 class="text-sm font-bold text-slate-900">Parties</h4>
                            @if(count($case['parties']))
                                <ul class="mt-3 divide-y divide-slate-100">
                                    @foreach($case['parties'] as $party)
                                        <li class="flex flex-wrap justify-between gap-x-4 gap-y-1 py-2 first:pt-0 last:pb-0 text-sm"><span class="text-slate-500">{{ ucfirst($party['role']) }}</span><strong class="text-right text-slate-900">{{ $party['name'] }}</strong></li>
                                    @endforeach
                                </ul>
                            @else
                                <p class="mt-2 text-sm text-slate-500">No party details recorded.</p>
                            @endif
                        </section>
                        <section class="rounded-xl border border-slate-200 p-4">
                            <h4 class="text-sm font-bold text-slate-900">Requested action</h4>
                            <p class="mt-2 whitespace-pre-line text-sm leading-6 text-slate-700">{{ $case['requested_relief'] ?: 'No requested action recorded.' }}</p>
                        </section>
                    </div>

                    <section class="rounded-xl border border-slate-200 p-4">
                        <h4 class="text-sm font-bold text-slate-900">Complaint narrative</h4>
                        <p class="mt-2 whitespace-pre-line text-sm leading-6 text-slate-700">{{ $case['complaint_description'] ?: 'No complaint narrative recorded.' }}</p>
                    </section>

                    @if(count($case['hearings']))
                        <section>
                            <div class="flex items-center justify-between gap-2"><h4 class="text-sm font-bold text-slate-900">Hearings</h4><span class="text-xs text-slate-500">{{ count($case['hearings']) }} recorded</span></div>
                            <div class="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-4">
                                @foreach($case['hearings'] as $hearing)
                                    <div class="flex flex-wrap items-center justify-between gap-3 p-3 text-sm">
                                        <div><p class="font-semibold text-slate-900">{{ $hearing['type'] }}</p><p class="mt-0.5 text-xs text-slate-600">{{ $hearing['date'] ? date('M d, Y g:i A', strtotime($hearing['date'])) : 'Date not recorded' }}</p></div>
                                        <span class="rounded-full bg-blue-50 px-2.5 py-1 text-xs font-semibold text-blue-800">{{ $hearing['status'] }}</span>
                                    </div>
                                @endforeach
                            </div>
                        </section>
                    @endif

                    @if($case['resolution'])
                        <section class="rounded-xl border border-emerald-200 bg-emerald-50/70 p-4 print-avoid-break">
                            <div class="flex flex-wrap items-center justify-between gap-2"><h4 class="text-sm font-bold text-emerald-950">Resolution record</h4><span class="rounded-full bg-white px-2.5 py-1 text-xs font-semibold text-emerald-800">{{ $case['resolution']['successful_settlement'] ? 'Resolved' : 'Unresolved' }}</span></div>
                            <p class="mt-1 text-xs text-emerald-900">{{ $case['resolution']['successful_settlement'] ? 'Settled on' : 'Outcome recorded on' }} {{ $case['resolution']['settlement_date'] ? date('M d, Y', strtotime($case['resolution']['settlement_date'])) : 'date not recorded' }}</p>
                            @foreach([
                                'Agreement' => $case['resolution']['settlement_agreement'],
                                'Final record' => $case['resolution']['final_resolution'],
                                'Unresolved reason' => $case['resolution']['unresolved_reason'],
                                'Remarks' => $case['resolution']['remarks'],
                            ] as $label => $text)
                                @if(filled($text))<div class="mt-3 border-t border-emerald-200/70 pt-2"><p class="text-xs font-bold uppercase tracking-wide text-emerald-900">{{ $label }}</p><p class="mt-1 whitespace-pre-line text-sm leading-6 text-slate-800">{{ $text }}</p></div>@endif
                            @endforeach
                        </section>
                    @endif

                    @if(count($case['outcomes']))
                        <section class="rounded-xl border border-slate-200 bg-slate-50 p-4 print-avoid-break">
                            <h4 class="text-sm font-bold text-slate-900">Recorded outcomes</h4>
                            <ul class="mt-2 space-y-2 text-sm text-slate-700">
                                @foreach($case['outcomes'] as $outcome)<li><strong>{{ $outcome['date'] ? date('M d, Y', strtotime($outcome['date'])) : 'Date not recorded' }}:</strong> {{ $outcome['reason'] }}</li>@endforeach
                            </ul>
                        </section>
                    @endif

                    @if(count($case['referrals']))
                        <section><h4 class="text-sm font-bold text-slate-900">Referrals</h4><div class="mt-2 space-y-2">
                            @foreach($case['referrals'] as $referral)
                                <div class="rounded-xl border border-slate-200 p-3 text-sm"><div class="flex flex-wrap justify-between gap-2"><strong>{{ $referral['office'] }}</strong><span class="text-xs text-slate-500">{{ $referral['date'] ?? 'Date not recorded' }}</span></div><p class="mt-1 text-xs text-slate-600">{{ $referral['status'] }}{{ $referral['reference_number'] ? ' &middot; Ref. '.$referral['reference_number'] : '' }}</p>@if(filled($referral['remarks']))<p class="mt-2 text-sm text-slate-700">{{ $referral['remarks'] }}</p>@endif</div>
                            @endforeach
                        </div></section>
                    @endif

                    @if(auth()->user()->hasRole('Administrator') || auth()->user()->hasRole('Barangay Secretary'))
                        <section>
                            <div class="flex flex-wrap items-center justify-between gap-2"><h4 class="text-sm font-bold text-slate-900">Prepared documents and drafts</h4><a class="print-hidden text-xs font-semibold text-[#800000] underline" href="{{ route('cases.show', $case['case_id']) }}">Open live case record</a></div>
                            @php
                                $packetCaseIndex = $printPacket ? $loop->index : $casePosition - 1;
                                $applicableDocuments = collect(app(\App\Services\AnnualPacketDocuments::class)->catalog($case));
                            @endphp
                            @foreach(['Applicable Documents' => false, 'Historical Documents' => true] as $groupLabel => $historicalGroup)
                            @if($applicableDocuments->where('historical', $historicalGroup)->isNotEmpty())
                            <h5 class="mt-3 text-sm font-semibold text-slate-700">{{ $groupLabel }}</h5>
                            @if($historicalGroup)<p class="mt-1 text-xs text-slate-500">Saved documents retained from other proceedings; not currently applicable.</p>@endif
                            <div class="mt-2 grid auto-rows-fr grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-4">
                                @foreach($applicableDocuments->where('historical', $historicalGroup) as $documentIndex => $document)
                                    <section data-snapshot-document class="flex min-w-0 flex-col rounded-xl border border-slate-200 bg-white p-3">
                                        <h5 class="text-sm font-semibold">{{ $document['label'] }}</h5>
                                        @if(in_array($document['type'], ['notice', 'conciliation_notice'], true))<p class="mt-1 text-xs text-slate-500">{{ $document['type'] === 'notice' ? 'KP Form 8' : 'KP Form 12' }}</p>@endif
                                        <span class="mt-2 text-xs font-medium text-slate-600">{{ $document['status'] === 'Not Prepared' ? 'Not Prepared - '.((in_array($document['type'], ['notice', 'conciliation_notice', 'summons', 'return'], true) && empty($document['hearing_id'])) || ($document['kind'] ?? '') === 'certificate' || ($document['type'] === 'settlement' && empty($case['resolution']['settlement_agreement'])) ? 'Awaiting Information' : 'Auto-filled Draft') : $document['status'] }}</span>
                                        @if(!empty($document['recipient']))<p class="mt-1 text-xs text-slate-500">{{ $document['recipient'] }}</p>@endif
                                        @if(!empty($document['hearing_id']))<p class="mt-1 text-xs text-slate-500">Hearing #{{ $document['hearing_id'] }}</p>@endif
                                        @if(!empty($document['service_id']))<p class="mt-1 text-xs text-slate-500">Service attempt #{{ $document['service_id'] }}</p>@endif
                                        <div class="print-hidden mt-auto flex flex-wrap gap-2 pt-4">
                                            <button type="button" class="rounded-lg border border-[#800000]/20 px-2 py-1 text-xs font-semibold text-[#800000]" data-draft-preview data-draft-fixed-language="{{ !empty($document['captured_html']) ? '1' : '0' }}" data-draft-title="Saved packet document" data-draft-urls="{{ json_encode([['label' => $document['recipient'] ?? 'Saved packet information', 'url' => route('annual-presentations.documents.show', [$presentation, $packetCaseIndex, $documentIndex])]]) }}">Preview</button>
                                            <button type="button" class="rounded-lg bg-[#800000] px-2 py-1 text-xs font-semibold text-white" data-draft-fixed-language="{{ !empty($document['captured_html']) ? '1' : '0' }}" data-packet-print="{{ route('annual-presentations.documents.show', [$presentation, $packetCaseIndex, $documentIndex]) }}">Print</button>
                                            @if(!empty($document['id']) && ($document['kind'] ?? 'document') === 'document')<a class="text-xs text-slate-500 underline" href="{{ route('cases.documents.show', [$case['case_id'], $document['id']]) }}">Open document (live record)</a>@endif
                                        </div>
                                    </section>
                                @endforeach
                            </div>
                            @endif
                            @endforeach
                        </section>
                    @endif

                    @if($visibleHistory->isNotEmpty())
                        <details open class="rounded-xl border border-slate-200 p-4 print-avoid-break">
                            <summary class="cursor-pointer text-sm font-bold text-slate-800">Case history <span class="ml-1 rounded-full bg-slate-100 px-2 py-0.5 text-xs font-semibold">{{ $visibleHistory->count() }}</span></summary>
                            <ol class="mt-3 space-y-2 border-l-2 border-rose-100 pl-4 text-sm">
                                @foreach($visibleHistory as $event)
                                    <li class="relative"><span class="absolute -left-[21px] top-1.5 size-2 rounded-full bg-[#800000]"></span><p class="font-medium text-slate-800">{{ $event['action'] }}</p><p class="mt-0.5 text-xs text-slate-500">{{ $event['date'] ? date('M d, Y g:i A', strtotime($event['date'])) : '' }} &middot; {{ $event['recorded_by'] }}</p></li>
                                @endforeach
                            </ol>
                        </details>
                    @endif
                </div>
            </article>
        @endforeach

        <aside class="flex gap-3 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm leading-6 text-amber-950 print-avoid-break print-shadow-none">
            <svg aria-hidden="true" class="mt-0.5 size-5 shrink-0 text-amber-700" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 9v4m0 4h.01M10.3 3.9 2.5 17.4A1.8 1.8 0 0 0 4 20h16a1.8 1.8 0 0 0 1.5-2.6L13.7 3.9a2 2 0 0 0-3.4 0Z" /></svg>
            <div><h2 class="font-bold">Check supporting evidence before the meeting</h2><p class="mt-1">The current DILG checklist may require official forms, a Lupon profile, meeting minutes and attendance, photos, proof of settlement compliance, transmittal letters, or other attachments. The Official Book of Cases can record confirmed execution and compliance events when included; verify the supporting evidence separately. Confirm the current list with your DILG office; this packet does not claim the submission is complete.</p></div>
        </aside>

        <footer class="border-t border-slate-200 py-3 text-center text-xs text-slate-500">BCMS saved presentation snapshot &middot; Confidential case records &middot; Confirm current DILG requirements before submission</footer>
        @if(array_key_exists('official_book', $snapshot))
            <details class="rounded-xl border bg-white p-4 print-page-break" @if($printPacket) open @endif>
                <summary class="cursor-pointer font-semibold">Saved Official Book of Cases snapshot</summary>
                <div class="book-snapshot overflow-x-auto text-xs">
                    @include('official-book._print-tables', ['entries' => $snapshot['official_book'], 'period' => 'Assessment year '.$presentation->assessment_year])
                </div>
            </details>
        @endif
    </div>
    @if($printPacket)
        <script>window.addEventListener('load', () => window.print(), { once: true });</script>
    @else
        <script>
            (() => {
                const storageKey = `ltia-scroll:${window.location.pathname}`;
                history.scrollRestoration = 'manual';

                document.addEventListener('click', (event) => {
                    const link = event.target.closest('a[href]');
                    if (!link || link.target || event.defaultPrevented || event.button !== 0) {
                        return;
                    }

                    const destination = new URL(link.href, window.location.href);
                    if (destination.origin !== window.location.origin || destination.pathname !== window.location.pathname) {
                        return;
                    }

                    sessionStorage.setItem(storageKey, JSON.stringify({
                        scrollY: window.scrollY,
                        destination: `${destination.pathname}${destination.search}${destination.hash}`,
                    }));
                }, true);

                window.addEventListener('pageshow', () => {
                    const saved = sessionStorage.getItem(storageKey);
                    if (!saved) {
                        return;
                    }

                    sessionStorage.removeItem(storageKey);
                    try {
                        const position = JSON.parse(saved);
                        if (`${window.location.pathname}${window.location.search}${window.location.hash}` !== position.destination) {
                            return;
                        }

                        requestAnimationFrame(() => window.scrollTo({ top: position.scrollY, behavior: 'auto' }));
                    } catch {
                        sessionStorage.removeItem(storageKey);
                    }
                });
            })();
        </script>
    @endif
@endsection
