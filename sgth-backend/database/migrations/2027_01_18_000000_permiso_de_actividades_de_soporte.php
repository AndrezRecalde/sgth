<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Las actividades de soporte técnico (pedido del 2026-12-11): cada técnico ve
 * y exporta las suyas con el permiso que ya usa para trabajar; ver las de
 * cualquier técnico es `ver-actividades-soporte-todos`, del jefe de TIC, de
 * admin-ti —que lleva todo lo del jefe— y del coordinador de la mesa de ayuda.
 *
 * Va en una migración y no solo en `RolPermisoSeeder` porque volver a correr el
 * seeder en producción sincroniza los permisos de cada rol y se llevaría los
 * ajustes hechos desde Usuarios. En una base recién creada los roles aún no
 * existen: lo hace el seeder, que ya lo incluye.
 */
return new class extends Migration
{
    private const PERMISO = 'ver-actividades-soporte-todos';

    private const ROLES = ['jefe-tic', 'admin-ti', 'coordinador-mesa-ayuda'];

    public function up(): void
    {
        Permission::firstOrCreate(['name' => self::PERMISO, 'guard_name' => 'sanctum']);

        foreach (self::ROLES as $nombre) {
            Role::where('name', $nombre)->where('guard_name', 'sanctum')->first()?->givePermissionTo(self::PERMISO);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::where('name', self::PERMISO)->where('guard_name', 'sanctum')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
