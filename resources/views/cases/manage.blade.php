@extends('layouts.app')

@section('content')
<div class="space-y-4" data-admin-case-management data-reopen-delete="{{ $errors->has('reason') ? old('deleting_case') : '' }}">
    @include('layouts.module-header', ['title' => 'Case Management'])
    <div class="grid grid-cols-2 gap-3">
        @foreach(['active' => 'Active Cases', 'deleted' => 'Recently Deleted'] as $key => $label)
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3"><span class="text-xs text-slate-500">{{ $label }}</span><p class="text-xl font-semibold text-slate-900">{{ $counts[$key] }}</p></div>
        @endforeach
    </div>
    <section class="overflow-hidden rounded-xl border border-slate-200 bg-white">
        <nav class="flex border-b border-slate-200" aria-label="Case management tabs">
            @foreach(['active' => 'Active Cases', 'deleted' => 'Recently Deleted'] as $key => $label)
                <a href="{{ route('admin.cases.index', [...request()->only(['search', 'status', 'category_id']), 'tab' => $key]) }}" @if($tab === $key) aria-current="page" @endif @class(['px-4 py-3 text-sm font-semibold border-b-2', 'border-[#800000] text-[#800000]' => $tab === $key, 'border-transparent text-slate-500' => $tab !== $key])>{{ $label }}</a>
            @endforeach
        </nav>
        <form method="GET" class="grid gap-2 border-b border-slate-200 p-3 sm:grid-cols-[minmax(0,2fr)_1fr_1fr_auto]">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <input type="search" name="search" value="{{ request('search') }}" aria-label="Search cases" placeholder="Search case, party, or category" class="min-w-0 w-full">
            <select name="status" aria-label="Case status"><option value="">All statuses</option>@foreach($caseStatuses as $status => $color)<option value="{{ $status }}" @selected(request('status') === $status)>{{ $status }}</option>@endforeach</select>
            <select name="category_id" aria-label="Case category"><option value="">All categories</option>@foreach($categories as $category)<option value="{{ $category->id }}" @selected(request('category_id') == $category->id)>{{ $category->name }}</option>@endforeach</select>
            <button class="rounded-lg bg-[#800000] px-3 py-2 text-sm font-semibold text-white">Search</button>
        </form>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="bg-slate-50 text-xs text-slate-600"><tr><th class="p-3">Case number</th><th class="p-3">Case title</th><th class="p-3">Category</th>
                    @if($tab === 'deleted')<th class="p-3">Date deleted</th><th class="p-3">Deleted by</th><th class="p-3">Reason for deletion</th>@else<th class="p-3">Complaint date</th><th class="p-3">Status</th>@endif<th class="p-3">Actions</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($cases as $case)
                        @php
                            $deletion = $case->updates->first();
                            $audit = json_decode($deletion?->message ?? '{}', true) ?? [];
                        @endphp
                        <tr><td class="p-3 font-medium whitespace-nowrap">{{ $case->case_number }}</td><td class="max-w-72 p-3 break-words">{{ $case->title }}</td><td class="p-3">{{ $case->category?->name }}</td>
                        @if($tab === 'deleted')<td class="p-3 whitespace-nowrap">{{ $case->deleted_at?->copy()->timezone(config('barangay.timezone', 'Asia/Manila'))->format('M j, Y g:i A') }}</td><td class="p-3">{{ $deletion?->user?->name ?? $audit['actor_name'] ?? 'Not recorded' }}</td><td class="max-w-64 p-3 break-words">{{ $audit['reason'] ?? 'Not recorded' }}</td>
                        @else<td class="p-3 whitespace-nowrap">{{ $case->complaint_date?->format('M j, Y') }}</td><td class="p-3">{{ $case->status }}</td>@endif
                        <td class="p-3"><div class="flex items-center gap-2 whitespace-nowrap">
                            @if($tab === 'deleted')
                                <form method="POST" data-admin-record-form action="{{ route('admin.cases.restore', [$case, ...request()->only(['tab', 'search', 'status', 'category_id', 'page'])]) }}">@csrf<button class="rounded-lg border border-[#800000]/20 px-2 py-1 text-xs font-semibold text-[#800000]">Restore</button></form>
                            @else
                                <a href="{{ route('cases.show', $case) }}" class="text-xs font-semibold text-[#800000]">View</a>
                                <a href="{{ route('cases.edit', $case) }}" class="text-xs font-semibold text-[#800000]">Edit</a>
                                @can('delete', $case)<button type="button" data-admin-delete="delete-case-{{ $case->id }}" class="rounded-lg border border-red-200 px-2 py-1 text-xs font-semibold text-red-700">Delete</button>@endcan
                            @endif
                        </div></td></tr>
                    @empty<tr><td colspan="{{ $tab === 'deleted' ? 7 : 6 }}" class="p-8 text-center text-sm text-slate-500">{{ $tab === 'deleted' ? 'No deleted cases match these filters.' : 'No cases match these filters.' }}</td></tr>@endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-slate-200 p-3">{{ $cases->links() }}</div>
    </section>
    @if($tab === 'active')
        @foreach($cases as $case)
            <dialog id="delete-case-{{ $case->id }}" class="m-auto w-[min(30rem,94vw)] rounded-xl border border-slate-200 bg-white p-5 shadow-xl backdrop:bg-slate-900/40">
                <h2 class="text-base font-semibold text-slate-900">Delete case {{ $case->case_number }}?</h2>
                <p class="mt-2 text-sm font-medium break-words">{{ $case->title }}</p>
                <p class="mt-3 rounded-lg bg-red-50 p-3 text-sm text-red-800">This removes the case from operational lists and new reports. Its hearings, documents, history, and previous LTIA packets are preserved. An Administrator can restore it from Recently Deleted.</p>
                <form method="POST" data-admin-record-form action="{{ route('admin.cases.destroy', [$case, ...request()->only(['tab', 'search', 'status', 'category_id', 'page'])]) }}">
                    @csrf @method('DELETE')<input type="hidden" name="deleting_case" value="{{ $case->id }}">
                    <label class="mt-3 block text-sm font-medium" for="delete-reason-{{ $case->id }}">Reason for deletion</label>
                    <textarea id="delete-reason-{{ $case->id }}" name="reason" rows="3" maxlength="1000" required class="mt-1 w-full">{{ old('deleting_case') == $case->id ? old('reason') : '' }}</textarea>
                    @if(old('deleting_case') == $case->id) @error('reason')<p class="mt-1 text-xs text-red-700">{{ $message }}</p>@enderror @endif
                    <div class="mt-4 flex justify-end gap-2"><button type="button" data-admin-cancel class="rounded-lg border border-slate-300 px-3 py-2 text-sm">Cancel</button><button class="rounded-lg bg-red-700 px-3 py-2 text-sm font-semibold text-white">Confirm Delete</button></div>
                </form>
            </dialog>
        @endforeach
    @endif
</div>
@endsection
