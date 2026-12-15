<?php

/*
| El técnico de TIC deja de controlar el inventario (pedido del 2026-12-12).
| `operar-inventario-ti` es el trabajo de campo; `gestionar-inventario-ti`
| queda para el control, del jefe, admin-ti y el coordinador. La migración
| 2027_01_20 deja una base de antes igual que el seeder, sin tocar lo que TI
| dio a una persona desde Usuarios.
|
| Las rutas se prueban con el cuerpo vacío: un 422 dice que el permiso dejó
| pasar y que lo frenó la validación; un 403, que el permiso no alcanza.
*/

use App\Models\User;
use Database\Seeders\RolPermisoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(Tests\TestCase::class, RefreshDatabase::class);

const MIGRACION_CONTROL_INVENTARIO = 'migrations/2027_01_20_000000_separar_el_control_del_inventario_de_tic.php';

function permisosDelRolInventario(string $rol): array
{
    return Role::findByName($rol, 'sanctum')->permissions()->pluck('name')->sort()->values()->all();
}

function usuarioDeInventario(string $rol): User
{
    $u = User::factory()->create(['primer_login' => false, 'activo' => true]);
    $u->assignRole($rol);

    return $u;
}

beforeEach(function () {
    $this->seed(RolPermisoSeeder::class);
});

test('la migración deja los roles como el seeder, se puede repetir y deshacer', function () {
    $delSeeder = collect(['tecnico-dtic', 'jefe-tic', 'admin-ti', 'coordinador-mesa-ayuda', 'auditor'])
        ->mapWithKeys(fn ($rol) => [$rol => permisosDelRolInventario($rol)])->all();

    // Una base de antes: el técnico con el control y sin el permiso de campo.
    Role::findByName('tecnico-dtic', 'sanctum')->givePermissionTo('gestionar-inventario-ti');
    Permission::where('name', 'operar-inventario-ti')->where('guard_name', 'sanctum')->delete();
    $conElControl = usuarioDeInventario('tecnico-dtic');
    $conElControl->givePermissionTo('gestionar-inventario-ti');
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $migracion = require database_path(MIGRACION_CONTROL_INVENTARIO);
    $migracion->up();
    $migracion->up();
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    foreach ($delSeeder as $rol => $esperados) {
        expect(permisosDelRolInventario($rol))->toBe($esperados, $rol);
    }
    // El técnico al que TI le dio el control desde Usuarios lo conserva.
    expect($conElControl->fresh()->can('gestionar-inventario-ti'))->toBeTrue()
        ->and(usuarioDeInventario('tecnico-dtic')->can('gestionar-inventario-ti'))->toBeFalse();

    $migracion->down();
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    expect(Role::findByName('tecnico-dtic', 'sanctum')->hasPermissionTo('gestionar-inventario-ti'))->toBeTrue()
        ->and(Permission::where('name', 'operar-inventario-ti')->exists())->toBeFalse();
});

test('el técnico hace el trabajo de campo', function () {
    $tecnico = usuarioDeInventario('tecnico-dtic');

    foreach ([
        'inventario/asignaciones',
        'inventario/bajas',
        'inventario/consumibles/entregas',
        'inventario/solicitudes-bodega',
        // El suyo, desde el 2026-12-14 (MantenimientoTest).
        'inventario/mantenimientos',
    ] as $ruta) {
        $this->actingAs($tecnico, 'sanctum')->postJson("/api/v1/{$ruta}", [])->assertStatus(422);
    }
    $this->actingAs($tecnico, 'sanctum')->getJson('/api/v1/inventario/bienes')->assertOk();
});

test('el técnico no controla el inventario; el jefe y el coordinador sí', function () {
    $control = [
        ['post', 'inventario/bienes'],
        ['post', 'inventario/tipos'],
        ['post', 'inventario/constataciones'],
        ['post', 'inventario/campanias'],
        ['post', 'inventario/consumibles'],
        ['post', 'inventario/consumibles/ingresos'],
    ];

    $tecnico = usuarioDeInventario('tecnico-dtic');
    foreach ($control as [$metodo, $ruta]) {
        $this->actingAs($tecnico, 'sanctum')->json($metodo, "/api/v1/{$ruta}", [])->assertForbidden();
    }

    foreach (['jefe-tic', 'coordinador-mesa-ayuda'] as $rol) {
        $quien = usuarioDeInventario($rol);
        foreach ($control as [$metodo, $ruta]) {
            $this->actingAs($quien, 'sanctum')->json($metodo, "/api/v1/{$ruta}", [])->assertStatus(422);
        }
    }

    // Con el control dado por TI desde Usuarios, el técnico también.
    $tecnico->givePermissionTo('gestionar-inventario-ti');
    $this->actingAs($tecnico->fresh(), 'sanctum')->postJson('/api/v1/inventario/bienes', [])->assertStatus(422);
});

test('el auditor sigue solo consultando', function () {
    $auditor = usuarioDeInventario('auditor');

    $this->actingAs($auditor, 'sanctum')->getJson('/api/v1/inventario/bienes')->assertOk();
    $this->actingAs($auditor, 'sanctum')->postJson('/api/v1/inventario/asignaciones', [])->assertForbidden();
    $this->actingAs($auditor, 'sanctum')->postJson('/api/v1/inventario/bienes', [])->assertForbidden();
});
