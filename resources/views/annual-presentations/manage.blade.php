@extends('layouts.app')

@section('content')
<div class="space-y-4" data-admin-case-management data-reopen-delete="{{ $errors->has('reason') ? old('deleting_packet') : '' }}">
    @include('layouts.module-header', ['title' => 'LTIA Packet Management'])
    <div class="grid grid-cols-3 gap-3">
        @foreach(['total' => 'Total Packets', 'active' => 'Active Packets', 'deleted' => 'Deleted Packets'] as $key => $label)
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3"><span class="text-xs text-slate-500">{{ $label }}</span><p class="text-xl font-semibold">{{ $counts[$key] }}</p></div>
        @endforeach
    </div>
    <section class="overflow-hidden rounded-xl border border-slate-200 bg-white">
        <nav class="flex border-b border-slate-200" aria-label="Packet management tabs">
            @foreach(['active' => 'Active Packets', 'deleted' => 'Recently Deleted'] as $key => $label)
                <a href="{{ route('admin.ltia-packets.index', [...request()->only(['search', 'year']), 'tab' => $key]) }}" @if($tab === $key) aria-current="page" @endif @class(['border-b-2 px-4 py-3 text-sm font-semibold', 'border-[#800000] text-[#800000]' => $tab === $key, 'border-transparent text-slate-500' => $tab !== $key])>{{ $label }}</a>
            @endforeach
        </nav>
        <form method="GET" class="grid gap-2 border-b border-slate-200 p-3 sm:grid-cols-[minmax(0,2fr)_1fr_auto]">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <input type="search" name="search" value="{{ request('search') }}" aria-label="Search packets" placeholder="Search title, year, or preparer" class="min-w-0 w-full">
            <select name="year" aria-label="Assessment year"><option value="">All years</option>@foreach($years as $year)<option value="{{ $year }}" @selected(request('year') == $year)>{{ $year }}</option>@endforeach</select>
            <button class="rounded-lg bg-[#800000] px-3 py-2 text-sm font-semibold text-white">Search</button>
        </form>
        <div class="overflow-x-auto"><table class="w-full text-left text-sm">
            <thead class="bg-slate-50 text-xs text-slate-600"><tr><th class="p-3">Packet title</th><th class="p-3">Assessment year</th>
                @if($tab === 'deleted')<th class="p-3">Date deleted</th><th class="p-3">Deleted by</th><th class="p-3">Reason for deletion</th>@else<th class="p-3">Prepared by</th><th class="p-3">Date created</th><th class="p-3">Cases</th>@endif<th class="p-3">Actions</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($packets as $packet)
                    <tr><td class="max-w-72 p-3 break-words">{{ $packet->title }}</td><td class="p-3">{{ $packet->assessment_year }}</td>
                    @if($tab === 'deleted')<td class="p-3 whitespace-nowrap">{{ $packet->deleted_at?->copy()->timezone(config('barangay.timezone'))->format('M j, Y g:i A') }}</td><td class="p-3">{{ $packet->deleted_by_name ?? 'Not recorded' }}</td><td class="max-w-64 p-3 break-words">{{ $packet->deletion_reason }}</td>
                    @else<td class="p-3">{{ $packet->preparer?->name ?? 'Account no longer available' }}</td><td class="p-3 whitespace-nowrap">{{ $packet->created_at->copy()->timezone(config('barangay.timezone'))->format('M j, Y g:i A') }}</td><td class="p-3">{{ $packet->total_cases ?? 0 }}</td>@endif
                    <td class="p-3"><div class="flex items-center gap-2 whitespace-nowrap">
                        @if($tab === 'deleted')<form method="POST" data-admin-record-form action="{{ route('admin.ltia-packets.restore', [$packet, ...request()->only(['tab', 'search', 'year', 'page'])]) }}">@csrf<button class="rounded-lg border border-[#800000]/20 px-2 py-1 text-xs font-semibold text-[#800000]">Restore</button></form>
                        @else<a href="{{ route('annual-presentations.show', $packet) }}" class="text-xs font-semibold text-[#800000]">View Packet</a><a href="{{ route('annual-presentations.show', [$packet, 'print' => 1]) }}" class="text-xs font-semibold text-[#800000]">Print Packet</a>
                            @can('delete', $packet)<button type="button" data-admin-delete="delete-case-{{ $packet->id }}" class="rounded-lg border border-red-200 px-2 py-1 text-xs font-semibold text-red-700">Delete Packet</button>@endcan
                        @endif
                    </div></td></tr>
                @empty<tr><td colspan="6" class="p-8 text-center text-slate-500">No {{ $tab === 'deleted' ? 'deleted' : 'active' }} packets match these filters.</td></tr>@endforelse
            </tbody>
        </table></div>
        <div class="border-t border-slate-200 p-3">{{ $packets->links() }}</div>
    </section>
    @if($tab === 'active')
        @foreach($packets as $packet)
            <dialog id="delete-case-{{ $packet->id }}" class="m-auto w-[min(30rem,94vw)] rounded-xl border border-slate-200 bg-white p-5 shadow-xl backdrop:bg-slate-900/40">
                <h2 class="text-base font-semibold">Delete LTIA packet?</h2><p class="mt-2 text-sm font-medium break-words">{{ $packet->title }}</p>
                <p class="mt-1 text-xs text-slate-500">Assessment year {{ $packet->assessment_year }} ? {{ $packet->total_cases ?? 0 }} cases</p>
                <p class="mt-3 rounded-lg bg-red-50 p-3 text-sm text-red-800">The packet will move to Recently Deleted and can be restored. Its snapshot is preserved. Complaint records, hearings, documents, and resolutions will not be deleted or changed.</p>
                <form method="POST" data-admin-record-form action="{{ route('admin.ltia-packets.destroy', [$packet, ...request()->only(['tab', 'search', 'year', 'page'])]) }}">
                    @csrf @method('DELETE')<input type="hidden" name="deleting_packet" value="{{ $packet->id }}">
                    <label class="mt-3 block text-sm font-medium" for="packet-reason-{{ $packet->id }}">Reason for deletion</label><textarea id="packet-reason-{{ $packet->id }}" name="reason" required rows="3" maxlength="120" class="mt-1 w-full">{{ old('deleting_packet') == $packet->id ? old('reason') : '' }}</textarea>
                    @if(old('deleting_packet') == $packet->id) @error('reason')<p class="mt-1 text-xs text-red-700">{{ $message }}</p>@enderror @endif
                    <div class="mt-4 flex justify-end gap-2"><button type="button" data-admin-cancel class="rounded-lg border border-slate-300 px-3 py-2 text-sm">Cancel</button><button class="rounded-lg bg-red-700 px-3 py-2 text-sm font-semibold text-white">Confirm Delete</button></div>
                </form>
            </dialog>
        @endforeach
    @endif
</div>
@endsection
