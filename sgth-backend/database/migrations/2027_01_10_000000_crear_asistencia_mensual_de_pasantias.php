<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pasantías, PR 3 (docs/diseno-pasantias.md, 6.5): la asistencia se confirma
 * por mes, con la hoja de firmas de la institución educativa escaneada como
 * respaldo (decisión del 2026-12-04).
 *
 * Los días del horario se dan por asistidos con las horas de la jornada; solo
 * se anotan las excepciones: las faltas, justificadas o no, otras horas y los
 * días fuera del horario (jornada diferenciada). Así el trabajo crece con lo
 * que pasa y no con los días, y la pasantía no se traba esperando al tutor.
 *
 * Los totales se guardan al confirmar: el avance y el cierre los suman.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pasantia_asistencia_mensual', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pasantia_id')->constrained('pasantias')->cascadeOnDelete();
            // El primer día del mes.
            $table->date('mes');
            // Por fecha (YYYY-MM-DD): las horas o la falta de ese día.
            $table->json('excepciones');
            $table->decimal('horas_total', 6, 2)->default(0);
            $table->unsignedSmallInteger('dias_programados')->default(0);
            $table->unsignedSmallInteger('dias_asistidos')->default(0);
            $table->unsignedSmallInteger('faltas_justificadas')->default(0);
            $table->unsignedSmallInteger('faltas_injustificadas')->default(0);
            $table->text('actividades')->nullable();
            // La hoja de control firmada, escaneada: es la prueba.
            $table->foreignId('documento_id')->nullable()->constrained('pasantia_documentos')->nullOnDelete();
            $table->foreignId('confirmado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['pasantia_id', 'mes']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pasantia_asistencia_mensual');
    }
};
