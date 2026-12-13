<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Las campañas de preventivo con uno o varios técnicos (pedido de TIC del
 * 2026-12-12): solo ellos la ven y marcan sus equipos. El técnico que tenía
 * cada campaña pasa a ser el primero de su lista.
 *
 * La de TIC sigue pidiendo al menos uno, pero eso lo valida la aplicación: la
 * restricción de la tabla ya no puede mirar al técnico, que vive en otra.
 */
return new class extends Migration
{
    private const RESTRICCION = 'campanias_mantenimiento_quien_check';

    public function up(): void
    {
        Schema::create('campania_tecnicos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campania_id')->constrained('campanias_mantenimiento')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users');
            $table->timestamps();
            $table->unique(['campania_id', 'user_id']);
            $table->index('user_id');
        });

        DB::statement(<<<'SQL'
            INSERT INTO campania_tecnicos (campania_id, user_id, created_at, updated_at)
            SELECT id, tecnico_id, created_at, updated_at FROM campanias_mantenimiento WHERE tecnico_id IS NOT NULL
            SQL);

        DB::statement('ALTER TABLE campanias_mantenimiento DROP CONSTRAINT ' . self::RESTRICCION);
        Schema::table('campanias_mantenimiento', function (Blueprint $table) {
            $table->dropConstrainedForeignId('tecnico_id');
        });
        // El mismo nombre que antes: la migración del proveedor la quita por él al deshacerse.
        DB::statement('ALTER TABLE campanias_mantenimiento ADD CONSTRAINT ' . self::RESTRICCION . <<<'SQL'
             CHECK (
                (realizado_por = 'tic' AND ubicacion_id IS NOT NULL AND contrato_vigencia_id IS NULL)
                OR (realizado_por = 'proveedor' AND contrato_vigencia_id IS NOT NULL)
            )
            SQL);
    }

    /** Vuelve a un técnico por campaña: el primero que se le asignó (o, en una de TIC sin ninguno, quien la creó). */
    public function down(): void
    {
        Schema::table('campanias_mantenimiento', function (Blueprint $table) {
            $table->foreignId('tecnico_id')->nullable()->constrained('users');
        });
        DB::statement(<<<'SQL'
            UPDATE campanias_mantenimiento c SET tecnico_id = (
                SELECT t.user_id FROM campania_tecnicos t WHERE t.campania_id = c.id ORDER BY t.id LIMIT 1
            )
            SQL);
        DB::table('campanias_mantenimiento')->where('realizado_por', 'tic')->whereNull('tecnico_id')
            ->update(['tecnico_id' => DB::raw('created_by')]);

        DB::statement('ALTER TABLE campanias_mantenimiento DROP CONSTRAINT ' . self::RESTRICCION);
        DB::statement('ALTER TABLE campanias_mantenimiento ADD CONSTRAINT ' . self::RESTRICCION . <<<'SQL'
             CHECK (
                (realizado_por = 'tic' AND tecnico_id IS NOT NULL AND ubicacion_id IS NOT NULL AND contrato_vigencia_id IS NULL)
                OR (realizado_por = 'proveedor' AND contrato_vigencia_id IS NOT NULL)
            )
            SQL);
        Schema::dropIfExists('campania_tecnicos');
    }
};
