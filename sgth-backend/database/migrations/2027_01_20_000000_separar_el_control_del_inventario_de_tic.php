<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * El técnico de TIC deja de controlar el inventario (pedido del 2026-12-12):
 *
 * - `operar-inventario-ti`, nuevo, es el trabajo de campo: entregar, devolver
 *   y traspasar equipos, escanear en la constatación, proponer bajas, entregar
 *   consumibles y, en sus tickets, la solicitud a bodega y su despacho. Lo
 *   tienen el técnico, el jefe de TIC, admin-ti y el coordinador.
 * - `gestionar-inventario-ti` queda para el control (alta y edición de equipos,
 *   catálogos, almacén, campañas, constataciones, anular, el mantenimiento
 *   suelto) y se le quita al rol `tecnico-dtic`. El jefe, admin-ti y el
 *   coordinador lo conservan; a un técnico que lleve el almacén se lo da TI
 *   desde Usuarios. Los permisos dados así a una persona no se tocan.
 *
 * Va en una migración y no solo en `RolPermisoSeeder` porque volver a correr el
 * seeder en producción sincroniza los permisos de cada rol y se llevaría los
 * ajustes hechos desde Usuarios. En una base recién creada los roles aún no
 * existen: lo hace el seeder, que ya lo incluye.
 */
return new class extends Migration
{
    private const OPERAR = 'operar-inventario-ti';

    private const GESTIONAR = 'gestionar-inventario-ti';

    private const OPERAN = ['tecnico-dtic', 'jefe-tic', 'admin-ti', 'coordinador-mesa-ayuda'];

    public function up(): void
    {
        Permission::firstOrCreate(['name' => self::OPERAR, 'guard_name' => 'sanctum']);

        foreach (self::OPERAN as $nombre) {
            $this->rol($nombre)?->givePermissionTo(self::OPERAR);
        }

        // `contains` y no `hasPermissionTo`: este lanza si el permiso no existe.
        $tecnico = $this->rol('tecnico-dtic');
        if ($tecnico?->permissions->contains('name', self::GESTIONAR)) {
            $tecnico->revokePermissionTo(self::GESTIONAR);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        if (Permission::where('name', self::GESTIONAR)->where('guard_name', 'sanctum')->exists()) {
            $this->rol('tecnico-dtic')?->givePermissionTo(self::GESTIONAR);
        }

        Permission::where('name', self::OPERAR)->where('guard_name', 'sanctum')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function rol(string $nombre): ?Role
    {
        return Role::where('name', $nombre)->where('guard_name', 'sanctum')->first();
    }
};
