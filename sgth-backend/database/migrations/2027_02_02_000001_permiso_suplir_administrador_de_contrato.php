<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * El Jefe de TIC suple al administrador de un contrato
 * (docs/diseno-mantenimientos-y-proveedor-tic.md, §4.4): recibe, devuelve y
 * cierra con el veredicto los tickets escalados al proveedor de cualquier
 * contrato, si el administrador no está. Al administrador no le hace falta:
 * lo es por figurar en el contrato.
 *
 * `suplir-administrador-contrato`, nuevo, para `jefe-tic` y `admin-ti`, que
 * tiene lo del jefe. El coordinador de la mesa de ayuda ve estos tickets,
 * como todos, pero no los gestiona. A otra persona se lo da TI desde Usuarios.
 *
 * Va en una migración y no solo en `RolPermisoSeeder` porque volver a correr
 * el seeder en producción sincroniza los permisos de cada rol y se llevaría
 * los ajustes hechos desde Usuarios. En una base recién creada los roles aún
 * no existen: lo hace el seeder, que ya lo incluye.
 */
return new class extends Migration
{
    private const PERMISO = 'suplir-administrador-contrato';

    private const ROLES = ['jefe-tic', 'admin-ti'];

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
