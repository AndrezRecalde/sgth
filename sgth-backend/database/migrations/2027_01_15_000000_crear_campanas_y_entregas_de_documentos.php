<?php

use App\Enums\DocumentoDeIdentidad;
use App\Enums\EstadoEntregaDocumento;
use App\Enums\TipoCertificadoVotacion;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * La cédula y la papeleta que el servidor entrega desde el Portal cuando
 * Talento Humano las pide (docs/diseno-actualizacion-documentos-identidad.md,
 * v2, decidido el 2026-12-09).
 *
 * - `campanas_documentos`: el pedido de Talento Humano, con sus documentos,
 *   a quién y sus fechas. Si está abierta se calcula; no se guarda.
 * - `campana_documentos_alcanzados`: a quién alcanzaba el día que abrió. Se
 *   fija la primera vez que hace falta, no al guardar una campaña programada.
 * - `entregas_documento`: lo que sube el servidor. Es una tabla aparte de
 *   `documentos_servidor` (T1): quien archiva en el expediente es Talento
 *   Humano (regla del 2026-09-27), así que una entrega no entra al
 *   expediente hasta que la validan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campanas_documentos', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 150);
            $table->text('instrucciones')->nullable();
            // `cedula_identidad` y/o `papeleta_votacion`.
            $table->json('tipos_documento');
            // {"unidades": [...], "regimenes": [...]}; una lista vacía no filtra.
            $table->json('alcance');
            $table->date('abre_el');
            $table->date('cierra_el');
            // Cuando Talento Humano la cierra antes de la fecha.
            $table->timestamp('cerrada_en')->nullable();
            $table->timestamp('alcance_fijado_en')->nullable();
            $table->foreignId('creada_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['cierra_el', 'abre_el']);
        });

        DB::statement('ALTER TABLE campanas_documentos ADD CONSTRAINT campanas_documentos_fechas_check
            CHECK (cierra_el >= abre_el)');

        Schema::create('campana_documentos_alcanzados', function (Blueprint $table) {
            $table->foreignId('campana_id')->constrained('campanas_documentos')->cascadeOnDelete();
            $table->foreignId('servidor_id')->constrained('servidores')->restrictOnDelete();

            $table->primary(['campana_id', 'servidor_id']);
            $table->index('servidor_id');
        });

        Schema::create('entregas_documento', function (Blueprint $table) {
            $table->id();
            // Nula para la cédula que se entrega fuera de una campaña (D2).
            $table->foreignId('campana_id')->nullable()->constrained('campanas_documentos')->restrictOnDelete();
            $table->foreignId('servidor_id')->constrained('servidores')->restrictOnDelete();
            $table->string('tipo_documento', 30);
            // El frente de la cédula, o el único archivo. En el disco privado.
            $table->string('archivo_ruta');
            $table->string('archivo_nombre');
            $table->string('archivo_mime', 100);
            // Solo la cédula en dos fotos.
            $table->string('reverso_ruta')->nullable();
            $table->string('reverso_nombre')->nullable();
            $table->string('reverso_mime', 100)->nullable();
            $table->date('fecha_vencimiento')->nullable();
            $table->string('tipo_certificado', 20)->nullable();
            $table->string('numero_documento', 20)->nullable();
            // Lo que midió la guía de captura en el navegador. Informa; no
            // decide nada (regla 13).
            $table->json('medidas_captura')->nullable();
            $table->string('estado', 20)->default(EstadoEntregaDocumento::POR_VALIDAR->value);
            $table->foreignId('registrado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('resuelto_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resuelto_en')->nullable();
            $table->string('motivo_rechazo', 500)->nullable();
            $table->timestamp('retirada_en')->nullable();
            // El documento del expediente que creó al validarse. Restrict y no
            // null: una validada sin su documento rompería el CHECK de abajo.
            // El expediente borra de forma suave, así que esto solo frena el
            // borrado de verdad de un documento que llegó por el Portal.
            $table->foreignId('documento_servidor_id')->nullable()->constrained('documentos_servidor')->restrictOnDelete();
            // Cuándo se borraron sus archivos: al validar, porque ya están en
            // el expediente; si se rechazó o se retiró, después del cierre (D8).
            $table->timestamp('archivos_borrados_en')->nullable();
            $table->timestamps();

            $table->index(['estado', 'created_at']);
            $table->index(['campana_id', 'servidor_id']);
            $table->index(['servidor_id', 'tipo_documento']);
        });

        $lista = fn (array $valores) => implode(', ', array_map(fn (string $v) => "'{$v}'", $valores));
        $tipos = $lista(DocumentoDeIdentidad::valores());
        $estados = $lista(EstadoEntregaDocumento::valores());
        $certificados = $lista(TipoCertificadoVotacion::valores());

        DB::statement("ALTER TABLE entregas_documento ADD CONSTRAINT entregas_documento_tipo_check
            CHECK (tipo_documento IN ({$tipos}))");
        DB::statement("ALTER TABLE entregas_documento ADD CONSTRAINT entregas_documento_estado_check
            CHECK (estado IN ({$estados}))");
        DB::statement("ALTER TABLE entregas_documento ADD CONSTRAINT entregas_documento_certificado_check
            CHECK (tipo_certificado IS NULL OR tipo_certificado IN ({$certificados}))");
        // La cédula, con su caducidad; la papeleta, con lo que es (D5).
        DB::statement("ALTER TABLE entregas_documento ADD CONSTRAINT entregas_documento_cedula_check
            CHECK (tipo_documento <> 'cedula_identidad' OR fecha_vencimiento IS NOT NULL)");
        DB::statement("ALTER TABLE entregas_documento ADD CONSTRAINT entregas_documento_papeleta_check
            CHECK (tipo_documento <> 'papeleta_votacion' OR (tipo_certificado IS NOT NULL AND reverso_ruta IS NULL))");
        // Validada, con el documento que dejó; rechazada, con su motivo.
        DB::statement("ALTER TABLE entregas_documento ADD CONSTRAINT entregas_documento_validada_check
            CHECK (estado <> 'validada' OR documento_servidor_id IS NOT NULL)");
        DB::statement("ALTER TABLE entregas_documento ADD CONSTRAINT entregas_documento_rechazada_check
            CHECK (estado <> 'rechazada' OR motivo_rechazo IS NOT NULL)");

        // Una por validar a la vez por servidor y documento (regla 3), aunque
        // lleguen dos envíos a la vez.
        DB::statement("CREATE UNIQUE INDEX entregas_documento_una_por_validar
            ON entregas_documento (servidor_id, tipo_documento) WHERE estado = 'por_validar'");
    }

    public function down(): void
    {
        Schema::dropIfExists('entregas_documento');
        Schema::dropIfExists('campana_documentos_alcanzados');
        Schema::dropIfExists('campanas_documentos');
    }
};
