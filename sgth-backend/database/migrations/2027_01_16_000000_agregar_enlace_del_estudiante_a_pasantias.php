<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pasantías: el enlace personal del estudiante (docs/diseno-pasantias.md,
 * 9.1, propuesta decidida el 4-12-2026). Con él consulta su avance sin cuenta
 * y, al cerrar, baja su certificado o su constancia.
 *
 * Es una columna y no una tabla: hay un solo enlace vigente por pasantía. Lo
 * que pasó con los anteriores (quién lo generó, quién lo anuló) queda en el
 * registro de actividad, sin el código.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pasantias', function (Blueprint $table) {
            // Aleatorio, de 40 caracteres, como el de la credencial: no se
            // adivina ni se recorre. Sin código, no hay enlace.
            $table->string('enlace_codigo', 40)->nullable()->unique();
            $table->foreignId('enlace_generado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('enlace_generado_en')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('pasantias', function (Blueprint $table) {
            $table->dropConstrainedForeignId('enlace_generado_por');
            $table->dropUnique(['enlace_codigo']);
            $table->dropColumn(['enlace_codigo', 'enlace_generado_en']);
        });
    }
};
