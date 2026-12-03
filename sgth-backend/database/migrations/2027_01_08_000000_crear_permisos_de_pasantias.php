<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Los permisos de Pasantías (docs/diseno-pasantias.md, 6.12):
 *
 * - `ver-pasantias`: consultar las pasantías, los convenios y las
 *   instituciones educativas. Talento Humano y el auditor.
 * - `gestionar-pasantias`: registrarlos y cambiarlos. Solo Talento Humano.
 *
 * El tutor y el jefe de la unidad no los necesitan: lo suyo lo decide la
 * designación y el puesto, como «Mi equipo». admin-ti no los tiene: es un rol
 * solo técnico.
 *
 * Va en una migración y no solo en `RolPermisoSeeder` porque volver a correr el
 * seeder en producción sincroniza los permisos de cada rol y se llevaría los
 * ajustes hechos desde Usuarios. Aquí solo se agregan a estos roles, si ya
 * existen; en una base nueva los crea el seeder, que ya los incluye.
 */
return new class extends Migration
{
    private const PERMISOS = [
        'ver-pasantias'       => ['admin-uath', 'asistente-uath', 'auditor'],
        'gestionar-pasantias' => ['admin-uath', 'asistente-uath'],
    ];

    public function up(): void
    {
        foreach (self::PERMISOS as $nombre => $roles) {
            $permiso = Permission::firstOrCreate(['name' => $nombre, 'guard_name' => 'sanctum']);

            foreach ($roles as $rol) {
                Role::where('name', $rol)->where('guard_name', 'sanctum')->first()
                    ?->givePermissionTo($permiso);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::whereIn('name', array_keys(self::PERMISOS))->where('guard_name', 'sanctum')->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
