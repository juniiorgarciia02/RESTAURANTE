<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use Illuminate\Http\Request;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

class RoleController extends Controller
{
    public function index()
    {
        $roles = Role::with('permissions')->get();

        return view('roles.index', compact('roles'));
    }

    public function create()
    {
        $permissions = Permission::all();

        return view('roles.create', compact('permissions'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|max:50|unique:roles,name',
            'permissions' => 'array',
            'permissions.*' => 'exists:permissions,name',
        ], [
            'name.unique' => 'Ya existe un rol con ese nombre.',
        ]);

        $role = Role::create([
            'name' => $request->name
        ]);

        $role->syncPermissions($request->permissions ?? []);

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        ActivityLog::record(
            'role.create',
            "Creó el rol {$role->name} con " . count($request->permissions ?? []) . ' permiso(s)',
            $role
        );

        return redirect()->route('roles.index')
            ->with('success', 'Rol creado correctamente');
    }

    public function edit(Role $role)
    {
        $permissions = Permission::all();

        return view('roles.edit', compact('role', 'permissions'));
    }

    public function update(Request $request, Role $role)
    {
        $request->validate([
            'name' => 'required|max:50|unique:roles,name,' . $role->id,
            'permissions' => 'array',
            'permissions.*' => 'exists:permissions,name',
        ], [
            'name.unique' => 'Ya existe un rol con ese nombre.',
        ]);

        // El rol Administrador es fijo: el sistema depende de su nombre y debe
        // conservar todos los permisos para que nadie quede fuera del panel.
        if ($role->name === 'Administrador') {
            return back()->with('error', 'El rol Administrador no se puede modificar: siempre tiene todos los permisos.');
        }

        $oldPermissions = $role->permissions->pluck('name')->sort()->values();

        $role->update([
            'name' => $request->name
        ]);

        $role->syncPermissions($request->permissions ?? []);

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $newPermissions = collect($request->permissions ?? [])->sort()->values();

        ActivityLog::record(
            'role.update',
            "Actualizó el rol {$role->name} ({$newPermissions->count()} permiso(s))"
                . ($oldPermissions->all() !== $newPermissions->all() ? ' - permisos modificados' : ''),
            $role
        );

        return redirect()->route('roles.index')
            ->with('success', 'Rol actualizado correctamente');
    }
}