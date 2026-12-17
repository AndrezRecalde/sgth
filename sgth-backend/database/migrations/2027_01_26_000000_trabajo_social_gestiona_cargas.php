<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Trabajo Social gestiona las cargas familiares, con sus discapacidades y
 * enfermedades, y la condición del propio servidor; y valida las cargas que
 * los servidores piden desde el Portal (decisión de Talento Humano del
 * 2026-12-16). No abre el expediente: lo hace desde «Familia y condición».
 *
 * 1. `gestionar-condicion-servidor`, nuevo: las discapacidades y enfermedades
 *    del servidor. Hasta hoy iban con `gestionar-expediente`, que abre también
 *    títulos, declaraciones y plazos de contratos. Lo reciben admin-uath y
 *    asistente-uath, que no pierden nada, y trabajo-social.
 * 2. `gestionar-cargas-familiares` y `buscar-servidores`, que ya existen, para
 *    trabajo-social: el segundo, para encontrar al servidor.
 *
 * Va en una migración y no solo en `RolPermisoSeeder` porque volver a correr el
 * seeder en producción sincroniza los permisos de cada rol y se llevaría los
 * ajustes hechos desde Usuarios. En una base nueva lo crea el seeder, que ya lo
 * incluye.
 */
return new class extends Migration
{
    private const PERMISO_NUEVO = 'gestionar-condicion-servidor';

    private const ROLES_DEL_NUEVO = ['admin-uath', 'asistente-uath', 'trabajo-social'];

    private const ROL = 'trabajo-social';

    private const PERMISOS_DEL_ROL = ['gestionar-cargas-familiares', 'buscar-servidores'];

    public function up(): void
    {
        $nuevo = Permission::firstOrCreate(['name' => self::PERMISO_NUEVO, 'guard_name' => 'sanctum']);

        foreach (self::ROLES_DEL_NUEVO as $rol) {
            $this->rol($rol)?->givePermissionTo($nuevo);
        }

        $trabajoSocial = $this->rol(self::ROL);
        foreach (self::PERMISOS_DEL_ROL as $nombre) {
            $permiso = Permission::where('name', $nombre)->where('guard_name', 'sanctum')->first();
            if ($trabajoSocial && $permiso) {
                $trabajoSocial->givePermissionTo($permiso);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $trabajoSocial = $this->rol(self::ROL);
        foreach (self::PERMISOS_DEL_ROL as $nombre) {
            if ($trabajoSocial?->hasPermissionTo($nombre)) {
                $trabajoSocial->revokePermissionTo($nombre);
            }
        }

        Permission::where('name', self::PERMISO_NUEVO)->where('guard_name', 'sanctum')->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function rol(string $nombre): ?Role
    {
        return Role::where('name', $nombre)->where('guard_name', 'sanctum')->first();
    }
};
