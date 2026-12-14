@extends('layouts.app')

@section('content')
    <div class="space-y-5">
        @can('manageRecords', \App\Models\AnnualCasePresentation::class)
            <div class="flex justify-end"><a href="{{ route('admin.ltia-packets.index') }}" class="rounded-lg border border-[#800000]/20 bg-white px-3 py-2 text-sm font-semibold text-[#800000]">Manage LTIA Packets</a></div>
        @endcan
        <section class="overflow-hidden rounded-2xl border border-rose-200 bg-white shadow-sm">
            <div class="bg-gradient-to-r from-[#4c001c] via-[#800000] to-[#a4103a] px-5 py-6 text-white sm:px-7">
                <p class="text-xs font-bold uppercase tracking-[0.2em] text-amber-200">DILG annual preparation</p>
                <div class="mt-2 flex flex-wrap items-end justify-between gap-4">
                    <div class="max-w-3xl">
                        <h1 class="text-2xl font-bold sm:text-3xl">LTIA presentation packets</h1>
                        <p class="mt-2 text-sm leading-6 text-rose-100">Prepare, save, and reopen the barangay's annual case records for a Lupong Tagapamayapa Incentives Awards review.</p>
                    </div>
                    <div class="rounded-xl border border-white/20 bg-white/10 px-4 py-3 text-sm text-rose-50">
                        <span class="block text-xs font-semibold uppercase tracking-wide text-amber-200">Assessment year</span>
                        <span class="mt-1 block text-lg font-bold">{{ $currentYear }}</span>
                    </div>
                </div>
            </div>
            <div class="grid gap-3 border-t border-rose-100 bg-rose-50/60 p-4 sm:grid-cols-3 sm:p-5">
                @foreach([
                    ['number' => '01', 'title' => 'Choose a year', 'copy' => 'Select the complaint year you are preparing.'],
                    ['number' => '02', 'title' => 'Save a snapshot', 'copy' => 'BCMS captures the saved case details at that moment.'],
                    ['number' => '03', 'title' => 'Present or print', 'copy' => 'Reopen the packet to review it or print / save as PDF.'],
                ] as $step)
                    <div class="flex gap-3 rounded-xl border border-rose-100 bg-white p-3">
                        <span class="grid size-8 shrink-0 place-items-center rounded-lg bg-amber-100 text-xs font-extrabold text-[#800000]">{{ $step['number'] }}</span>
                        <div>
                            <h2 class="text-sm font-bold text-slate-900">{{ $step['title'] }}</h2>
                            <p class="mt-0.5 text-xs leading-5 text-slate-600">{{ $step['copy'] }}</p>
                        </div>
                    </div>
                @endforeach
            </div>
        </section>

        <div class="grid items-start gap-5 xl:grid-cols-[minmax(320px,0.82fr)_minmax(0,1.18fr)]">
            <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-100 px-5 py-4">
                    <p class="text-xs font-bold uppercase tracking-[0.16em] text-[#800000]">New packet</p>
                    <h2 class="mt-1 text-xl font-bold text-slate-900">Create a saved packet</h2>
                    <p class="mt-1 text-sm leading-5 text-slate-600">Case records are copied into a fixed snapshot. Later edits to cases will not change this saved packet.</p>
                </div>

                <form method="POST" action="{{ route('annual-presentations.store') }}" class="space-y-4 p-5">
                    @csrf
                    <label class="block text-sm font-semibold text-slate-700">
                        Complaint year
                        <input type="number" name="assessment_year" min="2000" max="{{ $currentYear }}" value="{{ old('assessment_year', $currentYear) }}" required class="mt-1.5 block w-full rounded-lg border border-slate-300 px-3 py-2.5 font-normal focus:border-[#800000] focus:ring-[#800000]">
                        <span class="mt-1 block text-xs font-normal text-slate-500">This selects cases by the complaint date recorded in BCMS.</span>
                        @error('assessment_year')<span class="mt-1 block text-xs font-normal text-red-700">{{ $message }}</span>@enderror
                    </label>
                    <label class="block text-sm font-semibold text-slate-700">
                        Packet name <span class="font-normal text-slate-500">(optional)</span>
                        <input type="text" name="title" maxlength="160" value="{{ old('title') }}" placeholder="LTIA annual case presentation" class="mt-1.5 block w-full rounded-lg border border-slate-300 px-3 py-2.5 font-normal focus:border-[#800000] focus:ring-[#800000]">
                        @error('title')<span class="mt-1 block text-xs font-normal text-red-700">{{ $message }}</span>@enderror
                    </label>
                    <label class="block text-sm font-semibold text-slate-700">
                        Performance highlights <span class="font-normal text-slate-500">(optional)</span>
                        <textarea name="performance_highlights" rows="4" maxlength="10000" placeholder="Enter confirmed accomplishments or notes to present." class="mt-1.5 block w-full rounded-lg border border-slate-300 px-3 py-2.5 font-normal focus:border-[#800000] focus:ring-[#800000]">{{ old('performance_highlights') }}</textarea>
                        @error('performance_highlights')<span class="mt-1 block text-xs font-normal text-red-700">{{ $message }}</span>@enderror
                    </label>
                    <button class="inline-flex w-full items-center justify-center gap-2 rounded-lg bg-[#800000] px-4 py-3 text-sm font-bold text-white shadow-sm transition hover:bg-[#650000] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#800000] sm:w-auto">
                        <svg aria-hidden="true" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M12 5v14m-7-7h14" /></svg>
                        Build and save packet
                    </button>
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="include_official_book" value="1" @checked(old('include_official_book'))>Include Official Book of Cases snapshot</label>
                    <a class="block text-sm text-[#750B29] underline" href="{{ route('official-book.index', ['year' => $currentYear]) }}">View current Official Book of Cases</a>
                </form>
            </section>

            <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-4">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-[0.16em] text-[#800000]">Packet library</p>
                        <h2 class="mt-1 text-xl font-bold text-slate-900">Saved packets</h2>
                        <p class="mt-1 text-sm text-slate-600">Packets stay available here after you close and reopen BCMS.</p>
                    </div>
                    <span class="inline-flex items-center gap-2 rounded-full bg-amber-100 px-3 py-1.5 text-sm font-bold text-amber-950">
                        <span class="size-2 rounded-full bg-amber-500"></span>{{ $presentations->count() }} {{ \Illuminate\Support\Str::plural('packet', $presentations->count()) }}
                    </span>
                </div>

                @if($presentations->isEmpty())
                    <div class="p-5">
                        <div class="rounded-xl border border-dashed border-slate-300 bg-slate-50 px-5 py-10 text-center">
                            <span class="mx-auto grid size-12 place-items-center rounded-2xl bg-rose-100 text-[#800000]">
                                <svg aria-hidden="true" class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M6 3h9l4 4v14H6a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2Z M14 3v5h5M8 13h8m-8 4h8" /></svg>
                            </span>
                            <h3 class="mt-3 font-bold text-slate-900">No saved packets yet</h3>
                            <p class="mx-auto mt-1 max-w-sm text-sm leading-5 text-slate-600">Choose a complaint year and build a packet. You can return here to reopen it later.</p>
                        </div>
                    </div>
                @else
                    <div class="divide-y divide-slate-100">
                        @foreach($presentations as $presentation)
                            <a href="{{ route('annual-presentations.show', $presentation) }}" class="group flex flex-wrap items-center justify-between gap-4 px-5 py-4 transition hover:bg-rose-50/60 focus-visible:bg-rose-50/60 focus-visible:outline-2 focus-visible:outline-inset focus-visible:outline-[#800000]">
                                <span class="flex min-w-0 items-start gap-3">
                                    <span class="grid size-11 shrink-0 place-items-center rounded-xl border border-amber-200 bg-amber-50 text-sm font-extrabold text-[#800000]">{{ substr((string) $presentation->assessment_year, -2) }}</span>
                                    <span class="min-w-0">
                                        <span class="block truncate font-bold text-slate-900 group-hover:text-[#800000]">{{ $presentation->title }}</span>
                                        <span class="mt-1 flex flex-wrap gap-x-3 gap-y-1 text-xs text-slate-600">
                                            <span>Year {{ $presentation->assessment_year }}</span>
                                            <span>{{ $presentation->total_cases ?? 0 }} cases</span>
                                            <span>Saved {{ $presentation->created_at->format('M d, Y g:i A') }}</span>
                                        </span>
                                        <span class="mt-1 block text-xs text-slate-500">Prepared by {{ $presentation->preparer?->name ?? 'Account no longer available' }}</span>
                                    </span>
                                </span>
                                <span class="inline-flex items-center gap-2 rounded-lg border border-rose-200 bg-white px-3 py-2 text-sm font-semibold text-[#800000] group-hover:border-[#800000] group-hover:bg-[#800000] group-hover:text-white">
                                    Open packet
                                    <svg aria-hidden="true" class="size-4 transition group-hover:translate-x-0.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14m-6-6 6 6-6 6" /></svg>
                                </span>
                            </a>
                        @endforeach
                    </div>
                @endif
            </section>
        </div>

        <aside class="flex gap-3 rounded-xl border border-blue-200 bg-blue-50 p-4 text-sm leading-5 text-blue-950">
            <svg aria-hidden="true" class="mt-0.5 size-5 shrink-0 text-blue-700" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 11v5m0-8h.01"/></svg>
            <p><strong>Preparation aid:</strong> This is a BCMS case-record packet, not an official DILG form or score. Confirm the current assessment checklist and submission format with your assigned DILG office.</p>
        </aside>
    </div>
@endsection
