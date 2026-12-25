<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Qué declaraciones ya se subieron a la Contraloría (2026-12-24;
 * docs/diseno-declaraciones-juramentadas.md, 4.4 y 6.2).
 *
 * - `envios_declaraciones`: un archivo generado, con su rango y su copia tal
 *   como salió. `subido_en` vacío: todavía no se sube.
 * - `declaraciones_juramentadas.envio_id`: el envío que la lleva. Vacío: está
 *   por informar. Las ya registradas quedan así.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('envios_declaraciones', function (Blueprint $table) {
            $table->id();
            $table->date('desde');
            $table->date('hasta');
            $table->unsignedInteger('filas');
            $table->string('archivo_ruta');
            $table->foreignId('generado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->date('subido_en')->nullable();
            $table->foreignId('subido_por')->nullable()->constrained('users')->nullOnDelete();
            $table->string('nota', 500)->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::table('declaraciones_juramentadas', function (Blueprint $table) {
            $table->foreignId('envio_id')->nullable()->after('persona_expuesta')
                ->constrained('envios_declaraciones')->nullOnDelete();
            $table->index('envio_id');
        });
    }

    public function down(): void
    {
        Schema::table('declaraciones_juramentadas', function (Blueprint $table) {
            $table->dropIndex(['envio_id']);
            $table->dropConstrainedForeignId('envio_id');
        });

        Schema::dropIfExists('envios_declaraciones');
    }
};
