<?php

/*
| El jefe de TIC suple al administrador de un contrato en los tickets escalados
| al proveedor (docs/diseno-mantenimientos-y-proveedor-tic.md, §4.4). La
| migración 2027_02_02_000001 deja una base de antes igual que el seeder: el
| permiso, para jefe-tic y admin-ti, y no para el coordinador ni el técnico.
*/

use Database\Seeders\RolPermisoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(Tests\TestCase::class, RefreshDatabase::class);

const MIGRACION_SUPLIR_ADMINISTRADOR = 'migrations/2027_02_02_000001_permiso_suplir_administrador_de_contrato.php';

function permisosDelRolSuplente(string $rol): array
{
    return Role::findByName($rol, 'sanctum')->permissions()->pluck('name')->sort()->values()->all();
}

beforeEach(function () {
    $this->seed(RolPermisoSeeder::class);
    $this->delSeeder = collect(['jefe-tic', 'admin-ti', 'coordinador-mesa-ayuda', 'tecnico-dtic'])
        ->mapWithKeys(fn ($rol) => [$rol => permisosDelRolSuplente($rol)])->all();

    // Una base de antes: sin el permiso.
    Permission::where('name', 'suplir-administrador-contrato')->where('guard_name', 'sanctum')->delete();
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

test('deja los roles como el seeder y se puede repetir', function () {
    $migracion = require database_path(MIGRACION_SUPLIR_ADMINISTRADOR);
    $migracion->up();
    $migracion->up();
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    foreach ($this->delSeeder as $rol => $esperados) {
        expect(permisosDelRolSuplente($rol))->toBe($esperados, $rol);
    }
    expect(Role::findByName('jefe-tic', 'sanctum')->hasPermissionTo('suplir-administrador-contrato'))->toBeTrue()
        ->and(Role::findByName('admin-ti', 'sanctum')->hasPermissionTo('suplir-administrador-contrato'))->toBeTrue()
        ->and(Role::findByName('coordinador-mesa-ayuda', 'sanctum')->permissions->pluck('name'))->not->toContain('suplir-administrador-contrato')
        ->and(Role::findByName('tecnico-dtic', 'sanctum')->permissions->pluck('name'))->not->toContain('suplir-administrador-contrato');
});

test('al deshacerla, el permiso desaparece', function () {
    $migracion = require database_path(MIGRACION_SUPLIR_ADMINISTRADOR);
    $migracion->up();
    $migracion->down();

    expect(Permission::where('name', 'suplir-administrador-contrato')->exists())->toBeFalse();
});
