<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    /**
     * Permisos agrupados (el grupo se usa para mostrarlos en el formulario de roles).
     */
    public const PERMISSIONS = [
        'General' => [
            'dashboard.view' => 'Ver dashboard',
        ],
        'Ventas' => [
            'sales.create' => 'Vender (punto de venta)',
            'sales.view' => 'Ver historial de ventas',
            'sales.discount' => 'Aplicar descuentos',
            'sales.void' => 'Anular ventas',
            'sales.return' => 'Devoluciones (notas de crédito)',
            'customers.manage' => 'Gestionar clientes',
        ],
        'Restaurante' => [
            'orders.take' => 'Tomar pedidos (mesero)',
            'orders.all' => 'Ver y atender cuentas de otros meseros',
            'orders.bill' => 'Cobrar cuentas en caja',
            'orders.cancel' => 'Anular platos ya enviados y cuentas',
            'orders.waive_service' => 'Quitar la propina legal',
            'kitchen.view' => 'Pantalla de cocina y bar',
            'dining.manage' => 'Mesas, áreas y modificadores',
        ],
        'Cuentas' => [
            'receivables.manage' => 'Cuentas por cobrar (abonos de clientes)',
            'payables.manage' => 'Cuentas por pagar (pagos a suplidores)',
        ],
        'Caja' => [
            'cash.operate' => 'Abrir y cerrar su turno de caja',
            'cash.supervise' => 'Ver y cerrar turnos de otros cajeros',
            'cash-registers.manage' => 'Crear y editar cajas',
            'expenses.manage' => 'Gastos',
        ],
        'Inventario' => [
            'products.manage' => 'Productos y categorías',
            'purchases.manage' => 'Compras y suplidores',
            'inventory.manage' => 'Ajustes y kardex',
        ],
        'Fiscal y reportes' => [
            'reports.view' => 'Reportes',
            'reports.fiscal' => 'Reportes DGII (606, 607, 608)',
            'ecf.manage' => 'Monitor de facturación electrónica',
            'ncf-sequences.view' => 'Ver comprobantes fiscales',
            'ncf-sequences.manage' => 'Gestionar rangos de NCF',
        ],
        'Administración' => [
            'company-settings.view' => 'Ver datos de la empresa',
            'company-settings.edit' => 'Editar datos de la empresa',
            'admin.view' => 'Usuarios, roles y respaldos',
            'activity-log.view' => 'Bitácora de actividad',
        ],
    ];

    public function run(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $all = collect(self::PERMISSIONS)->flatMap(fn ($group) => array_keys($group));

        foreach ($all as $permission) {
            Permission::firstOrCreate(['name' => $permission]);
        }

        // El Administrador siempre tiene todos los permisos (incluidos los nuevos de cada actualización)
        Role::firstOrCreate(['name' => 'Administrador'])->syncPermissions(Permission::all());

        // Los demás roles solo reciben sus permisos al crearse: si el cliente los
        // ajustó y se vuelve a correr el seeder en una actualización, no se pierde.
        $seedRole = function (string $name, array $permissions) {
            $role = Role::firstOrCreate(['name' => $name]);

            if ($role->wasRecentlyCreated) {
                $role->syncPermissions($permissions);
            }
        };

        $seedRole('Cajero', [
            'sales.create',
            'cash.operate',
            'customers.manage',
            'orders.take',
            'orders.all',
            'orders.bill',
        ]);

        $seedRole('Mesero', [
            'orders.take',
        ]);

        // Cocina y bar: solo la pantalla de comandas
        $seedRole('Cocina', [
            'kitchen.view',
        ]);

        $seedRole('Supervisor', [
            'orders.take',
            'orders.all',
            'orders.bill',
            'orders.cancel',
            'orders.waive_service',
            'kitchen.view',
            'dashboard.view',
            'sales.create',
            'sales.view',
            'sales.discount',
            'sales.void',
            'sales.return',
            'customers.manage',
            'receivables.manage',
            'cash.operate',
            'cash.supervise',
            'expenses.manage',
            'reports.view',
            'ncf-sequences.view',
        ]);

        $seedRole('Inventario', [
            'dashboard.view',
            'products.manage',
            'purchases.manage',
            'inventory.manage',
        ]);

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
}
