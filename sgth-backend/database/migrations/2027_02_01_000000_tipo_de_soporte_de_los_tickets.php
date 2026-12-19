<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El tipo de soporte (2026-12-19; docs/diseno-mantenimientos-y-proveedor-tic.md, §3A).
 *
 * - `tickets.tipo_soporte`: qué hizo TIC. Lo elige el técnico al resolver;
 *   vacío hasta entonces. Los tickets anteriores quedan «Sin clasificar»: los
 *   datos son de prueba (lo dijo el usuario el 2026-12-19) y no se rellena nada.
 * - `categorias_ticket.tipo_soporte_sugerido`: la pista que ve el técnico al
 *   resolver. Las categorías de siempre llevan una; las demás, ninguna.
 * - El ticket deja de traer «Es un mantenimiento» (D14): se quitan
 *   `tickets.tipo_mantenimiento` y `tickets.cierra_al_resolver` (2027_01_31).
 * - Incidente y Solicitud se suprimen (D13): nadie lo elegía ni lo usaba. La
 *   columna `tipo_ticket` se queda porque marca las actividades relevantes;
 *   los demás tickets pasan a `atencion`. La reversión los deja como
 *   `incidente`: no se sabe cuáles eran solicitudes, y nada lo usaba.
 */
return new class extends Migration
{
    private const TIPOS = ['soporte_usuarios', 'soporte_software', 'soporte_hardware', 'correctivo', 'preventivo', 'repotenciacion', 'entrega_consumibles'];

    private const SUGERIDOS = [
        'Hardware'                 => 'soporte_hardware',
        'Impresoras'               => 'soporte_hardware',
        'Software'                 => 'soporte_software',
        'Correo institucional'     => 'soporte_usuarios',
        'Accesos y contraseñas'    => 'soporte_usuarios',
        'Sistemas institucionales' => 'soporte_usuarios',
    ];

    public function up(): void
    {
        $tipos = $this->lista(self::TIPOS);
        $elegibles = $this->lista(array_diff(self::TIPOS, ['entrega_consumibles']));

        Schema::table('tickets', function (Blueprint $table) {
            $table->string('tipo_soporte', 30)->nullable()->after('bien_informatico_id');
        });
        DB::statement("ALTER TABLE tickets ADD CONSTRAINT tickets_tipo_soporte_check CHECK (tipo_soporte IS NULL OR tipo_soporte IN ({$tipos}))");

        Schema::table('categorias_ticket', function (Blueprint $table) {
            $table->string('tipo_soporte_sugerido', 30)->nullable()->after('es_consumibles');
        });
        DB::statement("ALTER TABLE categorias_ticket ADD CONSTRAINT categorias_ticket_tipo_soporte_sugerido_check
            CHECK (tipo_soporte_sugerido IS NULL OR tipo_soporte_sugerido IN ({$elegibles}))");
        foreach (self::SUGERIDOS as $categoria => $tipo) {
            DB::table('categorias_ticket')->where('nombre', $categoria)->update(['tipo_soporte_sugerido' => $tipo]);
        }

        DB::statement('ALTER TABLE tickets DROP CONSTRAINT IF EXISTS tickets_tipo_mantenimiento_check');
        Schema::table('tickets', function (Blueprint $table) {
            $table->dropColumn(['tipo_mantenimiento', 'cierra_al_resolver']);
        });

        DB::table('tickets')->where('tipo_ticket', '!=', 'actividad_relevante')->update(['tipo_ticket' => 'atencion']);
        DB::statement("ALTER TABLE tickets ADD CONSTRAINT tickets_tipo_ticket_check CHECK (tipo_ticket IN ('atencion', 'actividad_relevante'))");

        Schema::table('problemas_frecuentes', function (Blueprint $table) {
            $table->dropColumn('tipo_ticket');
        });
    }

    public function down(): void
    {
        Schema::table('problemas_frecuentes', function (Blueprint $table) {
            $table->string('tipo_ticket', 20)->default('incidente');
        });

        DB::statement('ALTER TABLE tickets DROP CONSTRAINT IF EXISTS tickets_tipo_ticket_check');
        DB::table('tickets')->where('tipo_ticket', 'atencion')->update(['tipo_ticket' => 'incidente']);

        Schema::table('tickets', function (Blueprint $table) {
            $table->string('tipo_mantenimiento', 20)->nullable()->after('bien_informatico_id');
            $table->boolean('cierra_al_resolver')->default(false)->after('tipo_mantenimiento');
        });
        DB::statement("ALTER TABLE tickets ADD CONSTRAINT tickets_tipo_mantenimiento_check
            CHECK (tipo_mantenimiento IS NULL OR tipo_mantenimiento IN ('preventivo', 'correctivo', 'repotenciacion'))");

        DB::statement('ALTER TABLE categorias_ticket DROP CONSTRAINT IF EXISTS categorias_ticket_tipo_soporte_sugerido_check');
        Schema::table('categorias_ticket', function (Blueprint $table) {
            $table->dropColumn('tipo_soporte_sugerido');
        });

        DB::statement('ALTER TABLE tickets DROP CONSTRAINT IF EXISTS tickets_tipo_soporte_check');
        Schema::table('tickets', function (Blueprint $table) {
            $table->dropColumn('tipo_soporte');
        });
    }

    /** @param  array<int, string>  $valores */
    private function lista(array $valores): string
    {
        return implode(', ', array_map(fn (string $v) => "'{$v}'", $valores));
    }
};
