@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-2xl space-y-4">
    @include('layouts.module-header', ['title' => 'Edit category'])
    <form method="POST" action="{{ route('categories.update', $category) }}" class="space-y-5 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        @csrf
        @method('PUT')
        <div>
            <label class="mb-1 block text-sm font-medium text-slate-700">Category name</label>
            <input name="name" value="{{ old('name', $category->name) }}" class="w-full rounded-xl border border-slate-300 px-3 py-2.5" required>
        </div>
        <div>
            <label class="mb-1 block text-sm font-medium text-slate-700">Description</label>
            <textarea name="description" rows="4" class="w-full rounded-xl border border-slate-300 px-3 py-2.5">{{ old('description', $category->description) }}</textarea>
        </div>
        <div>
            <label class="mb-1 block text-sm font-medium text-slate-700">Sort order</label>
            <input type="number" name="sort_order" value="{{ old('sort_order', $category->sort_order) }}" class="w-full rounded-xl border border-slate-300 px-3 py-2.5">
        </div>
        <div data-validation-group="is_active" class="flex items-center gap-2">
            <input type="hidden" name="is_active" value="0">
            <input type="checkbox" name="is_active" value="1" {{ old('is_active', $category->is_active) ? 'checked' : '' }} class="rounded border-slate-300 text-[#800000] focus:ring-[#800000]">
            <label class="text-sm text-slate-700">Active</label>
        </div>
        <button type="submit" class="rounded-xl bg-[#800000] px-5 py-2.5 text-sm font-semibold text-white hover:bg-[#600000]">Update category</button>
    </form>
</div>
@endsection
