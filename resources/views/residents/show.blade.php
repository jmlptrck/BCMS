@extends('layouts.app')

@section('content')
<div class="space-y-6">
    <div class="flex items-center justify-between rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        <div>
            <p class="text-xs uppercase tracking-[0.25em] text-slate-500">Resident profile</p>
            <h1 class="mt-1 text-3xl font-bold text-slate-900">{{ $resident->full_name }}</h1>
        </div>
        <div class="space-x-3">
            <a href="{{ route('residents.edit', $resident) }}" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Edit</a>
            <a href="{{ route('cases.create') }}" class="rounded-xl bg-[#800000] px-4 py-2 text-sm font-semibold text-white hover:bg-[#600000]">Add case</a>
        </div>
    </div>

    <div class="grid gap-6 lg:grid-cols-2">
        <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="mb-4 text-lg font-semibold text-slate-900">Basic information</h2>
            <dl class="space-y-3 text-sm">
                <div class="flex justify-between gap-4 border-b border-slate-200 pb-2"><dt class="text-slate-500">Address</dt><dd class="font-medium text-slate-800">{{ $resident->address }}</dd></div>
                <div class="flex justify-between gap-4 border-b border-slate-200 pb-2"><dt class="text-slate-500">Purok</dt><dd class="font-medium text-slate-800">{{ $resident->purok ?: '—' }}</dd></div>
                <div class="flex justify-between gap-4 border-b border-slate-200 pb-2"><dt class="text-slate-500">Contact number</dt><dd class="font-medium text-slate-800">{{ $resident->contact_number ?: '—' }}</dd></div>
                <div class="flex justify-between gap-4 border-b border-slate-200 pb-2"><dt class="text-slate-500">Birth date</dt><dd class="font-medium text-slate-800">{{ $resident->birth_date?->format('M d, Y') ?: '—' }}</dd></div>
                <div class="flex justify-between gap-4 border-b border-slate-200 pb-2"><dt class="text-slate-500">Gender</dt><dd class="font-medium text-slate-800">{{ $resident->gender ?: '—' }}</dd></div>
                <div class="flex justify-between gap-4"><dt class="text-slate-500">Status</dt><dd class="font-medium text-slate-800">{{ $resident->status }}</dd></div>
            </dl>
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="mb-4 text-lg font-semibold text-slate-900">Associated cases</h2>
            <div class="space-y-3">
                @forelse($resident->complainantCases as $case)
                    <div class="rounded-xl border border-slate-200 p-3">
                        <p class="font-medium text-slate-900">{{ $case->case_number }}</p>
                        <p class="text-sm text-slate-600">{{ $case->title }} · {{ $case->status }}</p>
                    </div>
                @empty
                    <p class="text-sm text-slate-500">No complaint cases recorded.</p>
                @endforelse

                @forelse($resident->respondentCases as $case)
                    <div class="rounded-xl border border-slate-200 p-3">
                        <p class="font-medium text-slate-900">{{ $case->case_number }}</p>
                        <p class="text-sm text-slate-600">Respondent · {{ $case->title }} · {{ $case->status }}</p>
                    </div>
                @empty
                    @if($resident->complainantCases->isEmpty())
                        <p class="text-sm text-slate-500">No respondent cases recorded.</p>
                    @endif
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection
