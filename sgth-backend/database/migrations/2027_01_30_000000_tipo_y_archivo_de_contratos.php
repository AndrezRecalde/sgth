<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El tipo de contrato y su archivo (2026-12-18, pedido de TIC;
 * docs/diseno-mantenimientos-y-proveedor-tic.md, §5).
 *
 * - El tipo es el procedimiento de contratación: Subasta Inversa Electrónica,
 *   Ínfima Cuantía o Régimen Especial. El formulario lo pide; los contratos que
 *   ya existen quedan sin tipo hasta que los editen, por eso la columna admite
 *   nulos.
 * - El archivo es el PDF del contrato, en el disco privado, con quién lo subió
 *   y cuándo. Reemplazarlo borra el anterior.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contratos_vigencia', function (Blueprint $table) {
            $table->string('tipo_contrato', 40)->nullable()->after('proceso');
            $table->string('archivo_ruta')->nullable()->after('observaciones');
            $table->string('archivo_nombre')->nullable()->after('archivo_ruta');
            $table->foreignId('archivo_subido_por')->nullable()->after('archivo_nombre')
                ->constrained('users')->nullOnDelete();
            $table->timestamp('archivo_subido_en')->nullable()->after('archivo_subido_por');
        });

        DB::statement("ALTER TABLE contratos_vigencia ADD CONSTRAINT contratos_vigencia_tipo_contrato_check
            CHECK (tipo_contrato IS NULL OR tipo_contrato IN ('subasta_inversa_electronica', 'infima_cuantia', 'regimen_especial'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE contratos_vigencia DROP CONSTRAINT IF EXISTS contratos_vigencia_tipo_contrato_check');

        Schema::table('contratos_vigencia', function (Blueprint $table) {
            $table->dropConstrainedForeignId('archivo_subido_por');
            $table->dropColumn(['tipo_contrato', 'archivo_ruta', 'archivo_nombre', 'archivo_subido_en']);
        });
    }
};
