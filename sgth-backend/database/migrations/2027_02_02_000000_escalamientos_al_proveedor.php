<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Escalar un ticket al proveedor (2026-12-18, pedido de TIC;
 * docs/diseno-mantenimientos-y-proveedor-tic.md, §4.9).
 *
 * Una fila por cada vez que un ticket va al proveedor de un contrato:
 * - al escalar: el contrato, el número del requerimiento (RP-AAAA-NNNN) y el
 *   diagnóstico del técnico de TIC, con quién y cuándo;
 * - el administrador del contrato lo recibe, o lo devuelve a TIC con el motivo;
 * - con el veredicto: lo que hizo el proveedor, el día que atendió, su
 *   técnico, su informe en PDF y el mantenimiento que dejó en la ficha.
 *
 * El diagnóstico de TIC y la resolución del proveedor van aquí y no en
 * `tickets.solucion`, que sigue siendo la solución de TIC.
 *
 * Los estados `por_proveedor` y `con_proveedor` del ticket no tocan su tabla:
 * `tickets.estado` no tiene CHECK. Las restricciones de abajo impiden lo que
 * el servicio no hace: un veredicto sin recibir, una devolución después de
 * recibirlo, dos escalamientos abiertos del mismo ticket.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('escalamientos_proveedor', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained('tickets')->restrictOnDelete();
            $table->foreignId('contrato_vigencia_id')->constrained('contratos_vigencia')->restrictOnDelete();
            $table->string('numero', 20)->unique();
            $table->text('diagnostico');
            $table->foreignId('escalado_por')->constrained('users')->restrictOnDelete();
            $table->timestamp('escalado_en');
            $table->foreignId('recibido_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('recibido_en')->nullable();
            $table->foreignId('devuelto_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('devuelto_en')->nullable();
            $table->text('motivo_devolucion')->nullable();
            $table->timestamp('documento_generado_en')->nullable();
            $table->string('veredicto', 20)->nullable();
            $table->text('resolucion_proveedor')->nullable();
            $table->date('atendido_en')->nullable();
            $table->string('tecnico_proveedor', 150)->nullable();
            $table->string('informe_ruta')->nullable();
            $table->string('informe_nombre')->nullable();
            $table->foreignId('veredicto_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('veredicto_en')->nullable();
            $table->foreignId('mantenimiento_id')->nullable()->constrained('mantenimientos_bien')->nullOnDelete();
            $table->timestamps();

            $table->index('contrato_vigencia_id');
        });

        DB::statement("ALTER TABLE escalamientos_proveedor ADD CONSTRAINT escalamientos_proveedor_veredicto_check
            CHECK (veredicto IS NULL OR veredicto IN ('atendido', 'reemplazado', 'no_cubierto', 'sin_arreglo'))");
        // El veredicto, completo y sobre uno recibido.
        DB::statement('ALTER TABLE escalamientos_proveedor ADD CONSTRAINT escalamientos_proveedor_veredicto_completo_check
            CHECK (veredicto IS NULL OR (recibido_en IS NOT NULL AND veredicto_en IS NOT NULL
                AND resolucion_proveedor IS NOT NULL AND atendido_en IS NOT NULL))');
        // Se devuelve antes de recibirlo, con motivo y sin veredicto.
        DB::statement('ALTER TABLE escalamientos_proveedor ADD CONSTRAINT escalamientos_proveedor_devolucion_check
            CHECK (devuelto_en IS NULL OR (recibido_en IS NULL AND veredicto IS NULL AND motivo_devolucion IS NOT NULL))');
        // Solo atendido o reemplazado dejan un mantenimiento.
        DB::statement("ALTER TABLE escalamientos_proveedor ADD CONSTRAINT escalamientos_proveedor_mantenimiento_check
            CHECK (mantenimiento_id IS NULL OR veredicto IN ('atendido', 'reemplazado'))");
        // Un solo escalamiento abierto por ticket.
        DB::statement('CREATE UNIQUE INDEX escalamientos_proveedor_uno_abierto
            ON escalamientos_proveedor (ticket_id) WHERE veredicto IS NULL AND devuelto_en IS NULL');
    }

    /**
     * Sin los estados del proveedor, el código de antes no lee un ticket ni un
     * historial que los tenga: vuelven a «asignado», al técnico que los tenía.
     */
    public function down(): void
    {
        foreach (['tickets' => ['estado'], 'historial_estados_ticket' => ['estado_anterior', 'estado_nuevo']] as $tabla => $columnas) {
            foreach ($columnas as $columna) {
                DB::table($tabla)->whereIn($columna, ['por_proveedor', 'con_proveedor'])->update([$columna => 'asignado']);
            }
        }

        Schema::dropIfExists('escalamientos_proveedor');
    }
};
