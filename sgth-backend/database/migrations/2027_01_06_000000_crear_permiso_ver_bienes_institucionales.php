<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * `ver-bienes-institucionales`: la consulta de todos los bienes de Olympo, con
 * su custodio y sus traspasos (docs/diseno-bienes-olympo.md, 5.2).
 *
 * Decidido con el usuario (2026-12-02, D4): es individual. TI lo asigna
 * persona por persona desde Usuarios, a un servidor de TIC, y no va en ningún
 * rol. Activos Fijos y Bodega no lo necesita: administra los bienes en Olympo.
 *
 * Va en una migración y no solo en `RolPermisoSeeder` porque volver a correr el
 * seeder en producción sincroniza los permisos de cada rol y se llevaría los
 * ajustes hechos desde Usuarios.
 */
return new class extends Migration
{
    private const PERMISO = 'ver-bienes-institucionales';

    public function up(): void
    {
        Permission::firstOrCreate([
            'name'       => self::PERMISO,
            'guard_name' => 'sanctum',
        ]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::where('name', self::PERMISO)->where('guard_name', 'sanctum')->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
