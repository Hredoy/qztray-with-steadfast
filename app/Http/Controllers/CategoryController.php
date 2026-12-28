<?php

namespace App\Http\Controllers;

use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class CategoryController extends Controller
{
    public function index()
    {
        return Inertia::render('catalog/Categories', [
            'rows' => Category::withCount(['products', 'children'])->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', 'unique:categories,name'],
            'parent_id' => ['nullable', 'integer', 'exists:categories,id'],
        ] + Category::IMAGE_RULES);

        $category = Category::create(Arr::only($data, ['name', 'parent_id']));
        $category->saveImage($request);

        return $request->wantsJson() ? response()->json(['category' => $category]) : back();
    }

    public function update(Request $request, Category $category)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', 'unique:categories,name,'.$category->id],
            'parent_id' => ['nullable', 'integer', 'exists:categories,id'],
        ] + Category::IMAGE_RULES);
        if (! empty($data['parent_id']) && $category->hasInTree((int) $data['parent_id'])) {
            throw ValidationException::withMessages(['parent_id' => __('A category cannot be moved under itself.')]);
        }
        $category->update(Arr::only($data, ['name', 'parent_id']));
        $category->saveImage($request);

        return back();
    }

    public function destroy(Category $category)
    {
        if ($category->products()->exists() || $category->children()->exists()) {
            throw ValidationException::withMessages(['category' => __('Category has products or sub-categories.')]);
        }
        $category->delete();

        return back();
    }
}
