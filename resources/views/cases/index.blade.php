@extends('layouts.app')

@section('content')
@php
    $tabs = ['active' => 'Active Cases', 'resolved' => 'Resolved Cases', 'archived' => 'Archived Cases', 'all' => 'All Cases', 'rejected' => 'Rejected'];
    $canManageCases = auth()->user()->canAccess('manage_cases');
    $nextAction = fn ($case) => $case->closed_at || $case->status === 'Closed' ? 'Review case history' : ($case->mediationSessions->first()?->scheduled_at?->isPast() ? 'Review overdue hearing' : ($case->status === 'Settled' ? 'Review settlement' : ($case->status === 'Referred' ? 'Manage referral' : 'Review case workflow')));
@endphp
<div class="space-y-4" data-case-management>
    @component('layouts.module-header', ['title' => 'Cases'])
        @slot('actions')
            <a href="{{ route('official-book.index') }}" class="module-header-action">Official Book of Cases</a>
            @can('create', \App\Models\CaseModel::class)
                <a href="{{ route('cases.create') }}" class="module-header-action">Register case</a>
            @endcan
        @endslot
    @endcomponent

    <div class="grid items-start gap-4 lg:grid-cols-[minmax(0,3fr)_minmax(15rem,1fr)]"><div class="min-w-0 space-y-4">
        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm"><form method="GET" class="grid gap-3 md:grid-cols-6"><input type="hidden" name="scope" value="all"><input type="text" name="search" value="{{ request('search') }}" placeholder="Search case, person, or category" class="rounded-xl border border-slate-300 px-3 py-2.5 md:col-span-3"><select name="status" aria-label="Filter by case status" class="rounded-xl border border-slate-300 px-3 py-2.5"><option value="">All Statuses</option>@foreach(['Received', 'Scheduled', 'Under Mediation', 'Pending Mediation', 'Resolved', 'Unresolved'] as $status)<option value="{{ $status }}" @selected(request('status') === $status)>{{ $status }}</option>@endforeach</select><select name="label_id" aria-label="Filter by label" class="rounded-xl border border-slate-300 px-3 py-2.5"><option value="">All labels</option>@foreach($labels as $label)<option value="{{ $label->id }}" @selected(request('label_id') == $label->id)>{{ $label->name }}</option>@endforeach</select><button type="submit" class="rounded-xl bg-[#800000] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#600000]">Filter</button></form></div>

        @if($canManageCases)
        <div id="bulk-toolbar" class="hidden rounded-2xl border border-rose-200 bg-white p-3 shadow-sm">
            <div class="flex flex-wrap items-center gap-3">
                <div class="flex min-w-40 items-center gap-2">
                    <span class="grid size-8 place-items-center rounded-full bg-rose-50 text-sm font-bold text-[#800000]"><span data-selected-count>0</span></span>
                    <div>
                        <p class="text-sm font-semibold text-slate-900">Cases selected</p>
                        <p class="text-xs text-slate-500">Visible cases on this page</p>
                    </div>
                </div>
                <div class="flex flex-1 flex-wrap items-center gap-2">
                    <form method="POST" action="{{ route('cases.bulk-labels') }}" class="flex flex-wrap items-center gap-2" data-selection-form>
                        @csrf
                        <details class="group relative">
                            <summary data-label-dropdown-summary class="flex h-10 min-w-48 cursor-pointer list-none items-center justify-between gap-3 rounded-xl border border-slate-300 bg-white px-3 text-sm text-slate-700 shadow-sm hover:border-slate-400 focus:outline-none focus:ring-2 focus:ring-rose-200">
                                <span>Select labels</span>
                                <svg class="size-4 text-slate-500 transition-transform group-open:rotate-180" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5.22 7.47a.75.75 0 0 1 1.06 0L10 11.19l3.72-3.72a.75.75 0 1 1 1.06 1.06l-4.25 4.25a.75.75 0 0 1-1.06 0L5.22 8.53a.75.75 0 0 1 0-1.06Z" clip-rule="evenodd" /></svg>
                            </summary>
                            <div class="absolute top-full left-0 z-30 mt-2 max-h-60 min-w-56 overflow-y-auto rounded-xl border border-slate-200 bg-white p-2 shadow-xl">
                                @foreach($labels as $label)
                                    <label class="flex cursor-pointer items-center gap-2 rounded-lg px-2.5 py-2 text-sm text-slate-700 hover:bg-rose-50">
                                        <input type="checkbox" name="label_ids[]" value="{{ $label->id }}" class="size-4 rounded border-slate-300 text-[#800000] focus:ring-rose-300">
                                        <span class="min-w-0 break-words">{{ $label->name }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </details>
                        <button name="action" value="apply" class="rounded-xl bg-[#800000] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#650000] focus:outline-none focus:ring-2 focus:ring-rose-300">Apply labels</button>
                        <button name="action" value="remove" class="rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Remove labels</button>
                    </form>
                    @if($scope === 'archived')
                        <form method="POST" action="{{ route('cases.restore-bulk') }}" data-selection-form data-confirm="Restore the selected archived cases?">
                            <button class="rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700">Restore</button>
                        </form>
                    @else
                        <form method="POST" action="{{ route('cases.archive-bulk') }}" data-selection-form data-confirm="Archive the selected cases? Cases with unfinished procedures will remain active.">
                            <button class="rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700">Archive</button>
                        </form>
                    @endif
                    <button type="button" data-clear-selection class="rounded-xl px-3 py-2 text-sm font-medium text-slate-500 hover:bg-slate-100">Clear</button>
                </div>
            </div>
        </div>
        @endif

        <div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
            @include('layouts.compact-pagination', ['paginator' => $cases, 'navigationLabel' => 'Case pagination'])
            <table class="min-w-full divide-y divide-slate-200 text-left text-sm"><thead class="bg-slate-50 text-slate-700"><tr>@if($canManageCases)<th class="w-12 px-4 py-3"><input type="checkbox" data-select-all aria-label="Select all visible cases" class="h-4 w-4 rounded border-slate-300 text-[#800000]"></th>@endif<th class="px-3 py-3 font-semibold">Case</th><th class="px-3 py-3 font-semibold">Parties</th><th class="px-3 py-3 font-semibold">Category</th><th class="px-3 py-3 font-semibold">Next hearing / action</th><th class="px-3 py-3 font-semibold">Status</th><th class="px-3 py-3 font-semibold">Actions</th></tr></thead><tbody>
            @forelse($cases as $case)
                @php
                    $nextHearing = $case->mediationSessions->first();
                @endphp
                <tr class="border-b border-slate-200 last:border-0 hover:bg-slate-50/70">
                    @if($canManageCases)
                        <td class="px-4 py-3 align-top">
                            @if($case->permitsCaseProcessing())
                                <input type="checkbox" value="{{ $case->id }}" data-case-checkbox aria-label="Select {{ $case->case_number }}" class="h-4 w-4 rounded border-slate-300 text-[#800000]">
                            @endif
                        </td>
                    @endif
                    <td class="px-3 py-3 align-top">
                        <a href="{{ route('cases.open', $case) }}" class="flex items-center gap-1.5 font-semibold text-[#800000] hover:underline">
                            {{ $case->case_number }}
                        </a>
                        <p class="mt-0.5 font-medium text-slate-800">{{ $case->title }}</p>
                        <p class="mt-1 text-xs text-slate-500">{{ $case->created_at?->timezone('Asia/Manila')->format('M j, Y g:i A') }}</p>
                    </td>
                    <td class="max-w-52 px-3 py-3 align-top text-slate-700">
                        <p>{{ $case->complainant_display_name }}</p><p class="mt-1 text-xs text-slate-500">vs. {{ $case->respondent_display_name }}</p>
                    </td>
                    <td class="px-3 py-3 align-top text-slate-700">
                        {{ $case->category?->name ?? 'General' }}
                        <div class="mt-2 flex flex-wrap gap-1">
                            @foreach($case->labels as $label)
                                <a href="{{ request()->fullUrlWithQuery(['label_id' => $label->id, 'page' => 1]) }}" class="rounded-full px-2 py-0.5 text-[10px] font-semibold" style="background-color: {{ $label->color }}20; color: {{ $label->color }}">{{ $label->name }}</a>
                            @endforeach
                        </div>
                    </td>
                    <td class="px-3 py-3 align-top text-xs text-slate-600">
                        @if($case->isRejected())
                            <span class="text-slate-500">Case processing restricted</span>
                        @else
                            @if($nextHearing)
                                <p class="font-semibold {{ $nextHearing->scheduled_at?->isPast() ? 'text-red-700' : 'text-slate-700' }}">{{ $nextHearing->scheduled_at?->format('M d, Y h:i A') }}</p>
                            @elseif($case->status === 'Pending Mediation')
                                <span class="font-semibold text-blue-800">Ready for mediation scheduling</span>
                            @else
                                <p>No upcoming hearing</p>
                            @endif
                            <p class="mt-1">{{ $nextAction($case) }}</p>
                        @endif
                    </td>
                    <td class="space-y-1 px-3 py-3 align-top">
                        @include('cases._approval-badge')
                        @if($case->permitsCaseProcessing())
                            <span class="inline-block rounded-full px-2.5 py-1 text-xs font-semibold whitespace-nowrap" style="background-color: {{ $case->status_color }}20; color: {{ $case->status_color }}">{{ $case->status }}</span>
                            @if($case->closed_at)<p class="mt-2 text-[10px] font-semibold text-slate-500">{{ $case->resolution?->successful_settlement || $case->case_outcome === 'Settled' ? 'Settled by agreement' : 'Closed without settlement' }}</p>@endif
                        @endif
                    </td>
                    <td class="whitespace-nowrap px-3 py-3 align-top">
                        <a href="{{ route('cases.open', $case) }}" class="text-[#800000] hover:underline">Open</a>
                        @if($canManageCases && $case->permitsCaseProcessing())
                            @if(!$case->archived_at)
                                <form method="POST" action="{{ route('cases.archive', $case) }}" class="mt-2" data-confirm="Archive {{ $case->case_number }}? Unfinished procedures will prevent archiving.">@csrf<button type="submit" class="text-xs text-slate-500 hover:underline">Archive</button></form>
                            @else
                                <form method="POST" action="{{ route('cases.restore', $case) }}" class="mt-2">@csrf<button type="submit" class="text-xs text-slate-500 hover:underline">Restore</button></form>
                            @endif
                        @endif
                    </td>
                </tr>
            @empty<tr><td colspan="{{ $canManageCases ? 7 : 6 }}" class="px-4 py-10 text-center text-slate-500">No cases found in this section.</td></tr>@endforelse
        </tbody></table></div>
    </div>

    <aside class="min-w-0 space-y-4 lg:sticky lg:top-24" aria-label="Case organization">
        <nav aria-label="Case filters" class="rounded-2xl border border-slate-200 bg-white p-3 shadow-sm">
            <h2 class="mb-2 text-sm font-semibold text-slate-900">Case Filters</h2>
            <div class="grid grid-cols-2 gap-2">
                @foreach($tabs as $key => $label)
                    <a href="{{ request()->fullUrlWithQuery(['scope' => $key, 'page' => 1]) }}" @if($scope === $key) aria-current="page" @endif @class([
                        'flex min-w-0 items-center justify-between gap-1 rounded-lg border px-2 py-2 text-xs font-semibold shadow-sm transition hover:shadow-md',
                        'border-transparent bg-linear-to-br from-[#800000] to-[#a4133c] text-white' => $scope === $key,
                        'border-emerald-100 bg-emerald-50 text-emerald-800 hover:bg-emerald-100' => $scope !== $key && in_array($key, ['active', 'resolved']),
                        'border-slate-200 bg-slate-50 text-slate-600 hover:bg-slate-100' => $scope !== $key && $key === 'archived',
                        'border-indigo-100 bg-indigo-50 text-indigo-800 hover:bg-indigo-100' => $scope !== $key && $key === 'all',
                        'border-red-100 bg-red-50 text-red-800 hover:bg-red-100' => $scope !== $key && $key === 'rejected',
                    ])>
                        <span>{{ $label }}</span><span class="shrink-0 rounded-full bg-white/20 px-1.5 tabular-nums">{{ $counts[$key] }}</span>
                    </a>
                @endforeach
            </div>
        </nav>
        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
            <div class="flex items-center justify-between">
                <h2 class="font-semibold text-slate-900">Labels</h2>
                <div class="flex items-center gap-2"><span class="text-xs text-slate-500">{{ $labels->count() }}</span>@if(auth()->user()?->canAccess('manage_cases'))<details @if($errors->has('name') || old('name')) open @endif class="group relative"><summary aria-label="Create label" class="grid size-8 cursor-pointer list-none place-items-center rounded-full border border-rose-200 bg-rose-50 text-lg font-semibold leading-none text-[#800000] hover:bg-rose-100 focus:outline-none focus:ring-2 focus:ring-rose-300">+</summary><div class="absolute top-full right-0 z-20 mt-2 w-72 max-w-[calc(100vw-2rem)] rounded-2xl border border-slate-200 bg-white p-4 shadow-xl"><div class="mb-3 flex items-center justify-between"><h3 class="text-sm font-semibold text-slate-900">Create a label</h3><span class="text-xs text-slate-500">Name and color</span></div>
                    <form method="POST" action="{{ route('labels.store') }}" class="space-y-3">
                        @csrf
                        <input name="name" required maxlength="80" value="{{ old('name') }}" placeholder="Label name" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-[#800000] focus:outline-none focus:ring-2 focus:ring-rose-200">
                        @error('name')
                            <p role="alert" class="text-xs text-red-700">{{ $message }}</p>
                        @enderror
                        @include('cases._label-palette', ['colorValue' => old('color', '#800020')])
                        <div class="flex gap-2">
                            <button class="flex-1 rounded-xl bg-[#800000] px-3 py-2 text-sm font-semibold text-white hover:bg-[#650000]">Create label</button>
                            <button type="reset" onclick="this.closest('details').open=false" class="rounded-xl border border-slate-300 px-3 py-2 text-sm font-medium text-slate-700">Cancel</button>
                        </div>
                    </form>
                </div></details>@endif</div>
            </div>
            <div class="mt-3 space-y-1">
                @foreach($labels as $label)
                    <div class="flex items-center gap-2 rounded-lg px-2 py-1.5 hover:bg-slate-50">
                        <a href="{{ request()->fullUrlWithQuery(['label_id' => $label->id, 'page' => 1]) }}" class="flex min-w-0 flex-1 items-center gap-2 text-sm text-slate-700">
                            <span class="size-3 shrink-0 rounded-full" style="background-color: {{ $label->color }}"></span>
                            <span class="truncate">{{ $label->name }}</span>
                            <span class="ml-auto text-xs text-slate-500">{{ $label->cases_count }}</span>
                        </a>
                        @if(auth()->user()?->canAccess('manage_cases'))
                            <details class="relative shrink-0">
                                <summary aria-label="Edit label {{ $label->name }}" class="inline-flex h-9 cursor-pointer list-none items-center gap-1 rounded-lg border border-rose-200 bg-rose-50 px-2 text-xs font-semibold text-brand hover:border-rose-300 hover:bg-rose-100">
                                    <svg aria-hidden="true" viewBox="0 0 24 24" class="size-5 shrink-0" fill="currentColor">
                                        <circle cx="12" cy="5" r="1.7" />
                                        <circle cx="12" cy="12" r="1.7" />
                                        <circle cx="12" cy="19" r="1.7" />
                                    </svg>
                                    Edit
                                </summary>
                                <div class="absolute top-full right-0 z-10 mt-1 w-56 max-w-[calc(100vw-2rem)] rounded-xl border border-slate-200 bg-white p-2 shadow-lg">
                                    <form method="POST" action="{{ route('labels.update', $label) }}" class="space-y-2">
                                        @csrf
                                        @method('PATCH')
                                        <input name="name" value="{{ $label->name }}" aria-label="Label name" class="w-full rounded border border-slate-300 px-2 py-1 text-xs">
                                        @include('cases._label-palette', ['colorValue' => $label->color])
                                        <button class="w-full rounded bg-[#800000] px-2 py-1 text-xs font-semibold text-white">Save</button>
                                    </form>
                                    <form method="POST" action="{{ route('labels.destroy', $label) }}" class="mt-2" data-confirm="Delete this label? Case records and history will be preserved.">
                                        @csrf
                                        @method('DELETE')
                                        <button class="w-full rounded border border-red-200 px-2 py-1 text-xs text-red-700">Delete</button>
                                    </form>
                                </div>
                            </details>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>
    </aside>
    </div>
</div>
@endsection
