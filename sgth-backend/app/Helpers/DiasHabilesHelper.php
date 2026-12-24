<?php

namespace App\Helpers;

use App\Services\Asistencia\Feriados\CalendarioInstitucional;
use Carbon\Carbon;
use Carbon\CarbonInterface;

/**
 * Los días hábiles: de lunes a viernes, sin los días de descanso del calendario
 * institucional. Cuenta el día en que se descansa un feriado, y no su fecha si
 * se trasladó (docs/diseno-feriados.md).
 */
trait DiasHabilesHelper
{
    protected function calcularDiasHabiles(
        Carbon $fechaInicio,
        int $dias
    ): Carbon {
        $fecha = $fechaInicio->copy();
        $diasSumados = 0;

        while ($diasSumados < $dias) {
            $fecha->addDay();

            if ($fecha->isWeekend() || $this->esFeriado($fecha)) {
                continue;
            }

            $diasSumados++;
        }

        return $fecha;
    }

    /** El calendario se resuelve en cada llamada: hay uno por petición, y otro por cada trabajo de la cola. */
    private function esFeriado(CarbonInterface $fecha): bool
    {
        return app(CalendarioInstitucional::class)->esFeriado($fecha);
    }
}
