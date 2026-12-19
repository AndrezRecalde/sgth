<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Todo mantenimiento sale de un ticket (2026-12-18, pedido de TIC;
 * docs/diseno-mantenimientos-y-proveedor-tic.md, §3).
 *
 * - `tipo_mantenimiento`: el que se prevé al registrar el ticket, con
 *   «Es un mantenimiento» (preventivo, correctivo o repotenciación). Al
 *   resolver, el técnico lo ve elegido y puede cambiarlo. Nulo en los demás
 *   tickets.
 * - `cierra_al_resolver`: el del equipo sin custodio (bodega de TIC). Figura el
 *   Jefe de TIC como solicitante y nadie tiene que confirmar, así que se cierra
 *   al resolverlo, como una actividad relevante.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->string('tipo_mantenimiento', 20)->nullable()->after('bien_informatico_id');
            $table->boolean('cierra_al_resolver')->default(false)->after('tipo_mantenimiento');
        });

        DB::statement("ALTER TABLE tickets ADD CONSTRAINT tickets_tipo_mantenimiento_check
            CHECK (tipo_mantenimiento IS NULL OR tipo_mantenimiento IN ('preventivo', 'correctivo', 'repotenciacion'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE tickets DROP CONSTRAINT IF EXISTS tickets_tipo_mantenimiento_check');

        Schema::table('tickets', function (Blueprint $table) {
            $table->dropColumn(['tipo_mantenimiento', 'cierra_al_resolver']);
        });
    }
};
