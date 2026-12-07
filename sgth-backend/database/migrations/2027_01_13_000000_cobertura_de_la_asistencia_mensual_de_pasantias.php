<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Revisión del #764 (2026-12-07): cada mes confirmado recuerda qué días cubrió
 * su confirmación.
 *
 * El avance se calcula en vivo con lo anotado y el horario y los feriados de
 * hoy (decisión del usuario). Si después se amplía el plazo, el mes que ya
 * estaba confirmado gana días que nadie confirmó: con `desde` y `hasta` se
 * sabe cuáles, y el mes vuelve a pedirse para completarlo.
 *
 * Las filas que ya existen toman los días del período de hoy. En producción
 * todavía no hay pasantías.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pasantia_asistencia_mensual', function (Blueprint $table) {
            $table->date('desde')->nullable()->after('mes');
            $table->date('hasta')->nullable()->after('desde');
        });

        DB::statement(<<<'SQL'
            UPDATE pasantia_asistencia_mensual AS a
            SET desde = GREATEST(a.mes, p.fecha_inicio),
                hasta = LEAST((a.mes + INTERVAL '1 month' - INTERVAL '1 day')::date, COALESCE(p.fecha_fin_real, p.fecha_fin_prevista))
            FROM pasantias AS p
            WHERE p.id = a.pasantia_id
        SQL);

        Schema::table('pasantia_asistencia_mensual', function (Blueprint $table) {
            $table->date('desde')->nullable(false)->change();
            $table->date('hasta')->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('pasantia_asistencia_mensual', function (Blueprint $table) {
            $table->dropColumn(['desde', 'hasta']);
        });
    }
};
