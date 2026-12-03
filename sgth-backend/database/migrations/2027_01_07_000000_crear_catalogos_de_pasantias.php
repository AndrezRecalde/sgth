<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pasantías y prácticas preprofesionales, PR 1 (docs/diseno-pasantias.md,
 * 6.2 y 6.8): lo que se necesita antes de registrar a un estudiante.
 *
 * - `modalidades_pasantia`: las cuatro modalidades, y cuáles recibe hoy la
 *   institución. Talento Humano las recibe todas (D1, 2026-12-03); la que
 *   apague no se ofrece al registrar.
 * - `instituciones_educativas`: universidades, escuelas politécnicas,
 *   institutos y colegios. No existía: el historial académico del servidor
 *   guarda la institución como texto libre.
 * - `convenios_institucion_educativa`: los que el GADPE firma con cada una. La
 *   pasantía del Ministerio del Trabajo los exige (Reglamento de la LOSEP,
 *   art. 149; D3).
 *
 * Un estudiante no es un servidor: nada de esto toca `servidores` ni
 * `contratos_servidor` (diseño, 5.1).
 */
return new class extends Migration
{
    private const MODALIDADES = ['pasantia', 'practica_laboral', 'servicio_comunitario', 'practica_bachillerato'];

    public function up(): void
    {
        Schema::create('modalidades_pasantia', function (Blueprint $table) {
            $table->id();
            $table->string('modalidad', 40)->unique();
            $table->boolean('activa')->default(true);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        $ahora = now();
        DB::table('modalidades_pasantia')->insert(array_map(fn (string $modalidad) => [
            'modalidad'  => $modalidad,
            'activa'     => true,
            'created_at' => $ahora,
            'updated_at' => $ahora,
        ], self::MODALIDADES));

        Schema::create('instituciones_educativas', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 200);
            $table->string('siglas', 30)->nullable();
            $table->string('tipo', 30);
            $table->foreignId('canton_id')->nullable()->constrained('cantones')->nullOnDelete();
            $table->boolean('activa')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Un nombre una sola vez, sin importar mayúsculas ni espacios de más.
        DB::statement('CREATE UNIQUE INDEX instituciones_educativas_nombre_unique
            ON instituciones_educativas (LOWER(TRIM(nombre)))');

        Schema::create('convenios_institucion_educativa', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institucion_educativa_id')->constrained('instituciones_educativas')->restrictOnDelete();
            $table->string('numero', 100);
            $table->text('objeto')->nullable();
            // Las modalidades que cubre: valores de ModalidadPasantia.
            $table->json('modalidades');
            $table->date('fecha_suscripcion')->nullable();
            $table->date('vigente_desde');
            // Vacía: sin fecha de fin.
            $table->date('vigente_hasta')->nullable();
            // Quien lo administra por el GADPE.
            $table->foreignId('administrador_servidor_id')->nullable()->constrained('servidores')->nullOnDelete();
            $table->string('documento_ruta')->nullable();
            $table->string('documento_nombre')->nullable();
            $table->text('observacion')->nullable();
            // Terminado antes de su fin, con la fecha y el motivo.
            $table->date('terminado_en')->nullable();
            $table->text('motivo_terminacion')->nullable();
            $table->foreignId('terminado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['institucion_educativa_id', 'numero']);
        });

        DB::statement('ALTER TABLE convenios_institucion_educativa ADD CONSTRAINT convenios_institucion_educativa_vigencia_check
            CHECK (vigente_hasta IS NULL OR vigente_hasta >= vigente_desde)');
        DB::statement('ALTER TABLE convenios_institucion_educativa ADD CONSTRAINT convenios_institucion_educativa_terminacion_check
            CHECK ((terminado_en IS NULL) = (motivo_terminacion IS NULL))');
    }

    public function down(): void
    {
        Schema::dropIfExists('convenios_institucion_educativa');
        Schema::dropIfExists('instituciones_educativas');
        Schema::dropIfExists('modalidades_pasantia');
    }
};
