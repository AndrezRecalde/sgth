<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pasantías, PR 4 (docs/diseno-pasantias.md, 6.3, 6.6 y 6.7): la evaluación
 * final del tutor, el cierre y la terminación antes de tiempo.
 *
 * - `pasantias` suma la fecha de fin real, el motivo de terminación y quién la
 *   cerró. Una finalizada lleva como fin real el previsto; una terminada, el
 *   día que se fue, con su motivo (D7).
 * - `pasantia_evaluaciones`: una por pasantía. Talento Humano la consideró
 *   esencial: sin ella no se cierra (D6).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pasantias', function (Blueprint $table) {
            $table->date('fecha_fin_real')->nullable()->after('fecha_fin_prevista');
            $table->string('motivo_terminacion', 40)->nullable()->after('estado');
            $table->text('detalle_terminacion')->nullable()->after('motivo_terminacion');
            $table->foreignId('cerrada_por')->nullable()->after('detalle_terminacion')->constrained('users')->nullOnDelete();
            $table->timestamp('cerrada_en')->nullable()->after('cerrada_por');
        });

        // Terminada lleva su fecha y su motivo, y solo ella lleva motivo.
        DB::statement(<<<'SQL'
            ALTER TABLE pasantias ADD CONSTRAINT pasantias_terminacion_check
            CHECK ((estado = 'terminada') = (motivo_terminacion IS NOT NULL)
                AND (estado NOT IN ('terminada', 'finalizada') OR (fecha_fin_real IS NOT NULL AND cerrada_en IS NOT NULL)))
        SQL);

        Schema::create('pasantia_evaluaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pasantia_id')->unique()->constrained('pasantias')->cascadeOnDelete();
            // Por criterio, de 1 a 5.
            $table->json('criterios');
            // Sobre 100.
            $table->decimal('puntaje', 5, 1);
            $table->string('resultado', 20);
            $table->text('fortalezas')->nullable();
            $table->text('por_mejorar')->nullable();
            // El servidor que evaluó, como estaba ese día: el informe lleva su firma.
            $table->foreignId('evaluador_servidor_id')->nullable()->constrained('servidores')->nullOnDelete();
            $table->foreignId('evaluado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pasantia_evaluaciones');
        DB::statement('ALTER TABLE pasantias DROP CONSTRAINT IF EXISTS pasantias_terminacion_check');
        Schema::table('pasantias', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cerrada_por');
            $table->dropColumn(['fecha_fin_real', 'motivo_terminacion', 'detalle_terminacion', 'cerrada_en']);
        });
    }
};
