@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-4xl space-y-4">
    @include('layouts.module-header', ['title' => 'Edit case'])

    <form method="POST" action="{{ route('cases.update', $case) }}" enctype="multipart/form-data" data-case-form class="grid gap-6 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm md:grid-cols-2">
        @csrf
        @method('PUT')
        @include('cases._party-fields')
        <div class="md:col-span-2">
            <label for="case-title" class="mb-1 block text-sm font-medium text-slate-700">Case title</label>
            <input id="case-title" data-generated-case-title name="title" value="{{ $case->title }}" class="w-full rounded-xl border border-slate-300 bg-slate-50 px-3 py-2.5" readonly aria-describedby="case-title-help">
            <p id="case-title-help" class="mt-1 text-xs text-slate-500">Generated from the complainant and respondent names.</p>
        </div>
        <div>
            <label for="case-category_id" class="mb-1 block text-sm font-medium text-slate-700">Case category</label>
            <select id="case-category_id" name="category_id" class="w-full rounded-xl border border-slate-300 px-3 py-2.5" required>
                @foreach($categories as $category)
                    <option value="{{ $category->id }}" {{ old('category_id', $case->category_id) == $category->id ? 'selected' : '' }}>{{ $category->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="case-incident_date" class="mb-1 block text-sm font-medium text-slate-700">Incident date</label>
            <input type="date" id="case-incident_date" name="incident_date" value="{{ old('incident_date', $case->incident_date?->format('Y-m-d')) }}" class="w-full rounded-xl border border-slate-300 px-3 py-2.5">
        </div>
        <div>
            <label for="case-complaint_date" class="mb-1 block text-sm font-medium text-slate-700">Date complaint was received</label>
            <input type="date" id="case-complaint_date" name="complaint_date" value="{{ old('complaint_date', $case->complaint_date?->format('Y-m-d')) }}" class="w-full rounded-xl border border-slate-300 px-3 py-2.5" required>
        </div>
        <div class="md:col-span-2">
            <label for="case-complaint_description" class="mb-1 block text-sm font-medium text-slate-700">Complaint description</label>
            <textarea id="case-complaint_description" name="complaint_description" rows="4" class="case-narrative-input w-full rounded-xl border border-slate-300 px-3 py-2.5" required>{{ old('complaint_description', $case->complaint_description) }}</textarea>
        </div>
        <label class="md:col-span-2">Incident location (optional)
            <input name="incident_location" maxlength="255" value="{{ old('incident_location', $case->incident_location) }}" class="mt-1 w-full">
        </label>
        @include('cases._complaint-details')
        @include('official-book._classification')
        <div class="md:col-span-2">
            <label for="case-supporting_document" class="mb-1 block text-sm font-medium text-slate-700">Supporting document</label>
            <input type="file" id="case-supporting_document" name="supporting_document" class="w-full rounded-xl border border-slate-300 px-3 py-2.5">
        </div>
        <div class="md:col-span-2">
            <button type="submit" class="rounded-xl bg-[#800000] px-5 py-2.5 text-sm font-semibold text-white hover:bg-[#600000]">Save Changes</button>
            <a href="{{ route('cases.show', $case) }}" class="ml-3 rounded-xl border border-slate-300 px-5 py-2.5 text-sm font-semibold">Cancel</a>
        </div>
    </form>
    @stack('case-form-scripts')
</div>
@endsection
