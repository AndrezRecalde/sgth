<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| La modalidad del vínculo de donde partía la acción, congelada en la acción
| como el puesto, la unidad y la remuneración de origen (hallazgo T13 de la
| tercera prueba de Acciones de Personal).
|
| El documento la buscaba en los contratos al imprimir: el de fecha de inicio
| estrictamente anterior, así que el traslado del mismo día del ingreso salía
| con «Modalidad —»; y como el nombramiento definitivo, el ascenso y el
| reintegro del ascendido cambian el contrato en el sitio, la reimpresión
| mostraba la modalidad de después del acto.
|
| Las filas de antes se llenan con lo que hay:
|  - el contrato que regía el día del acto, contando el que empezó ese día;
|  - los tres que cambian el contrato en el sitio, con su modalidad de antes,
|    que es fija: el definitivo parte del provisional de prueba, el ascenso del
|    permanente (es el único al que se le da) y el reintegro del ascendido, del
|    provisional de su prueba.
| Lo que crea el vínculo no tiene modalidad de origen y queda en null.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('movimientos_personal', function (Blueprint $table) {
            $table->string('tipo_nombramiento_origen', 50)->nullable()->after('tipo_nombramiento_propuesto');
        });

        DB::statement("
            UPDATE movimientos_personal AS m
            SET tipo_nombramiento_origen = (
                SELECT c.tipo_nombramiento
                FROM contratos_servidor AS c
                WHERE c.servidor_id = m.servidor_id
                  AND c.estado <> 'cancelado'
                  AND c.fecha_inicio <= COALESCE(m.fecha_efectiva, CAST(m.created_at AS DATE))
                ORDER BY c.fecha_inicio DESC, c.id DESC
                LIMIT 1
            )
            WHERE m.tipo_movimiento NOT IN ('ingreso', 'restitucion', 'inicio_periodo')
        ");

        DB::table('movimientos_personal')
            ->where('tipo_movimiento', 'nombramiento_definitivo')
            ->update(['tipo_nombramiento_origen' => 'nombramiento_provisional']);

        DB::table('movimientos_personal')
            ->where('tipo_movimiento', 'ascenso')
            ->update(['tipo_nombramiento_origen' => 'nombramiento_permanente']);

        DB::statement("
            UPDATE movimientos_personal
            SET tipo_nombramiento_origen = 'nombramiento_provisional'
            WHERE tipo_movimiento = 'reintegro'
              AND movimiento_relacionado_id IN (
                  SELECT id FROM movimientos_personal WHERE tipo_movimiento = 'ascenso'
              )
        ");
    }

    public function down(): void
    {
        Schema::table('movimientos_personal', function (Blueprint $table) {
            $table->dropColumn('tipo_nombramiento_origen');
        });
    }
};
