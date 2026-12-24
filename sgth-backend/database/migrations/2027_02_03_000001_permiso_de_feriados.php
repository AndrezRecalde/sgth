<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Gestionar el calendario de feriados (docs/diseno-feriados.md, 7.1 y D2).
 *
 * `gestionar-feriados`, nuevo, para `admin-uath` y nadie más por su rol: así lo
 * decidió Talento Humano. A un asistente TI se lo da a la persona como permiso
 * adicional desde Usuarios, y se lo quita igual, como `publicar-comunicados`.
 * Consultarlo va con `ver-asistencia-todos`, que ya tienen el asistente, el
 * técnico de Asistencia y el auditor.
 *
 * Va en una migración y no solo en `RolPermisoSeeder` porque volver a correr
 * el seeder en producción sincroniza los permisos de cada rol y se llevaría
 * los ajustes hechos desde Usuarios. En una base recién creada el rol aún no
 * existe: lo hace el seeder, que ya lo incluye.
 */
return new class extends Migration
{
    private const PERMISO = 'gestionar-feriados';

    private const ROL = 'admin-uath';

    public function up(): void
    {
        Permission::firstOrCreate(['name' => self::PERMISO, 'guard_name' => 'sanctum']);

        Role::where('name', self::ROL)->where('guard_name', 'sanctum')->first()?->givePermissionTo(self::PERMISO);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::where('name', self::PERMISO)->where('guard_name', 'sanctum')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
