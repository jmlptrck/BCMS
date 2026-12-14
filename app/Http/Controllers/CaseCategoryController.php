<?php

namespace App\Http\Controllers;

use App\Models\CaseCategory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class CaseCategoryController extends Controller
{
    public function index(): View
    {
        $categories = CaseCategory::orderBy('sort_order')->orderBy('id')->paginate(12);

        return view('categories.index', compact('categories'));
    }

    public function create()
    {
        return view('categories.create');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', 'unique:case_categories,name'],
            'description' => ['nullable', 'string'],
            'sort_order' => ['nullable', 'integer'],
            'is_active' => ['required', 'boolean'],
        ]);

        CaseCategory::create($validated);

        return redirect()->route('categories.index')->with('success', 'Case category added.');
    }

    public function edit(CaseCategory $category)
    {
        return view('categories.edit', compact('category'));
    }

    public function update(Request $request, CaseCategory $category)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', 'unique:case_categories,name,'.$category->id],
            'description' => ['nullable', 'string'],
            'sort_order' => ['nullable', 'integer'],
            'is_active' => ['required', 'boolean'],
        ]);

        $category->update($validated);

        return redirect()->route('categories.index')->with('success', 'Case category updated.');
    }

    public function destroy(CaseCategory $category)
    {
        if (! Auth::user()?->canAccess('manage_categories')) {
            abort(403);
        }

        if ($category->cases()->withTrashed()->exists()) {
            return redirect()->route('categories.index')
                ->with('error', 'This category is linked to complaint records and cannot be deleted.');
        }

        $category->delete();

        return redirect()->route('categories.index')->with('success', 'Case category removed.');
    }
}
