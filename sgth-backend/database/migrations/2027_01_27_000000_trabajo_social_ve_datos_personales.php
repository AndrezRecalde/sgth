<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * `ver-datos-personales-servidor`: la identificación y el contacto de un
 * servidor, sin el resto de la ficha, para «Familia y condición». Talento
 * Humano confirmó el 2026-12-16 que Trabajo Social los necesita.
 *
 * Solo para trabajo-social: Talento Humano los ve en el expediente, con
 * `ver-expediente-todos`. Va en una migración y no solo en `RolPermisoSeeder`
 * por lo mismo que la 2027_01_26: volver a correr el seeder en producción se
 * llevaría los ajustes hechos desde Usuarios.
 */
return new class extends Migration
{
    private const PERMISO = 'ver-datos-personales-servidor';

    private const ROLES = ['trabajo-social'];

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
