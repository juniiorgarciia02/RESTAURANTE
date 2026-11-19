<?php

namespace Tests\Feature;

use App\Models\CompanySetting;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Cuando el sistema rechaza una acción, el usuario tiene que VER el motivo.
 * Antes, Usuarios y Roles recargaban la pantalla sin decir nada.
 */
class VisibleErrorsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        CompanySetting::create(['name' => 'Super']);
        $this->admin = User::factory()->create(['email' => 'dueno@colmado.test']);
        $this->admin->assignRole('Administrador');
    }

    public function test_deleting_yourself_shows_the_reason(): void
    {
        $this->actingAs($this->admin)->from(route('users.index'))->followingRedirects()
            ->delete(route('users.destroy', $this->admin))
            ->assertOk()->assertSee('No puedes eliminar tu propio usuario.');

        $this->assertNotNull($this->admin->fresh());
    }

    public function test_removing_the_last_admin_role_shows_the_reason(): void
    {
        $this->actingAs($this->admin)->from(route('users.edit', $this->admin))->followingRedirects()
            ->put(route('users.update', $this->admin), ['name' => $this->admin->name, 'email' => $this->admin->email, 'role' => 'Cajero', 'active' => 1])
            ->assertOk()->assertSee('Debe existir al menos un Administrador activo en el sistema.');

        $this->assertTrue($this->admin->fresh()->hasRole('Administrador'));
    }

    public function test_editing_the_admin_role_shows_the_reason(): void
    {
        $role = Role::findByName('Administrador');

        $this->actingAs($this->admin)->from(route('roles.edit', $role))->followingRedirects()
            ->put(route('roles.update', $role), ['name' => 'Administrador', 'permissions' => []])
            ->assertOk()->assertSee('El rol Administrador no se puede modificar');
    }

    /** Toda pantalla que muestra "éxito" debe mostrar también los errores (usa partials.flash). */
    public function test_no_view_shows_success_without_errors(): void
    {
        $offenders = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views'))) as $file) {
            if (!str_ends_with($file->getFilename(), '.blade.php') || str_contains($file->getPathname(), 'partials' . DIRECTORY_SEPARATOR . 'flash')) {
                continue;
            }
            $content = file_get_contents($file->getPathname());
            if (str_contains($content, "session('success')") && !str_contains($content, "session('error')")) {
                $offenders[] = str_replace(resource_path('views') . DIRECTORY_SEPARATOR, '', $file->getPathname());
            }
        }

        $this->assertSame([], $offenders, 'Estas pantallas muestran el éxito pero esconden los errores: use @include(\'partials.flash\').');
    }
}
