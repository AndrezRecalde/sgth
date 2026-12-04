<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pasantías, PR 5 (docs/diseno-pasantias.md, 6.7): el certificado de
 * culminación y la constancia de horas cumplidas, con su verificación pública.
 *
 * Copia el molde de `emisiones_certificado_laboral`: código aleatorio, firmante
 * y datos sellados al emitir y sin borrado. La diferencia es que este no vence:
 * certifica algo que ya terminó.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('emisiones_certificado_pasantia', function (Blueprint $table) {
            $table->id();

            // Se imprime con el QR y viaja en la dirección de verificación.
            // El prefijo PP- dice en qué tabla buscarlo (el laboral usa CL-).
            $table->string('codigo', 32)->unique();

            $table->foreignId('pasantia_id')->constrained('pasantias')->restrictOnDelete();
            // certificado (de culminación) o constancia (de horas cumplidas).
            $table->string('tipo', 20);

            $table->foreignId('emitido_por')->constrained('users');
            $table->timestamp('emitido_en');

            // Quien dirige Talento Humano ese día, sellado: el papel lo sigue
            // diciendo aunque mañana el cargo lo ocupe otra persona.
            $table->string('firmante_nombre')->nullable();
            $table->string('firmante_cargo')->nullable();
            $table->string('firmante_cedula', 13)->nullable();

            // Lo que el documento dice: el estudiante, la práctica, las horas
            // y las actividades. Si después se corrige algo, el papel ya
            // entregado sigue verificando con lo suyo.
            $table->json('datos');

            $table->timestamps();

            $table->index('pasantia_id');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE emisiones_certificado_pasantia ADD CONSTRAINT emisiones_certificado_pasantia_tipo_check
            CHECK (tipo IN ('certificado', 'constancia'))
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('emisiones_certificado_pasantia');
    }
};
