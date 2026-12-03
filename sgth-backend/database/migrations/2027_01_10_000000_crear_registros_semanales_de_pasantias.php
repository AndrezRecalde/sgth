<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pasantías, PR 3 (docs/diseno-pasantias.md, 6.5): lo que el tutor pasa al
 * sistema de la hoja de firmas de la institución educativa (D4), una fila por
 * semana. No se usa el biométrico: el estudiante no está en el reloj.
 *
 * `dias` guarda, por día ISO (1 = lunes … 7 = domingo), las horas o la falta y
 * si está justificada. Los totales se guardan para los reportes; el porcentaje
 * de asistencia se calcula con `AsistenciaPasantia`, que sabe qué días estaban
 * programados.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pasantia_registros_semanales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pasantia_id')->constrained('pasantias')->cascadeOnDelete();
            // El lunes de la semana.
            $table->date('semana');
            $table->json('dias');
            $table->decimal('horas_total', 6, 2)->default(0);
            $table->unsignedTinyInteger('dias_asistidos')->default(0);
            $table->unsignedTinyInteger('faltas')->default(0);
            $table->unsignedTinyInteger('faltas_justificadas')->default(0);
            $table->text('actividades')->nullable();
            $table->string('observaciones', 1000)->nullable();
            $table->foreignId('registrado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['pasantia_id', 'semana']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pasantia_registros_semanales');
    }
};
