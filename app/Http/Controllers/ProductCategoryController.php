<?php

namespace App\Http\Controllers;

use App\Models\ProductCategory;
use Illuminate\Http\Request;

class ProductCategoryController extends Controller
{
    public function index()
    {
        $categories = ProductCategory::latest()
            ->paginate(15);

        return view(
            'product-categories.index',
            compact('categories')
        );
    }

    public function create()
    {
        return view(
            'product-categories.create'
        );
    }

    /** Nombre obligatorio y sin repetir (se guarda en MAYÚSCULA, así "Bebidas" = "BEBIDAS"). */
    private function validateCategory(Request $request, ?ProductCategory $category = null): void
    {
        $request->merge(['name' => \App\Support\DominicanFormat::upper($request->input('name'))]);

        $request->validate([
            'name' => ['required', 'string', 'max:100', \Illuminate\Validation\Rule::unique('product_categories', 'name')->ignore($category?->id)],
            'description' => 'nullable|string|max:500',
            'station' => ['nullable', 'in:kitchen,bar,none'],
        ], [
            'name.required' => 'Escriba el nombre de la categoría.',
            'name.unique' => 'Ya existe una categoría con ese nombre.',
        ]);
    }

    public function store(Request $request)
    {
        $this->validateCategory($request);

        ProductCategory::create([

            'name' => $request->name,
            'description' => $request->description,
            'station' => $request->input('station', 'kitchen'),
            'active' => $request->has('active')

        ]);

        return redirect()
            ->route('product-categories.index')
            ->with(
                'success',
                'Categoría creada correctamente'
            );
    }

    public function edit(
        ProductCategory $productCategory
    ) {

        return view(
            'product-categories.edit',
            compact('productCategory')
        );
    }

    public function update(
        Request $request,
        ProductCategory $productCategory
    ) {
        $this->validateCategory($request, $productCategory);

        $productCategory->update([

            'name' => $request->name,
            'description' => $request->description,
            'station' => $request->input('station', 'kitchen'),
            'active' => $request->has('active')

        ]);

        return redirect()
            ->route('product-categories.index')
            ->with(
                'success',
                'Categoría actualizada'
            );
    }

    public function destroy(
        ProductCategory $productCategory
    ) {

        $productCategory->delete();

        return back()
            ->with(
                'success',
                'Categoría eliminada'
            );
    }
}
