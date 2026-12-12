<?php

/*
| Préstamos y el directorio telefónico dejan de ser del técnico de TIC (pedido
| del 2026-12-12). La migración 2027_01_19 deja una base de antes igual que el
| seeder: el rol técnico pierde los dos permisos, el auditor y el coordinador
| de la mesa de ayuda reciben `ver-prestamos`, y lo que TI dio a una persona
| desde Usuarios no se toca.
*/

use App\Models\User;
use Database\Seeders\RolPermisoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(Tests\TestCase::class, RefreshDatabase::class);

const MIGRACION_PRESTAMOS_DIRECTORIO = 'migrations/2027_01_19_000000_permisos_de_prestamos_y_directorio_de_tic.php';

function permisosDelRolTic(string $rol): array
{
    return Role::findByName($rol, 'sanctum')->permissions()->pluck('name')->sort()->values()->all();
}

beforeEach(function () {
    $this->seed(RolPermisoSeeder::class);
    $this->delSeeder = collect(['tecnico-dtic', 'jefe-tic', 'admin-ti', 'auditor', 'coordinador-mesa-ayuda'])
        ->mapWithKeys(fn ($rol) => [$rol => permisosDelRolTic($rol)])->all();

    // Una base de antes: el técnico con préstamos y directorio, y sin el
    // permiso de consultar préstamos.
    Role::findByName('tecnico-dtic', 'sanctum')->givePermissionTo(['gestionar-prestamos', 'gestionar-directorio']);
    Permission::where('name', 'ver-prestamos')->where('guard_name', 'sanctum')->delete();
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

test('deja los roles como el seeder y se puede repetir', function () {
    $migracion = require database_path(MIGRACION_PRESTAMOS_DIRECTORIO);
    $migracion->up();
    $migracion->up();
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    foreach ($this->delSeeder as $rol => $esperados) {
        expect(permisosDelRolTic($rol))->toBe($esperados, $rol);
    }
    expect(Role::findByName('tecnico-dtic', 'sanctum')->permissions->pluck('name'))
        ->not->toContain('gestionar-prestamos')->not->toContain('gestionar-directorio')
        ->and(Role::findByName('jefe-tic', 'sanctum')->hasAllPermissions(['gestionar-prestamos', 'gestionar-directorio']))->toBeTrue()
        ->and(Role::findByName('auditor', 'sanctum')->hasPermissionTo('ver-prestamos'))->toBeTrue()
        ->and(Role::findByName('coordinador-mesa-ayuda', 'sanctum')->hasPermissionTo('ver-prestamos'))->toBeTrue();
});

test('no le quita a una persona lo que TI le dio desde Usuarios', function () {
    $tecnico = User::factory()->create(['primer_login' => false, 'activo' => true]);
    $tecnico->assignRole('tecnico-dtic');
    $tecnico->givePermissionTo('gestionar-prestamos');
    $otro = User::factory()->create(['primer_login' => false, 'activo' => true]);
    $otro->assignRole('tecnico-dtic');

    (require database_path(MIGRACION_PRESTAMOS_DIRECTORIO))->up();
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    expect($tecnico->fresh()->can('gestionar-prestamos'))->toBeTrue()
        ->and($tecnico->fresh()->can('gestionar-directorio'))->toBeFalse()
        ->and($otro->fresh()->can('gestionar-prestamos'))->toBeFalse()
        ->and($otro->fresh()->can('gestionar-directorio'))->toBeFalse();
});

test('al deshacerla, el técnico vuelve a tenerlos y ver-prestamos desaparece', function () {
    $migracion = require database_path(MIGRACION_PRESTAMOS_DIRECTORIO);
    $migracion->up();
    $migracion->down();
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    expect(Role::findByName('tecnico-dtic', 'sanctum')->hasAllPermissions(['gestionar-prestamos', 'gestionar-directorio']))->toBeTrue()
        ->and(Permission::where('name', 'ver-prestamos')->exists())->toBeFalse();
});
