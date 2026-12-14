@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-4xl space-y-4">
    @include('layouts.module-header', [
        'title' => 'Register complaint',
        'description' => 'The case number is assigned automatically when the complaint is saved. The Secretary can continue directly with case processing.',
    ])

    <form method="POST" action="{{ route('cases.store') }}" data-case-form class="grid gap-6 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm md:grid-cols-2">
        @csrf
        @include('cases._party-fields')
        <div class="md:col-span-2">
            <label for="case-title" class="mb-1 block text-sm font-medium text-slate-700">Case title</label>
            <input id="case-title" data-generated-case-title name="title" value="{{ old('title') }}" class="w-full rounded-xl border border-slate-300 bg-slate-50 px-3 py-2.5" readonly aria-describedby="case-title-help">
            <p id="case-title-help" class="mt-1 text-xs text-slate-500">Generated from the complainant and respondent names.</p>
        </div>
        <div>
            <label for="case-category_id" class="mb-1 block text-sm font-medium text-slate-700">Case category</label>
            <select id="case-category_id" name="category_id" class="w-full rounded-xl border border-slate-300 px-3 py-2.5" required>
                <option value="">Select category</option>
                @foreach($categories as $category)
                    <option value="{{ $category->id }}" {{ old('category_id') == $category->id ? 'selected' : '' }}>{{ $category->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="case-complaint_date" class="mb-1 block text-sm font-medium text-slate-700">Date complaint was received</label>
            <input type="date" id="case-complaint_date" name="complaint_date" value="{{ old('complaint_date', now()->format('Y-m-d')) }}" class="w-full rounded-xl border border-slate-300 px-3 py-2.5" required>
        </div>
        <div class="md:col-span-2">
            <label for="case-complaint_description" class="mb-1 block text-sm font-medium text-slate-700">Complaint description</label>
            <textarea id="case-complaint_description" name="complaint_description" rows="4" class="case-narrative-input w-full rounded-xl border border-slate-300 px-3 py-2.5" required>{{ old('complaint_description') }}</textarea>
        </div>
        @include('cases._complaint-details')
        @include('official-book._classification')
        <div class="md:col-span-2">
            <button type="submit" class="rounded-xl bg-[#800000] px-5 py-2.5 text-sm font-semibold text-white hover:bg-[#600000]">Submit case</button>
        </div>
    </form>
    @stack('case-form-scripts')
</div>
@endsection
