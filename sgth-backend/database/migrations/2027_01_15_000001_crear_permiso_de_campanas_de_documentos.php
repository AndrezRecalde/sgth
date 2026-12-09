<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * `gestionar-campanas-documentos`: abrir, prorrogar y cerrar las campañas con
 * las que Talento Humano pide la cédula y la papeleta, y ver su avance
 * (docs/diseno-actualizacion-documentos-identidad.md, D1). Solo admin-uath.
 *
 * Validar lo que entregan los servidores no necesita permiso nuevo: va con
 * `cargar-documentos`, que ya tienen admin-uath y asistente-uath, porque
 * validar es archivar en el expediente (D1).
 *
 * Va en una migración y no solo en `RolPermisoSeeder` porque volver a correr el
 * seeder en producción sincroniza los permisos de cada rol y se llevaría los
 * ajustes hechos desde Usuarios. Aquí solo se agrega a admin-uath, si existe;
 * en una base nueva lo crea el seeder, que ya lo incluye.
 */
return new class extends Migration
{
    private const PERMISO = 'gestionar-campanas-documentos';

    private const ROLES = ['admin-uath'];

    public function up(): void
    {
        $permiso = Permission::firstOrCreate(['name' => self::PERMISO, 'guard_name' => 'sanctum']);

        foreach (self::ROLES as $rol) {
            Role::where('name', $rol)->where('guard_name', 'sanctum')->first()
                ?->givePermissionTo($permiso);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::where('name', self::PERMISO)->where('guard_name', 'sanctum')->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
