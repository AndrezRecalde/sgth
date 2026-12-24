<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El calendario de feriados con el día en que se descansan (2026-12-24, pedido
 * de TIC y respuestas de Talento Humano; docs/diseno-feriados.md, 6.1 y 6.3).
 *
 * - `feriados_institucionales` queda como el catálogo de los que se repiten:
 *   por mes y día o por los días que los separan de la Pascua, y con la regla
 *   de traslado de cada uno. Las fechas de un año salen de aquí.
 * - `calendarios_feriados` y `dias_no_laborables` guardan los días de un año.
 *   El año que no está guardado se calcula con la ley.
 *
 * Los datos: a los fijos se les pone su traslado; Carnaval y Viernes Santo
 * dejan de cargarse cada año; entra el 5 de agosto (D1); y 2026 se guarda con
 * los días que de verdad se descansaron (D6): el 25 de mayo en vez del 24, el
 * 7 de agosto y el 20 de noviembre, suspendido por decreto.
 *
 * Con la tabla vacía (una base nueva, las pruebas) no carga nada: lo hace
 * `FeriadoInstitucionalSeeder`. Ningún plazo ya guardado se recalcula (D5).
 */
return new class extends Migration
{
    /** Cada día de 2026: el feriado (mes y día, o días desde la Pascua), su nombre, su fecha y el descanso. */
    private const DIAS_2026 = [
        [[1, 1], 'Año Nuevo', '2026-01-01', '2026-01-01'],
        [-48, 'Lunes de Carnaval', '2026-02-16', '2026-02-16'],
        [-47, 'Martes de Carnaval', '2026-02-17', '2026-02-17'],
        [-2, 'Viernes Santo', '2026-04-03', '2026-04-03'],
        [[5, 1], 'Día del Trabajo', '2026-05-01', '2026-05-01'],
        [[5, 24], 'Batalla de Pichincha', '2026-05-24', '2026-05-25'],
        [[8, 5], 'Independencia de Esmeraldas', '2026-08-05', '2026-08-07'],
        [[8, 10], 'Primer Grito de Independencia', '2026-08-10', '2026-08-10'],
        [[10, 9], 'Independencia de Guayaquil', '2026-10-09', '2026-10-09'],
        [[11, 2], 'Día de los Difuntos', '2026-11-02', '2026-11-02'],
        [[11, 3], 'Independencia de Cuenca', '2026-11-03', '2026-11-03'],
        [null, 'Suspensión de la jornada laboral', '2026-11-20', '2026-11-20'],
        [[12, 25], 'Navidad', '2026-12-25', '2026-12-25'],
    ];

    private const DE_PASCUA = [-48 => 'Lunes de Carnaval', -47 => 'Martes de Carnaval', -2 => 'Viernes Santo'];

    public function up(): void
    {
        $this->exigirMovilesConocidos();

        Schema::table('feriados_institucionales', function (Blueprint $table) {
            $table->smallInteger('dias_desde_pascua')->nullable();
            $table->string('traslado', 20)->default('ninguno');
        });

        Schema::create('calendarios_feriados', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('anio')->unique();
            $table->string('norma')->nullable();
            $table->foreignId('confirmado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('confirmado_en')->nullable();
            $table->timestamps();
        });

        Schema::create('dias_no_laborables', function (Blueprint $table) {
            $table->id();
            $table->foreignId('calendario_id')->constrained('calendarios_feriados')->cascadeOnDelete();
            $table->foreignId('feriado_id')->nullable()->constrained('feriados_institucionales')->nullOnDelete();
            $table->string('nombre');
            $table->string('tipo', 20);
            $table->date('fecha');
            $table->date('fecha_descanso');
            $table->string('norma')->nullable();
            $table->timestamps();

            $table->index('calendario_id');
        });

        $hayFeriados = DB::table('feriados_institucionales')->exists();
        if ($hayFeriados) {
            $this->convertirElCatalogo();
            $this->guardar2026();
        }

        Schema::table('feriados_institucionales', function (Blueprint $table) {
            $table->dropIndex(['es_movil', 'mes', 'dia']);
            $table->dropIndex(['es_movil', 'fecha']);
            $table->dropColumn(['fecha', 'es_movil']);
        });

        DB::statement("ALTER TABLE feriados_institucionales ADD CONSTRAINT feriados_institucionales_traslado_check
            CHECK (traslado IN ('ninguno', 'ley', 'solo_fin_de_semana'))");
        // Por mes y día, o por la Pascua: una de las dos y completa.
        DB::statement('ALTER TABLE feriados_institucionales ADD CONSTRAINT feriados_institucionales_fecha_check
            CHECK ((mes IS NOT NULL AND dia IS NOT NULL AND dias_desde_pascua IS NULL)
                OR (mes IS NULL AND dia IS NULL AND dias_desde_pascua IS NOT NULL))');
        DB::statement("ALTER TABLE dias_no_laborables ADD CONSTRAINT dias_no_laborables_tipo_check
            CHECK (tipo IN ('nacional', 'local', 'suspension'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE feriados_institucionales DROP CONSTRAINT feriados_institucionales_fecha_check');
        DB::statement('ALTER TABLE feriados_institucionales DROP CONSTRAINT feriados_institucionales_traslado_check');

        Schema::table('feriados_institucionales', function (Blueprint $table) {
            $table->date('fecha')->nullable();
            $table->boolean('es_movil')->default(false);
            $table->index(['es_movil', 'mes', 'dia']);
            $table->index(['es_movil', 'fecha']);
        });

        // Vuelven los móviles de 2026; los de otros años se cargaban a mano.
        if (DB::table('feriados_institucionales')->whereNotNull('dias_desde_pascua')->exists()) {
            foreach (['2026-02-16' => 'Carnaval - Lunes', '2026-02-17' => 'Carnaval - Martes', '2026-04-03' => 'Viernes Santo 2026'] as $fecha => $descripcion) {
                DB::table('feriados_institucionales')->insert([
                    'fecha' => $fecha, 'descripcion' => $descripcion, 'es_nacional' => true, 'es_movil' => true,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }

        Schema::dropIfExists('dias_no_laborables');
        Schema::dropIfExists('calendarios_feriados');

        DB::table('feriados_institucionales')->whereNotNull('dias_desde_pascua')->delete();
        DB::table('feriados_institucionales')->where(['mes' => 8, 'dia' => 5, 'es_nacional' => false])->delete();

        Schema::table('feriados_institucionales', function (Blueprint $table) {
            $table->dropColumn(['dias_desde_pascua', 'traslado']);
        });
    }

    /**
     * Los móviles que cargaban el seeder y el comando eran Carnaval y Viernes
     * Santo, y ahora se calculan. Si hay otro, lo puso alguien a mano: se
     * detiene en vez de perderlo.
     */
    private function exigirMovilesConocidos(): void
    {
        $otros = DB::table('feriados_institucionales')
            ->where('es_movil', true)
            ->where('descripcion', 'not ilike', 'Carnaval%')
            ->where('descripcion', 'not ilike', 'Viernes Santo%')
            ->orderBy('id')
            ->get(['id', 'fecha', 'descripcion']);

        if ($otros->isNotEmpty()) {
            throw new RuntimeException(
                'En feriados_institucionales hay días que esta migración no sabe convertir: '
                .$otros->map(fn ($f) => "{$f->descripcion} ({$f->fecha}, id {$f->id})")->implode('; ')
                .'. Anótelos, quítelos de la tabla y vuelva a correr la migración; después se registran en el calendario de su año.'
            );
        }
    }

    private function convertirElCatalogo(): void
    {
        DB::table('feriados_institucionales')->where('es_movil', true)->delete();
        DB::table('feriados_institucionales')->update(['traslado' => 'ley']);

        // La ley los exceptúa entre semana, no en fin de semana (D3).
        foreach ([[1, 1], [12, 25]] as [$mes, $dia]) {
            DB::table('feriados_institucionales')->where(['mes' => $mes, 'dia' => $dia])->update(['traslado' => 'solo_fin_de_semana']);
        }

        foreach (self::DE_PASCUA as $dias => $descripcion) {
            $this->agregar(['dias_desde_pascua' => $dias, 'descripcion' => $descripcion, 'traslado' => 'ninguno', 'es_nacional' => true]);
        }

        if (! DB::table('feriados_institucionales')->where(['mes' => 8, 'dia' => 5])->exists()) {
            $this->agregar(['mes' => 8, 'dia' => 5, 'descripcion' => 'Independencia de Esmeraldas', 'traslado' => 'ley', 'es_nacional' => false]);
        }
    }

    private function guardar2026(): void
    {
        $calendario = DB::table('calendarios_feriados')->insertGetId([
            'anio' => 2026, 'created_at' => now(), 'updated_at' => now(),
        ]);

        foreach (self::DIAS_2026 as [$feriado, $nombre, $fecha, $descanso]) {
            DB::table('dias_no_laborables')->insert([
                'calendario_id'  => $calendario,
                'feriado_id'     => $feriado === null ? null : DB::table('feriados_institucionales')
                    ->where(is_array($feriado) ? ['mes' => $feriado[0], 'dia' => $feriado[1]] : ['dias_desde_pascua' => $feriado])
                    ->orderBy('id')
                    ->value('id'),
                'nombre'         => $nombre,
                'tipo'           => match ($feriado) {
                    null    => 'suspension',
                    [8, 5]  => 'local',
                    default => 'nacional',
                },
                'fecha'          => $fecha,
                'fecha_descanso' => $descanso,
                'norma'          => $feriado === null ? 'Decreto Ejecutivo 507' : null,
                'created_at'     => now(),
                'updated_at'     => now(),
            ]);
        }
    }

    /** @param array<string, mixed> $feriado */
    private function agregar(array $feriado): void
    {
        DB::table('feriados_institucionales')->insert([...$feriado, 'created_at' => now(), 'updated_at' => now()]);
    }
};
