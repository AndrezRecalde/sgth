<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pasantías y prácticas preprofesionales, PR 2 (docs/diseno-pasantias.md, 6.3,
 * 6.4 y 7.1): el estudiante, su pasantía y los documentos que la respaldan.
 *
 * - `pasantes`: la persona, una sola vez por documento. Puede volver con otra
 *   pasantía. No es un servidor (diseño, 5.1): no toca `servidores`.
 * - `pasantias`: un período del estudiante en el GADPE. Su situación (por
 *   iniciar, en curso, por cerrar) sale de las fechas; se guarda solo el
 *   estado. El tutor por omisión es el jefe de la unidad (D13).
 * - `pasantia_documentos`: los archivos, en el disco privado.
 *
 * Lo del seguimiento, la evaluación y el cierre llega en los PR 3 y 4.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pasantes', function (Blueprint $table) {
            $table->id();
            $table->string('tipo_documento', 20);
            $table->string('numero_documento', 20)->unique();
            $table->string('nombres', 150);
            $table->string('apellidos', 150);
            $table->string('genero', 20);
            $table->date('fecha_nacimiento');
            $table->string('correo', 150)->nullable();
            $table->string('telefono', 30)->nullable();
            $table->string('contacto_emergencia_nombre', 200)->nullable();
            $table->string('contacto_emergencia_parentesco', 60)->nullable();
            $table->string('contacto_emergencia_telefono', 30)->nullable();
            $table->boolean('tiene_discapacidad')->default(false);
            $table->string('tipo_discapacidad', 30)->nullable();
            $table->unsignedTinyInteger('porcentaje_discapacidad')->nullable();
            $table->string('autoidentificacion_etnica', 30)->nullable();
            // Solo si es menor de edad al empezar (diseño, 3.3).
            $table->string('representante_nombre', 200)->nullable();
            $table->string('representante_documento', 20)->nullable();
            $table->string('representante_parentesco', 60)->nullable();
            $table->string('representante_telefono', 30)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE pasantes ADD CONSTRAINT pasantes_discapacidad_check
            CHECK (tiene_discapacidad OR (tipo_discapacidad IS NULL AND porcentaje_discapacidad IS NULL))
        SQL);

        Schema::create('pasantias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pasante_id')->constrained('pasantes')->restrictOnDelete();
            $table->string('modalidad', 40);
            $table->foreignId('institucion_educativa_id')->constrained('instituciones_educativas')->restrictOnDelete();
            $table->foreignId('convenio_id')->nullable()->constrained('convenios_institucion_educativa')->restrictOnDelete();

            // El oficio con que la institución educativa envía al estudiante. A
            // quien lo firma se responde con el oficio de aceptación.
            $table->string('oficio_institucion_numero', 80);
            $table->date('oficio_institucion_fecha');
            $table->string('oficio_institucion_firmante', 200);
            $table->string('oficio_institucion_cargo', 200);
            $table->string('carrera', 200);
            $table->string('nivel', 80)->nullable();
            // El de la institución educativa, no del GADPE.
            $table->string('tutor_academico_nombre', 200)->nullable();
            $table->string('tutor_academico_correo', 150)->nullable();
            $table->string('tutor_academico_telefono', 30)->nullable();

            $table->foreignId('unidad_administrativa_id')->constrained('unidades_administrativas')->restrictOnDelete();
            // Vacío si la unidad no tiene jefe: Talento Humano lo designa.
            $table->foreignId('tutor_servidor_id')->nullable()->constrained('servidores')->nullOnDelete();
            // Vacío cuando es el jefe, puesto por el sistema al registrar.
            $table->foreignId('tutor_designado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('tutor_designado_en')->nullable();
            // El número que le dio Quipux (DU6).
            $table->string('oficio_aceptacion_quipux', 80)->nullable();

            $table->date('fecha_inicio');
            $table->date('fecha_fin_prevista');
            // Días ISO: 1 = lunes … 7 = domingo.
            $table->json('dias_jornada');
            $table->time('hora_entrada');
            $table->time('hora_salida');
            // Las que pide la institución educativa. En la pasantía del
            // Ministerio del Trabajo manda la duración.
            $table->unsignedSmallInteger('horas_requeridas')->nullable();
            $table->text('actividades_planificadas');

            // Solo la pasantía del Ministerio del Trabajo. El SGTH lo registra;
            // no lo calcula ni lo paga (diseño, 5.2).
            $table->decimal('reconocimiento_mensual', 10, 2)->nullable();
            $table->string('certificacion_presupuestaria', 80)->nullable();
            $table->date('iess_entrada')->nullable();
            $table->date('iess_salida')->nullable();

            $table->string('estado', 20)->default('registrada');
            $table->text('motivo_anulacion')->nullable();
            $table->foreignId('anulada_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('anulada_en')->nullable();

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['pasante_id', 'fecha_inicio']);
            $table->index('unidad_administrativa_id');
            $table->index('tutor_servidor_id');
            $table->index(['estado', 'fecha_inicio']);
        });

        DB::statement(<<<'SQL'
            ALTER TABLE pasantias ADD CONSTRAINT pasantias_fechas_check
            CHECK (fecha_fin_prevista >= fecha_inicio)
        SQL);
        DB::statement(<<<'SQL'
            ALTER TABLE pasantias ADD CONSTRAINT pasantias_horario_check
            CHECK (hora_salida > hora_entrada)
        SQL);
        DB::statement(<<<'SQL'
            ALTER TABLE pasantias ADD CONSTRAINT pasantias_estado_check
            CHECK (estado IN ('registrada', 'finalizada', 'terminada', 'anulada'))
        SQL);
        // Una anulada lleva su motivo, y solo ella.
        DB::statement(<<<'SQL'
            ALTER TABLE pasantias ADD CONSTRAINT pasantias_anulacion_check
            CHECK ((estado = 'anulada') = (anulada_en IS NOT NULL AND motivo_anulacion IS NOT NULL))
        SQL);

        Schema::create('pasantia_documentos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pasantia_id')->constrained('pasantias')->cascadeOnDelete();
            $table->string('tipo', 40);
            $table->string('nombre', 255);
            $table->string('ruta', 500);
            $table->unsignedInteger('tamanio_bytes')->nullable();
            $table->string('mime_type', 100)->nullable();
            $table->string('observacion', 500)->nullable();
            $table->foreignId('subido_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['pasantia_id', 'tipo']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pasantia_documentos');
        Schema::dropIfExists('pasantias');
        Schema::dropIfExists('pasantes');
    }
};
