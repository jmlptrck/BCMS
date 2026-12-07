@extends('layouts.app')

@section('content')
<div class="space-y-6">
    <div class="flex items-center justify-between">
        <div>
            <p class="text-xs uppercase tracking-[0.25em] text-slate-500">Residents</p>
            <h1 class="mt-1 text-3xl font-bold text-slate-900">Resident registry</h1>
        </div>
        <a href="{{ route('residents.create') }}" class="rounded-xl bg-[#800000] px-4 py-2 text-sm font-semibold text-white hover:bg-[#600000]">Register resident</a>
    </div>

    <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
        <form method="GET" class="flex flex-col gap-3 md:flex-row">
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Search name, address, Purok or contact" class="w-full rounded-xl border border-slate-300 px-3 py-2.5">
            <button type="submit" class="rounded-xl bg-[#800000] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#600000]">Search</button>
        </form>
    </div>

    <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
            <thead class="bg-slate-50 text-slate-700">
                <tr>
                    <th class="px-4 py-3 font-semibold">Full name</th>
                    <th class="px-4 py-3 font-semibold">Address</th>
                    <th class="px-4 py-3 font-semibold">Purok</th>
                    <th class="px-4 py-3 font-semibold">Contact</th>
                    <th class="px-4 py-3 font-semibold">Status</th>
                    <th class="px-4 py-3 font-semibold">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($residents as $resident)
                    <tr class="border-b border-slate-200 last:border-0">
                        <td class="px-4 py-3 font-medium text-slate-900">{{ $resident->full_name }}</td>
                        <td class="px-4 py-3 text-slate-600">{{ $resident->address }}</td>
                        <td class="px-4 py-3 text-slate-600">{{ $resident->purok ?: '—' }}</td>
                        <td class="px-4 py-3 text-slate-600">{{ $resident->contact_number ?: '—' }}</td>
                        <td class="px-4 py-3"><span class="rounded-full bg-emerald-100 px-2 py-1 text-xs font-semibold text-emerald-700">{{ $resident->status }}</span></td>
                        <td class="px-4 py-3 space-x-3">
                            <a href="{{ route('residents.show', $resident) }}" class="text-[#800000] hover:underline">View</a>
                            <a href="{{ route('residents.edit', $resident) }}" class="text-[#800000] hover:underline">Edit</a>
                            <form method="POST" action="{{ route('residents.destroy', $resident) }}" class="inline" data-confirm="Delete this resident? Residents linked to complaint records cannot be deleted.">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="text-red-700 hover:underline">Delete</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-4 py-8 text-center text-slate-500">No residents registered yet.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
