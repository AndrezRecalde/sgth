<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Las actividades relevantes ya no dicen cómo las pidió el Jefe de TIC
 * (pedido del 2026-12-14): se va `medio_pedido`, con su CHECK, y una
 * actividad solo exige la fecha del pedido. La referencia sigue siendo
 * opcional.
 *
 * Al revertir, vuelve la columna y las actividades que ya existan quedan
 * «de palabra», para que cumplan el CHECK de antes.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE tickets DROP CONSTRAINT IF EXISTS tickets_pedido_de_actividad_check');
        DB::statement('ALTER TABLE tickets DROP CONSTRAINT IF EXISTS tickets_medio_pedido_check');

        Schema::table('tickets', function (Blueprint $table) {
            $table->dropColumn('medio_pedido');
        });

        DB::statement("ALTER TABLE tickets ADD CONSTRAINT tickets_pedido_de_actividad_check CHECK (
            (tipo_ticket = 'actividad_relevante') = (pedido_en IS NOT NULL)
            AND (referencia_pedido IS NULL OR tipo_ticket = 'actividad_relevante')
        )");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE tickets DROP CONSTRAINT IF EXISTS tickets_pedido_de_actividad_check');

        Schema::table('tickets', function (Blueprint $table) {
            $table->string('medio_pedido', 20)->nullable()->after('canal');
        });
        DB::table('tickets')->where('tipo_ticket', 'actividad_relevante')->update(['medio_pedido' => 'verbal']);

        DB::statement("ALTER TABLE tickets ADD CONSTRAINT tickets_pedido_de_actividad_check CHECK (
            (tipo_ticket = 'actividad_relevante') = (medio_pedido IS NOT NULL AND pedido_en IS NOT NULL)
            AND (referencia_pedido IS NULL OR tipo_ticket = 'actividad_relevante')
        )");
        DB::statement("ALTER TABLE tickets ADD CONSTRAINT tickets_medio_pedido_check
            CHECK (medio_pedido IS NULL OR medio_pedido IN ('verbal', 'correo', 'memorando'))");
    }
};
