<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Préstamos y el directorio telefónico dejan de ser del técnico de TIC
 * (pedido del 2026-12-12):
 *
 * - El rol `tecnico-dtic` pierde `gestionar-prestamos` y `gestionar-directorio`.
 *   El jefe de TIC y admin-ti los conservan; a un técnico se los da TI desde
 *   Usuarios. Los permisos dados así a una persona no se tocan.
 * - Consultar los préstamos deja de colgar de los permisos de inventario: va
 *   con `ver-prestamos`, nuevo, del auditor y del coordinador de la mesa de
 *   ayuda, que hasta hoy los veían por `ver-inventario-ti`.
 *
 * Va en una migración y no solo en `RolPermisoSeeder` porque volver a correr el
 * seeder en producción sincroniza los permisos de cada rol y se llevaría los
 * ajustes hechos desde Usuarios. En una base recién creada los roles aún no
 * existen: lo hace el seeder, que ya lo incluye.
 */
return new class extends Migration
{
    private const VER_PRESTAMOS = 'ver-prestamos';

    private const CONSULTAN_PRESTAMOS = ['auditor', 'coordinador-mesa-ayuda'];

    private const QUITADOS_AL_TECNICO = ['gestionar-prestamos', 'gestionar-directorio'];

    public function up(): void
    {
        Permission::firstOrCreate(['name' => self::VER_PRESTAMOS, 'guard_name' => 'sanctum']);

        foreach (self::CONSULTAN_PRESTAMOS as $nombre) {
            $this->rol($nombre)?->givePermissionTo(self::VER_PRESTAMOS);
        }

        // `contains` y no `hasPermissionTo`: este lanza si el permiso no existe.
        $tecnico = $this->rol('tecnico-dtic');
        foreach (self::QUITADOS_AL_TECNICO as $permiso) {
            if ($tecnico?->permissions->contains('name', $permiso)) {
                $tecnico->revokePermissionTo($permiso);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $tecnico = $this->rol('tecnico-dtic');
        foreach (self::QUITADOS_AL_TECNICO as $permiso) {
            if (Permission::where('name', $permiso)->where('guard_name', 'sanctum')->exists()) {
                $tecnico?->givePermissionTo($permiso);
            }
        }

        Permission::where('name', self::VER_PRESTAMOS)->where('guard_name', 'sanctum')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function rol(string $nombre): ?Role
    {
        return Role::where('name', $nombre)->where('guard_name', 'sanctum')->first();
    }
};
