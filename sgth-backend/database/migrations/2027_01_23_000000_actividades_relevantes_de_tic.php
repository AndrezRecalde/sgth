<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Las actividades relevantes de TIC (pedido del 2026-12-14): lo que el Jefe de
 * la Unidad de TIC le encarga a un técnico de palabra, por correo o por
 * memorando. Son tickets con `tipo_ticket = 'actividad_relevante'`: llevan
 * cómo y cuándo se pidieron, y nunca un SLA, porque no son la atención a un
 * usuario.
 *
 * Al revertir, las actividades que ya existan se quedan como tickets sin
 * categoría: se pierde solo cómo se pidieron.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->string('medio_pedido', 20)->nullable()->after('canal');
            $table->string('referencia_pedido', 150)->nullable()->after('medio_pedido');
            $table->date('pedido_en')->nullable()->after('referencia_pedido');
        });

        // Una actividad dice cómo y cuándo se pidió; un ticket de atención, no.
        DB::statement("ALTER TABLE tickets ADD CONSTRAINT tickets_pedido_de_actividad_check CHECK (
            (tipo_ticket = 'actividad_relevante') = (medio_pedido IS NOT NULL AND pedido_en IS NOT NULL)
            AND (referencia_pedido IS NULL OR tipo_ticket = 'actividad_relevante')
        )");
        DB::statement("ALTER TABLE tickets ADD CONSTRAINT tickets_medio_pedido_check
            CHECK (medio_pedido IS NULL OR medio_pedido IN ('verbal', 'correo', 'memorando'))");
        DB::statement("ALTER TABLE tickets ADD CONSTRAINT tickets_actividad_sin_sla_check
            CHECK (tipo_ticket <> 'actividad_relevante' OR (sla_id IS NULL AND fecha_vencimiento_sla IS NULL))");
    }

    public function down(): void
    {
        foreach (['tickets_actividad_sin_sla_check', 'tickets_medio_pedido_check', 'tickets_pedido_de_actividad_check'] as $check) {
            DB::statement("ALTER TABLE tickets DROP CONSTRAINT IF EXISTS {$check}");
        }

        Schema::table('tickets', function (Blueprint $table) {
            $table->dropColumn(['medio_pedido', 'referencia_pedido', 'pedido_en']);
        });
    }
};
