<?php

namespace App\Services\Asistencia\Feriados;

use App\Enums\TipoDiaNoLaborable;
use App\Enums\TrasladoFeriado;
use App\Models\Asistencia\FeriadoInstitucional;
use Carbon\CarbonImmutable;

/**
 * Los días de descanso que propone la ley para un año, a partir del catálogo
 * (docs/diseno-feriados.md, sección 3).
 *
 * Ley Orgánica Reformatoria a la LOSEP y al Código del Trabajo, Registro
 * Oficial, Suplemento 906, 20-12-2016. No consulta la base: recibe el catálogo.
 */
final class CalendarioDeLey
{
    /**
     * @param  iterable<FeriadoInstitucional>  $catalogo
     * @return list<DiaDeDescanso>  en el orden en que se descansan
     */
    public function dias(iterable $catalogo, int $anio): array
    {
        $feriados = [];
        foreach ($catalogo as $feriado) {
            if ($fecha = $this->fecha($feriado, $anio)) {
                $feriados[] = [$feriado, $fecha];
            }
        }

        $fechas = [];
        foreach ($feriados as [, $fecha]) {
            $fechas[$fecha->toDateString()] = true;
        }

        $dias = array_map(fn (array $par) => new DiaDeDescanso(
            nombre: $par[0]->descripcion,
            tipo: $par[0]->es_nacional ? TipoDiaNoLaborable::NACIONAL : TipoDiaNoLaborable::LOCAL,
            fecha: $par[1],
            descanso: $this->descanso($par[0]->traslado, $par[1], $fechas),
            feriadoId: $par[0]->id,
        ), $feriados);

        usort($dias, fn (DiaDeDescanso $a, DiaDeDescanso $b) => [$a->descanso, $a->fecha] <=> [$b->descanso, $b->fecha]);

        return $dias;
    }

    /**
     * El día en que se descansaría un feriado de esa fecha, con la regla
     * general. Para proponerlo al registrar uno local.
     *
     * @param  iterable<CarbonImmutable>  $feriados  las fechas de los demás feriados
     */
    public function trasladar(CarbonImmutable $fecha, iterable $feriados): CarbonImmutable
    {
        $fechas = [];
        foreach ($feriados as $feriado) {
            $fechas[$feriado->toDateString()] = true;
        }

        return $this->descanso(TrasladoFeriado::LEY, $fecha, $fechas);
    }

    /** La fecha del feriado ese año; nula si ese año no existe (un 29 de febrero). */
    private function fecha(FeriadoInstitucional $feriado, int $anio): ?CarbonImmutable
    {
        if ($feriado->dias_desde_pascua !== null) {
            return $this->pascua($anio)->addDays($feriado->dias_desde_pascua);
        }

        return checkdate($feriado->mes, $feriado->dia, $anio)
            ? CarbonImmutable::create($anio, $feriado->mes, $feriado->dia)
            : null;
    }

    /**
     * El día en que se descansa. «En días continuos» es el caso de la
     * Disposición General Primera: dos feriados seguidos, como el 2 y el 3 de
     * noviembre. Ahí uno se queda en su fecha y el otro se corre al otro lado.
     *
     * @param  array<string, true>  $fechas  las de todos los feriados del año
     */
    private function descanso(TrasladoFeriado $traslado, CarbonImmutable $fecha, array $fechas): CarbonImmutable
    {
        if ($traslado === TrasladoFeriado::NINGUNO
            || ($traslado === TrasladoFeriado::SOLO_FIN_DE_SEMANA && ! $fecha->isWeekend())) {
            return $fecha;
        }

        $sigueAOtro = isset($fechas[$fecha->subDay()->toDateString()]);
        $leSigueOtro = isset($fechas[$fecha->addDay()->toDateString()]);
        $continuo = $sigueAOtro || $leSigueOtro;

        return $fecha->addDays(match ($fecha->dayOfWeekIso) {
            2       => $continuo ? 0 : -1,    // martes: al lunes anterior
            3       => $sigueAOtro ? -2 : 2,  // miércoles: al viernes; tras un martes feriado, al lunes
            4       => $continuo ? 0 : 1,     // jueves: al viernes
            6       => $sigueAOtro ? -2 : -1, // sábado: al viernes; tras un viernes feriado, al jueves
            7       => $leSigueOtro ? 2 : 1,  // domingo: al lunes; antes de un lunes feriado, al martes
            default => 0,                     // lunes y viernes
        });
    }

    /** El domingo de Pascua (cálculo gregoriano de Meeus, Jones y Butcher). */
    private function pascua(int $anio): CarbonImmutable
    {
        $a = $anio % 19;
        $b = intdiv($anio, 100);
        $c = $anio % 100;
        $d = intdiv($b, 4);
        $e = $b % 4;
        $g = intdiv($b - intdiv($b + 8, 25) + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4);
        $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $n = $h + $l - 7 * $m + 114;

        return CarbonImmutable::create($anio, intdiv($n, 31), $n % 31 + 1);
    }
}
