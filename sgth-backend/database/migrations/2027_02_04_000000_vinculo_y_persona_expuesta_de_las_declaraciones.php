<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Declaraciones juramentadas para la Contraloría (2026-12-24;
 * docs/diseno-declaraciones-juramentadas.md, 6.2).
 *
 * - `contrato_id`: el vínculo con el que se informa, cuando Talento Humano elige
 *   uno distinto del que propone el sistema. Vacío: el que propone
 *   `VinculoDeLaDeclaracion`, así que las ya registradas no se tocan.
 * - `persona_expuesta`: lo que dice la constancia sobre si es Persona Expuesta
 *   Políticamente (Acuerdo 031-CG-2025, artículo 10). Vacío: no se verificó.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('declaraciones_juramentadas', function (Blueprint $table) {
            $table->foreignId('contrato_id')->nullable()->after('servidor_id')
                ->constrained('contratos_servidor')->nullOnDelete();
            $table->boolean('persona_expuesta')->nullable()->after('tipo_declaracion');

            // La pantalla de todos los servidores filtra por fecha, y al
            // registrar se busca el código en toda la institución.
            $table->index('fecha_declaracion');
            $table->index('codigo_barras');
        });
    }

    public function down(): void
    {
        Schema::table('declaraciones_juramentadas', function (Blueprint $table) {
            $table->dropIndex(['fecha_declaracion']);
            $table->dropIndex(['codigo_barras']);
            $table->dropConstrainedForeignId('contrato_id');
            $table->dropColumn('persona_expuesta');
        });
    }
};
