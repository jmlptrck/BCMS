@extends('layouts.app')

@section('content')
<div class="space-y-4">
    @include('layouts.module-header', [
        'title' => 'Case categories',
        'actionLabel' => 'New category',
        'actionUrl' => route('categories.create'),
    ])

    <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        @if($categories->hasPages())
            @include('layouts.compact-pagination', ['paginator' => $categories, 'navigationLabel' => 'Case category pagination'])
        @endif
        <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
            <thead class="bg-slate-50 text-slate-700">
                <tr>
                    <th class="px-4 py-3 font-semibold">Name</th>
                    <th class="px-4 py-3 font-semibold">Description</th>
                    <th class="px-4 py-3 font-semibold">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($categories as $category)
                    <tr class="border-b border-slate-200 last:border-0">
                        <td class="px-4 py-3 font-medium text-slate-900">{{ $category->name }}</td>
                        <td class="px-4 py-3 text-slate-600">{{ $category->description ?: '—' }}</td>
                        <td class="px-4 py-3 space-x-2">
                            <a href="{{ route('categories.edit', $category) }}" class="text-[#800000] hover:underline">Edit</a>
                            @if(auth()->user()?->canAccess('manage_categories'))
                                <form method="POST" action="{{ route('categories.destroy', $category) }}" class="inline" data-confirm="Delete this category? Categories linked to complaints cannot be deleted.">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="text-red-700 hover:underline">Delete</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="3" class="px-4 py-8 text-center text-slate-500">No categories available.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
