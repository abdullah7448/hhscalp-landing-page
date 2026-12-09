<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Categories: sent to Meta as content_category. */
class CategoryController extends Controller
{
    public function index()
    {
        return view('admin.categories.index', ['categories' => Category::withCount('products')->orderBy('sort_order')->orderBy('name')->get()]);
    }

    public function create()
    {
        return view('admin.categories.form', ['category' => new Category(['is_active' => true])]);
    }

    public function store(Request $request)
    {
        Category::create($this->data($request));

        return redirect()->route('admin.categories.index')->with('ok', 'Category added.');
    }

    public function edit(Category $category)
    {
        return view('admin.categories.form', compact('category'));
    }

    public function update(Request $request, Category $category)
    {
        $category->update($this->data($request, $category));

        return redirect()->route('admin.categories.index')->with('ok', 'Category saved.');
    }

    public function destroy(Category $category)
    {
        $category->delete(); // products keep working, their category becomes empty

        return redirect()->route('admin.categories.index')->with('ok', 'Category deleted.');
    }

    private function data(Request $request, ?Category $category = null): array
    {
        $v = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('categories', 'name')->ignore($category?->id)],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ]);

        return [
            'name' => $v['name'],
            'slug' => $category?->slug ?? $this->slug($v['name']),
            'sort_order' => (int) ($v['sort_order'] ?? 0),
            'is_active' => $request->boolean('is_active'),
        ];
    }

    private function slug(string $name): string
    {
        $base = Str::slug($name) ?: 'category';
        $slug = $base;
        for ($i = 2; Category::where('slug', $slug)->exists(); $i++) {
            $slug = $base.'-'.$i;
        }

        return $slug;
    }
}
