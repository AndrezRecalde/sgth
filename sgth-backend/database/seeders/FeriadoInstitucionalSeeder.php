<?php

namespace Database\Seeders;

use App\Enums\TipoDiaNoLaborable;
use App\Enums\TrasladoFeriado;
use App\Models\Asistencia\FeriadoInstitucional;
use App\Services\Asistencia\Feriados\CalendarioInstitucional;
use Illuminate\Database\Seeder;

/**
 * El catálogo de feriados y el calendario de 2026
 * (docs/diseno-feriados.md, 6.1 y D6). Los demás años no se siembran: salen
 * del catálogo con la regla de traslado, y Talento Humano los confirma.
 *
 * Se puede volver a correr: no pisa lo que ya exista.
 */
class FeriadoInstitucionalSeeder extends Seeder
{
    public function run(CalendarioInstitucional $calendario): void
    {
        $ley = TrasladoFeriado::LEY;
        $soloFinDeSemana = TrasladoFeriado::SOLO_FIN_DE_SEMANA;

        foreach ([
            [1, 1, 'Año Nuevo', $soloFinDeSemana],
            [5, 1, 'Día del Trabajo', $ley],
            [5, 24, 'Batalla de Pichincha', $ley],
            [8, 5, 'Independencia de Esmeraldas', $ley],
            [8, 10, 'Primer Grito de Independencia', $ley],
            [10, 9, 'Independencia de Guayaquil', $ley],
            [11, 2, 'Día de los Difuntos', $ley],
            [11, 3, 'Independencia de Cuenca', $ley],
            [12, 25, 'Navidad', $soloFinDeSemana],
        ] as [$mes, $dia, $descripcion, $traslado]) {
            FeriadoInstitucional::firstOrCreate(
                ['mes' => $mes, 'dia' => $dia],
                // Solo el de la provincia es local (D1).
                ['descripcion' => $descripcion, 'traslado' => $traslado, 'es_nacional' => [$mes, $dia] !== [8, 5]],
            );
        }

        // Los que dependen de la Pascua no se trasladan.
        foreach ([-48 => 'Lunes de Carnaval', -47 => 'Martes de Carnaval', -2 => 'Viernes Santo'] as $dias => $descripcion) {
            FeriadoInstitucional::firstOrCreate(
                ['dias_desde_pascua' => $dias],
                ['descripcion' => $descripcion, 'traslado' => TrasladoFeriado::NINGUNO, 'es_nacional' => true],
            );
        }

        // DatabaseSeeder corre sin eventos de los modelos: hay que decírselo.
        $calendario->olvidar();

        // El 20 de noviembre de 2026 la jornada se suspendió por decreto. No
        // sale del catálogo, así que ese año se guarda.
        $calendario->guardar(2026)->dias()->firstOrCreate(
            ['tipo' => TipoDiaNoLaborable::SUSPENSION, 'fecha' => '2026-11-20'],
            ['nombre' => 'Suspensión de la jornada laboral', 'fecha_descanso' => '2026-11-20', 'norma' => 'Decreto Ejecutivo 507'],
        );
        $calendario->olvidar();
    }
}
