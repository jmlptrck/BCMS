@extends('layouts.app')
@section('content')
<div class="space-y-4" data-official-book>
    @component('layouts.module-header', ['title' => 'Official Book of Cases', 'description' => 'A consolidated view of recorded cases. Blank cells mean no confirmed event is recorded.'])
        @slot('actions')<a class="module-header-action" href="{{ route('cases.index') }}">Cases</a>@endslot
    @endcomponent
    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        @foreach($summary as $label => $count)<div class="rounded-xl border border-slate-200 bg-white px-4 py-3"><p class="text-xs text-slate-500">{{ $label }}</p><p class="mt-1 text-xl font-semibold text-[#750B29]">{{ $count }}</p></div>@endforeach
    </div>
    <div class="rounded-xl border border-slate-200 bg-white p-4">
        <form method="GET" class="grid gap-3 sm:grid-cols-3 lg:grid-cols-4" data-book-navigation>
            <label>Search<input name="search" value="{{ $filters['search'] ?? '' }}" placeholder="Case number, title or party" class="mt-1 w-full"></label>
            <label>Assessment year<input type="number" name="year" min="1900" max="2200" value="{{ $filters['year'] ?? '' }}" placeholder="All years" class="mt-1 w-full"></label>
            <label>Filed from<input type="date" name="from" value="{{ $filters['from'] ?? '' }}" class="mt-1 w-full"></label>
            <label>Filed through<input type="date" name="to" value="{{ $filters['to'] ?? '' }}" class="mt-1 w-full"></label>
            @foreach(['nature' => ['Criminal', 'Civil', 'Others'], 'action' => \App\Services\OfficialBookOfCases::ACTIONS, 'outcome' => ['Resolved', 'Unresolved', 'Pending']] as $field => $options)
                <label>{{ $field === 'nature' ? 'Nature of case' : ucfirst($field) }}<select name="{{ $field }}" class="mt-1 w-full"><option value="">All</option>@foreach($options as $option)<option @selected(($filters[$field] ?? '') === $option)>{{ $option }}</option>@endforeach</select></label>
            @endforeach
            <input type="hidden" name="section" value="{{ $filters['section'] ?? 'Case Information' }}">
            <div class="flex items-end gap-2"><button class="rounded-lg bg-[#750B29] px-4 py-2 text-white">Filter</button><a class="rounded-lg border px-3 py-2" href="{{ route('official-book.index') }}">Reset</a></div>
        </form>
    </div>
    <div class="flex flex-wrap items-center gap-2 text-sm">
        <span class="mr-auto text-slate-500">Export all matching cases</span>
        @foreach(['print' => 'Print register', 'xlsx' => 'Export Excel', 'pdf' => 'Export PDF'] as $format => $label)
            <a class="rounded-lg border border-slate-300 bg-white px-3 py-2 font-semibold" href="{{ route('official-book.export', [...$filters, 'format' => $format]) }}" @if($format !== 'xlsx') target="_blank" rel="noopener" @endif>{{ $label }}</a>
        @endforeach
    </div>
    <section id="register" class="overflow-hidden rounded-xl border border-slate-200 bg-white">
        <nav aria-label="Register sections" class="flex flex-wrap gap-1 border-b p-2">
            @foreach([...array_keys(\App\Services\OfficialBookOfCases::GROUPS), 'Complete Register'] as $section)
                <a data-book-navigation href="{{ route('official-book.index', [...$filters, 'section' => $section, 'page' => $entries->currentPage()]) }}" class="rounded-lg px-3 py-2 text-sm {{ ($filters['section'] ?? 'Case Information') === $section ? 'bg-[#750B29] text-white' : 'text-slate-600 hover:bg-slate-50' }}">{{ $section }}</a>
            @endforeach
        </nav>
        @php($columns = ($filters['section'] ?? '') === 'Complete Register' ? array_merge(...array_values(\App\Services\OfficialBookOfCases::GROUPS)) : ['case_number' => 'Case Number', ...\App\Services\OfficialBookOfCases::GROUPS[$filters['section'] ?? 'Case Information']])
        <div class="max-h-[65vh] overflow-auto">
            <table class="w-full text-left text-sm"><thead class="sticky top-0 z-10 bg-slate-50"><tr>@foreach($columns as $label)<th class="min-w-28 border-b p-3 font-semibold">{{ $label }}</th>@endforeach</tr></thead>
                <tbody>@forelse($entries as $entry)<tr class="border-b align-top hover:bg-amber-50/40" data-register-row>@foreach($columns as $key => $label)<td class="max-w-64 p-3 break-words">@if($key === 'case_number')<a class="font-semibold text-[#750B29] underline" href="{{ route('official-book.show', ['registerCase' => $entry['case_id'], ...$filters, 'page' => $entries->currentPage()]) }}">{{ $entry[$key] }}</a>@else{{ $entry[$key] ?? '' }}@endif</td>@endforeach</tr>@empty<tr><td colspan="{{ count($columns) }}" class="p-8 text-center text-slate-500">No cases match the selected filters.</td></tr>@endforelse</tbody>
            </table>
        </div>
        <div data-book-navigation>@include('layouts.compact-pagination', ['paginator' => $entries, 'navigationLabel' => 'Official Book pages'])</div>
    </section>
</div>
@endsection
