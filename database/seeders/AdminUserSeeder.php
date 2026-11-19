<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        // En local/testing usamos una contraseña fija y conocida para facilitar
        // el desarrollo. Fuera de ahí, se puede fijar con ADMIN_DEFAULT_PASSWORD
        // en el .env; si no se define, se genera una aleatoria y se imprime en
        // consola para que quien despliegue la capture y la cambie.
        $defaultPassword = env('ADMIN_DEFAULT_PASSWORD');

        if (!$defaultPassword) {
            $defaultPassword = app()->environment(['local', 'testing'])
                ? '1234'
                : Str::random(16);
        }

        // En la instalación del cliente: ADMIN_EMAIL=dueño@empresa.com en el .env
        $adminEmail = env('ADMIN_EMAIL') ?: 'admin@admin.com';

        if (!app()->environment(['local', 'testing']) && !env('ADMIN_DEFAULT_PASSWORD')) {
            $this->command?->warn("Contraseña generada para {$adminEmail}: {$defaultPassword} (cámbiala después de iniciar sesión).");
        }

        if (!app()->environment(['local', 'testing']) && $adminEmail === 'admin@admin.com') {
            $this->command?->warn('El administrador se creó como admin@admin.com. Defina ADMIN_EMAIL en el .env o cambie el correo desde Usuarios.');
        }

        $user = User::firstOrCreate(
            [
                'email' => $adminEmail
            ],
            [
                'name' => 'Administrador',
                'password' => Hash::make($defaultPassword),
            ]
        );

        $role = Role::where('name', 'Administrador')->first();

        if ($role) {
            $user->assignRole($role);
        }

        // El cajero de prueba solo existe en desarrollo; en producción los
        // cajeros se crean desde Usuarios con su propia clave.
        if (!app()->environment(['local', 'testing'])) {
            return;
        }

        $user = User::firstOrCreate(
            [
                'email' => 'cajero@supermercado.local'
            ],
            [
                'name' => 'Cajero',
                'password' => Hash::make($defaultPassword),
            ]
        );

        $role = Role::where('name', 'Cajero')->first();

        if ($role) {
            $user->assignRole($role);
        }
    }
}