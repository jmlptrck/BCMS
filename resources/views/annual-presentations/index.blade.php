@extends('layouts.app')

@section('content')
    <div class="space-y-5">
        <section class="rounded-2xl border border-rose-200 bg-gradient-to-r from-[#800000] to-[#a4103a] p-5 text-white shadow-lg">
            <p class="text-xs font-semibold tracking-[0.2em] text-amber-200">ANNUAL CASE RECORDS</p>
            <div class="mt-2 flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-bold">LTIA Presentation Packets</h1>
                    <p class="mt-1 max-w-3xl text-sm text-rose-100">Save a year’s case records in one place and reopen the packet when you prepare for the DILG review.</p>
                </div>
            </div>
        </section>

        <div class="grid gap-5 lg:grid-cols-[minmax(0,0.85fr)_minmax(0,1.15fr)]">
            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <h2 class="text-lg font-bold text-slate-900">Create a saved packet</h2>
                <p class="mt-1 text-sm text-slate-600">BCMS copies the selected year’s case records, hearings, outcomes, referrals, case history, and prepared document list into a saved snapshot.</p>

                <form method="POST" action="{{ route('annual-presentations.store') }}" class="mt-4 space-y-4">
                    @csrf
                    <label class="block text-sm font-semibold text-slate-700">
                        Assessment year
                        <input type="number" name="assessment_year" min="2000" max="{{ $currentYear }}" value="{{ old('assessment_year', $currentYear) }}" required class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 font-normal focus:border-[#800000] focus:ring-[#800000]">
                        @error('assessment_year')<span class="mt-1 block text-xs font-normal text-red-700">{{ $message }}</span>@enderror
                    </label>
                    <label class="block text-sm font-semibold text-slate-700">
                        Packet title <span class="font-normal text-slate-500">(optional)</span>
                        <input type="text" name="title" maxlength="160" value="{{ old('title') }}" placeholder="LTIA Annual Case Presentation" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 font-normal focus:border-[#800000] focus:ring-[#800000]">
                        @error('title')<span class="mt-1 block text-xs font-normal text-red-700">{{ $message }}</span>@enderror
                    </label>
                    <label class="block text-sm font-semibold text-slate-700">
                        Performance highlights <span class="font-normal text-slate-500">(optional)</span>
                        <textarea name="performance_highlights" rows="4" maxlength="10000" placeholder="Add confirmed accomplishments or notes for the presentation." class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 font-normal focus:border-[#800000] focus:ring-[#800000]">{{ old('performance_highlights') }}</textarea>
                        @error('performance_highlights')<span class="mt-1 block text-xs font-normal text-red-700">{{ $message }}</span>@enderror
                    </label>
                    <button class="rounded-lg bg-[#800000] px-4 py-2.5 text-sm font-bold text-white shadow hover:bg-[#650000]">Build and save packet</button>
                </form>
            </section>

            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h2 class="text-lg font-bold text-slate-900">Saved packets</h2>
                        <p class="mt-1 text-sm text-slate-600">Open a saved snapshot anytime, including after restarting BCMS.</p>
                    </div>
                    <span class="rounded-full bg-amber-100 px-3 py-1 text-xs font-bold text-amber-900">{{ $presentations->count() }} saved</span>
                </div>

                @if($presentations->isEmpty())
                    <div class="mt-5 rounded-xl border border-dashed border-slate-300 bg-slate-50 p-6 text-center text-sm text-slate-600">No packets have been saved yet. Choose an assessment year to create the first one.</div>
                @else
                    <div class="mt-4 space-y-2">
                        @foreach($presentations as $presentation)
                            <a href="{{ route('annual-presentations.show', $presentation) }}" class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 p-3 transition hover:border-rose-300 hover:bg-rose-50/50">
                                <span class="min-w-0">
                                    <span class="block font-bold text-slate-900">{{ $presentation->title }}</span>
                                    <span class="mt-1 block text-xs text-slate-600">{{ $presentation->assessment_year }} assessment · {{ $presentation->snapshot['summary']['total_cases'] ?? 0 }} cases · Saved {{ $presentation->created_at->format('M d, Y g:i A') }}</span>
                                </span>
                                <span class="rounded-lg bg-[#800000] px-3 py-1.5 text-xs font-semibold text-white">Open packet</span>
                            </a>
                        @endforeach
                    </div>
                @endif
            </section>
        </div>

        <aside class="rounded-xl border border-blue-200 bg-blue-50 p-4 text-sm text-blue-950">
            <strong>About this packet:</strong> It is a BCMS-prepared presentation aid based on saved case records, not an official DILG form or score. DILG regional requirements can change, so confirm the current checklist and submission format with your assigned DILG office.
        </aside>
    </div>
@endsection
