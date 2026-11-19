<?php
namespace App\Http\Controllers;

use App\Models\ExpenseCategory;
use Illuminate\Http\Request;

class ExpenseCategoryController extends Controller
{
    public function index()
    {
        $categories = ExpenseCategory::latest()->paginate(10);

        return view('expense-categories.index', compact('categories'));
    }

    public function create()
    {
        return view('expense-categories.create');
    }

    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:100|unique:expense_categories,name',
        ]);

        ExpenseCategory::create([
            'name' => $request->name,
            'active' => $request->has('active')
        ]);

        return redirect()
            ->route('expense-categories.index')
            ->with('success', 'Categoría creada');
    }

    public function edit(ExpenseCategory $expenseCategory)
    {
        return view('expense-categories.edit', compact('expenseCategory'));
    }

    public function update(Request $request, ExpenseCategory $expenseCategory)
    {
        $request->validate([
            'name' => 'required|string|max:100|unique:expense_categories,name,' . $expenseCategory->id,
        ]);

        $expenseCategory->update([
            'name' => $request->name,
            'active' => $request->has('active')
        ]);

        return redirect()->route('expense-categories.index')->with('success', 'Categoría actualizada.');
    }

    public function destroy(ExpenseCategory $expenseCategory)
    {
        // Con gastos registrados no se borra (los reportes la necesitan): se desactiva
        if ($expenseCategory->expenses()->exists()) {
            $expenseCategory->update(['active' => false]);

            return back()->with('success', 'La categoría tiene gastos registrados; se desactivó en lugar de eliminarse.');
        }

        $expenseCategory->delete();

        return back()->with('success', 'Categoría eliminada.');
    }
}