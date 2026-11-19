<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    public function index()
    {
        $users = User::with('roles')->latest()->paginate(15);

        return view('users.index', compact('users'));
    }

    public function create()
    {
        $user = new User();

        $roles = Role::orderBy('name')->get();

        return view('users.form', compact('user', 'roles'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|max:255',
            'email' => 'required|email|unique:users,email',
            'password' => ['required', 'confirmed', Password::defaults()],
            'role' => 'nullable|exists:roles,name',
        ]);

        $user = User::create($request->only(['name', 'email', 'password']));

        if ($request->filled('role')) {
            $user->syncRoles([$request->role]);
        }

        ActivityLog::record(
            'user.create',
            "Creó el usuario {$user->name} ({$user->email})" . ($request->filled('role') ? " con rol {$request->role}" : ''),
            $user
        );

        return redirect()
            ->route('users.index')
            ->with('success', 'Usuario creado correctamente.');
    }

    public function edit(User $user)
    {
        $roles = Role::orderBy('name')->get();

        return view('users.form', compact('user', 'roles'));
    }

    public function update(Request $request, User $user)
    {
        $request->validate([
            'name' => 'required|max:255',
            'email' => [
                'required',
                'email',
                Rule::unique('users')->ignore($user->id),
            ],
            'password' => ['nullable', 'confirmed', Password::defaults()],
            'role' => 'nullable|exists:roles,name',
        ]);

        $data = $request->only([
            'name',
            'email',
        ]);

        $data['active'] = $user->id === Auth::id() ? true : $request->boolean('active');

        // Siempre debe quedar al menos un Administrador activo
        $losesAdmin = $user->hasRole('Administrador')
            && ($request->input('role') !== 'Administrador' || !$data['active']);

        if ($losesAdmin && User::role('Administrador')->where('active', true)->whereKeyNot($user->id)->doesntExist()) {
            return back()->withInput()->with('error', 'Debe existir al menos un Administrador activo en el sistema.');
        }

        if ($request->filled('password')) {
            $data['password'] = $request->password;
        }

        $oldRole = $user->roles->first()?->name;

        $user->update($data);

        $user->syncRoles($request->filled('role') ? [$request->role] : []);

        $newRole = $request->filled('role') ? $request->role : null;

        $description = "Actualizó el usuario {$user->name} ({$user->email})";

        if ($oldRole !== $newRole) {
            $description .= '. Rol: ' . ($oldRole ?? 'sin rol') . ' → ' . ($newRole ?? 'sin rol');
        }

        ActivityLog::record('user.update', $description, $user);

        return redirect()
            ->route('users.index')
            ->with('success', 'Usuario actualizado correctamente.');
    }

    public function destroy(User $user)
    {
        if ($user->id === Auth::id()) {
            return back()->with('error', 'No puedes eliminar tu propio usuario.');
        }

        if ($user->hasRole('Administrador') && User::role('Administrador')->count() <= 1) {
            return back()->with('error', 'Debe existir al menos un Administrador en el sistema.');
        }

        // Con historial (ventas, turnos, compras, gastos, movimientos...) no se
        // borra: se desactiva para conservar la auditoría. Se intenta borrar y,
        // si alguna tabla lo referencia, la base de datos lo impide.
        try {
            \Illuminate\Support\Facades\DB::transaction(function () use ($user) {
                ActivityLog::record('user.delete', "Eliminó el usuario {$user->name} ({$user->email})", $user);
                $user->delete();
            });
        } catch (\Illuminate\Database\QueryException $e) {
            $user->update(['active' => false]);

            ActivityLog::record('user.deactivate', "Desactivó el usuario {$user->name} ({$user->email})", $user);

            return back()->with('success', 'El usuario tiene operaciones registradas; se desactivó y ya no puede iniciar sesión.');
        }

        return back()->with('success', 'Usuario eliminado.');
    }
}