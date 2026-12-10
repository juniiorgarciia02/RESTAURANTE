<?php

namespace App\Http\Controllers;

use App\Models\DiningArea;
use App\Models\DiningTable;
use App\Models\Modifier;
use App\Models\ModifierGroup;
use App\Models\Product;
use App\Models\RecipeItem;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RestaurantConfigurationController extends Controller
{
    public function index()
    {
        return view('restaurant.configuration.index', [
            'areas' => DiningArea::with('tables')->orderBy('sort')->orderBy('id')->get(),
            'groups' => ModifierGroup::with('modifiers')->orderBy('id')->get(),
            'dishes' => Product::onMenu()->where('kind', 'dish')->with(['modifierGroups', 'recipeItems.ingredient'])->orderBy('name')->get(),
            'ingredients' => Product::where('kind', 'ingredient')->where('active', true)->orderBy('name')->get(),
        ]);
    }

    public function storeArea(Request $request)
    {
        DiningArea::create($request->validate(['name' => ['required', 'string', 'max:100']]) + ['active' => true]);

        return back()->with('success', 'Área creada.');
    }

    public function updateArea(Request $request, DiningArea $area)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'active' => ['nullable', 'boolean'],
        ]);
        $area->update(['name' => $data['name'], 'active' => $request->boolean('active')]);

        return back()->with('success', 'Área actualizada.');
    }

    public function storeTable(Request $request)
    {
        DiningTable::create($request->validate([
            'dining_area_id' => ['required', 'exists:dining_areas,id'],
            'name' => ['required', 'string', 'max:20'],
            'seats' => ['required', 'integer', 'min:1', 'max:255'],
            'shape' => ['nullable', 'in:square,round,rectangle'],
        ]) + ['active' => true]);

        return back()->with('success', 'Mesa creada.');
    }

    public function updateTable(Request $request, DiningTable $table)
    {
        $data = $request->validate([
            'dining_area_id' => ['required', 'exists:dining_areas,id'],
            'name' => ['required', 'string', 'max:20'],
            'seats' => ['required', 'integer', 'min:1', 'max:255'],
            'shape' => ['nullable', 'in:square,round,rectangle'],
            'active' => ['nullable', 'boolean'],
        ]);
        $table->update($data + ['active' => $request->boolean('active')]);

        return back()->with('success', 'Mesa actualizada.');
    }

    public function storeGroup(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'min_select' => ['required', 'integer', 'min:0', 'max:20'],
            'max_select' => ['required', 'integer', 'min:0', 'max:20'],
        ]);
        if ($data['max_select'] > 0 && $data['min_select'] > $data['max_select']) {
            return back()->withErrors(['max_select' => 'El máximo no puede ser menor que el mínimo.']);
        }
        ModifierGroup::create($data + ['active' => true]);

        return back()->with('success', 'Grupo de modificadores creado.');
    }

    public function updateGroup(Request $request, ModifierGroup $group)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'min_select' => ['required', 'integer', 'min:0', 'max:20'],
            'max_select' => ['required', 'integer', 'min:0', 'max:20'],
            'active' => ['nullable', 'boolean'],
        ]);
        if ($data['max_select'] > 0 && $data['min_select'] > $data['max_select']) {
            return back()->withErrors(['max_select' => 'El máximo no puede ser menor que el mínimo.']);
        }
        $group->update($data + ['active' => $request->boolean('active')]);

        return back()->with('success', 'Grupo actualizado.');
    }

    public function storeModifier(Request $request)
    {
        Modifier::create($request->validate([
            'modifier_group_id' => ['required', 'exists:modifier_groups,id'],
            'name' => ['required', 'string', 'max:100'],
            'price' => ['required', 'numeric', 'min:0'],
            'ingredient_id' => ['nullable', 'exists:products,id'],
            'ingredient_quantity' => ['nullable', 'numeric', 'min:0'],
        ]) + ['active' => true]);

        return back()->with('success', 'Modificador creado.');
    }

    public function updateModifier(Request $request, Modifier $modifier)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'price' => ['required', 'numeric', 'min:0'],
            'ingredient_id' => ['nullable', 'exists:products,id'],
            'ingredient_quantity' => ['nullable', 'numeric', 'min:0'],
            'active' => ['nullable', 'boolean'],
        ]);
        $modifier->update($data + ['active' => $request->boolean('active')]);

        return back()->with('success', 'Opción actualizada.');
    }

    public function syncProductGroups(Request $request, Product $product)
    {
        abort_unless($product->kind === 'dish', 404);
        $data = $request->validate([
            'modifier_group_ids' => ['nullable', 'array'],
            'modifier_group_ids.*' => ['integer', 'exists:modifier_groups,id'],
        ]);
        $product->modifierGroups()->sync($data['modifier_group_ids'] ?? []);

        return back()->with('success', 'Grupos del plato actualizados.');
    }

    public function storeRecipe(Request $request)
    {
        $data = $request->validate([
            'product_id' => ['required', Rule::exists('products', 'id')->where('kind', 'dish')],
            'ingredient_id' => ['required', Rule::exists('products', 'id')->where('kind', 'ingredient'), 'different:product_id'],
            'quantity' => ['required', 'numeric', 'gt:0'],
        ]);
        RecipeItem::updateOrCreate(
            ['product_id' => $data['product_id'], 'ingredient_id' => $data['ingredient_id']],
            ['quantity' => $data['quantity']]
        );

        return back()->with('success', 'Receta guardada.');
    }

    public function destroyRecipe(RecipeItem $recipe)
    {
        $recipe->delete();

        return back()->with('success', 'Ingrediente eliminado de la receta.');
    }

    public function toggleAvailability(Request $request, Product $product)
    {
        abort_unless($product->kind === 'dish', 404);
        $product->update(['active' => $request->boolean('active')]);

        return back()->with('success', $product->active ? 'Plato disponible.' : 'Plato marcado como agotado.');
    }
}
