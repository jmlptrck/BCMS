@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-4xl space-y-4">
    @include('layouts.module-header', [
        'title' => 'Register complaint',
        'description' => auth()->user()->canAuthenticateCases()
            ? 'Review KP eligibility before saving. Registering as Captain accepts the complaint and opens mediation scheduling.'
            : 'The case number is assigned automatically when the complaint is saved.',
    ])

    <form method="POST" action="{{ route('cases.store') }}" enctype="multipart/form-data" class="grid gap-6 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm md:grid-cols-2">
        @csrf
        <div class="md:col-span-2">
            <label class="mb-1 block text-sm font-medium text-slate-700">Case title</label>
            <input name="title" value="{{ old('title') }}" class="w-full rounded-xl border border-slate-300 px-3 py-2.5" required>
        </div>
        @include('cases._party-fields')
        <div>
            <label class="mb-1 block text-sm font-medium text-slate-700">Case category</label>
            <select name="category_id" class="w-full rounded-xl border border-slate-300 px-3 py-2.5" required>
                <option value="">Select category</option>
                @foreach($categories as $category)
                    <option value="{{ $category->id }}" {{ old('category_id') == $category->id ? 'selected' : '' }}>{{ $category->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="mb-1 block text-sm font-medium text-slate-700">Incident date</label>
            <input type="date" name="incident_date" value="{{ old('incident_date') }}" class="w-full rounded-xl border border-slate-300 px-3 py-2.5" required>
        </div>
        <div>
            <label class="mb-1 block text-sm font-medium text-slate-700">Date complaint was received</label>
            <input type="date" name="complaint_date" value="{{ old('complaint_date', now()->format('Y-m-d')) }}" class="w-full rounded-xl border border-slate-300 px-3 py-2.5" required>
        </div>
        <div class="md:col-span-2">
            <label class="mb-1 block text-sm font-medium text-slate-700">Complaint description</label>
            <textarea name="complaint_description" rows="4" class="w-full rounded-xl border border-slate-300 px-3 py-2.5" required>{{ old('complaint_description') }}</textarea>
        </div>
        @include('cases._complaint-details')
        <div class="md:col-span-2">
            <label class="mb-1 block text-sm font-medium text-slate-700">Supporting document</label>
            <input type="file" name="supporting_document" class="w-full rounded-xl border border-slate-300 px-3 py-2.5">
        </div>
        <div class="md:col-span-2">
            <button type="submit" class="rounded-xl bg-[#800000] px-5 py-2.5 text-sm font-semibold text-white hover:bg-[#600000]">Submit case</button>
        </div>
    </form>
</div>
@endsection
