<?php

namespace App\Services\Pasantias;

use App\Helpers\DiasHabilesHelper;
use App\Models\Pasantias\Pasantia;
use App\Models\Pasantias\RegistroSemanalPasantia;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * La asistencia de una pasantía (docs/diseno-pasantias.md, 6.5; D5 y D14). Una
 * sola regla para el avance, el cierre y el certificado:
 *
 * - **Días programados:** los del horario dentro del período, sin los feriados
 *   institucionales y sin los que todavía no llegan.
 * - **Días asistidos:** los programados con horas. Un sábado o un feriado con
 *   horas es jornada diferenciada: suma horas, no porcentaje.
 * - **Faltas justificadas:** salen de los programados; no suman ni restan.
 * - **Porcentaje** = asistidos ÷ (programados − justificadas), sobre las
 *   semanas registradas. Las que faltan se cuentan aparte: al cerrar no puede
 *   quedar ninguna.
 */
class AsistenciaPasantia
{
    use DiasHabilesHelper;

    /** El mínimo para el certificado de culminación (D5). */
    public const MINIMO = 80;

    public const DIAS = [1 => 'lunes', 2 => 'martes', 3 => 'miércoles', 4 => 'jueves', 5 => 'viernes', 6 => 'sábado', 7 => 'domingo'];

    /**
     * Las semanas del período, una por lunes, con lo registrado en cada una.
     *
     * @return list<array<string, mixed>>
     */
    public function calendario(Pasantia $pasantia, ?CarbonInterface $hoy = null): array
    {
        $hoy = Carbon::parse($hoy ?? now())->startOfDay();
        $registradas = $pasantia->semanas->keyBy(fn (RegistroSemanalPasantia $r) => $r->semana->toDateString());

        return array_map(function (Carbon $lunes) use ($pasantia, $hoy, $registradas) {
            /** @var RegistroSemanalPasantia|null $registro */
            $registro = $registradas->get($lunes->toDateString());
            $dias = [];

            foreach (array_keys(self::DIAS) as $dia) {
                $fecha = $lunes->copy()->addDays($dia - 1);
                $valor = $registro?->dia($dia) ?? ['horas' => null, 'falta' => null];
                $dias[] = [
                    'dia'        => $dia,
                    'fecha'      => $fecha->toDateString(),
                    'en_periodo' => $this->enPeriodo($pasantia, $fecha),
                    'programado' => $this->programado($pasantia, $fecha),
                    'feriado'    => $this->esFeriado($fecha, $this->feriados()),
                    'futuro'     => $fecha->gt($hoy),
                    'horas'      => $valor['horas'],
                    'falta'      => $valor['falta'],
                ];
            }

            return [
                'semana'        => $lunes->toDateString(),
                'dias'          => $dias,
                'registrada'    => $registro !== null,
                'pendiente'     => $registro === null && $this->termino($pasantia, $lunes, $hoy),
                'horas_total'   => $registro ? (float) $registro->horas_total : 0.0,
                'actividades'   => $registro?->actividades,
                'observaciones' => $registro?->observaciones,
            ];
        }, $this->semanasDelPeriodo($pasantia));
    }

    /** @return array<string, mixed> */
    public function resumen(Pasantia $pasantia, ?CarbonInterface $hoy = null): array
    {
        $hoy = Carbon::parse($hoy ?? now())->startOfDay();
        $programados = $asistidos = $justificadas = $injustificadas = 0;
        $horas = 0.0;

        foreach ($pasantia->semanas as $registro) {
            foreach (array_keys(self::DIAS) as $dia) {
                $fecha = $registro->semana->copy()->addDays($dia - 1);
                if (! $this->enPeriodo($pasantia, $fecha)) {
                    continue;
                }

                $valor = $registro->dia($dia);
                $horas += (float) ($valor['horas'] ?? 0);

                if (! $this->programado($pasantia, $fecha) || $fecha->gt($hoy)) {
                    continue;
                }

                $programados++;
                match (true) {
                    ($valor['horas'] ?? 0) > 0           => $asistidos++,
                    $valor['falta'] === 'justificada'    => $justificadas++,
                    $valor['falta'] === 'injustificada'  => $injustificadas++,
                    default                              => null,
                };
            }
        }

        $base = $programados - $justificadas;
        $porcentaje = $base > 0 ? round($asistidos / $base * 100, 1) : null;
        $semanas = $this->semanasDelPeriodo($pasantia);
        $registradas = $pasantia->semanas->map(fn (RegistroSemanalPasantia $r) => $r->semana->toDateString())->all();

        return [
            'horas'                 => round($horas, 2),
            'horas_requeridas'      => $pasantia->horas_requeridas,
            'dias_programados'      => $programados,
            'dias_asistidos'        => $asistidos,
            'faltas_justificadas'   => $justificadas,
            'faltas_injustificadas' => $injustificadas,
            'porcentaje'            => $porcentaje,
            'minimo'                => self::MINIMO,
            'alcanza_minimo'        => $porcentaje === null ? null : $porcentaje >= self::MINIMO,
            'semanas_total'         => count($semanas),
            'semanas_registradas'   => count($registradas),
            'semanas_pendientes'    => count(array_filter(
                $semanas,
                fn (Carbon $lunes) => ! in_array($lunes->toDateString(), $registradas, true) && $this->termino($pasantia, $lunes, $hoy),
            )),
        ];
    }

    /**
     * Lo que está mal en una semana, por campo: `dias.{n}` o `actividades`.
     * Cada día programado que ya pasó lleva sus horas o su falta; los que no
     * tocan o todavía no llegan, nada; un día sin programar solo admite horas.
     *
     * @param  array<int|string, array{horas?: mixed, falta?: ?string}>  $dias
     * @return array<string, string>
     */
    public function erroresDeLaSemana(Pasantia $pasantia, Carbon $lunes, array $dias, ?string $actividades, ?CarbonInterface $hoy = null): array
    {
        $hoy = Carbon::parse($hoy ?? now())->startOfDay();

        if (! $lunes->isMonday()) {
            return ['semana' => 'La semana se identifica por su lunes.'];
        }
        if (! in_array($lunes->toDateString(), array_map(fn (Carbon $l) => $l->toDateString(), $this->semanasDelPeriodo($pasantia)), true)) {
            return ['semana' => 'Esa semana está fuera de la pasantía.'];
        }

        $errores = [];
        $conHoras = false;

        foreach (self::DIAS as $dia => $nombre) {
            $fecha = $lunes->copy()->addDays($dia - 1);
            $valor = $dias[$dia] ?? $dias[(string) $dia] ?? [];
            $horas = isset($valor['horas']) && $valor['horas'] !== '' ? (float) $valor['horas'] : null;
            $falta = $valor['falta'] ?? null;
            $cuando = "el {$nombre} ".$fecha->format('d/m');
            $vacio = $horas === null && $falta === null;

            $error = match (true) {
                ! $vacio && ! $this->enPeriodo($pasantia, $fecha) => ucfirst($cuando).' está fuera de la pasantía.',
                ! $vacio && $fecha->gt($hoy)                     => ucfirst($cuando).' todavía no llega.',
                $horas !== null && $falta !== null               => 'Anote las horas o la falta, no las dos.',
                $horas !== null && ($horas <= 0 || $horas > 16)  => 'Más de 0 y hasta 16 horas.',
                $falta !== null && ! $this->programado($pasantia, $fecha) => 'No le tocaba '.$cuando.': no hay falta que anotar.',
                $vacio && $this->programado($pasantia, $fecha) && $fecha->lte($hoy) => "Anote las horas o la falta del {$nombre} ".$fecha->format('d/m').'.',
                default                                          => null,
            };

            if ($error) {
                $errores["dias.{$dia}"] = $error;
            }
            $conHoras = $conHoras || ($horas ?? 0) > 0;
        }

        if ($conHoras && blank($actividades)) {
            $errores['actividades'] = 'Escriba las actividades de la semana.';
        }

        return $errores;
    }

    /** Los totales que se guardan con la semana, para los reportes. */
    public function totales(Pasantia $pasantia, Carbon $lunes, array $dias): array
    {
        $horas = 0.0;
        $asistidos = $faltas = $justificadas = 0;

        foreach (array_keys(self::DIAS) as $dia) {
            $valor = $dias[$dia] ?? [];
            $horas += (float) ($valor['horas'] ?? 0);
            $asistidos += ($valor['horas'] ?? 0) > 0 ? 1 : 0;
            $faltas += ($valor['falta'] ?? null) ? 1 : 0;
            $justificadas += ($valor['falta'] ?? null) === 'justificada' ? 1 : 0;
        }

        return [
            'horas_total'         => round($horas, 2),
            'dias_asistidos'      => $asistidos,
            'faltas'              => $faltas,
            'faltas_justificadas' => $justificadas,
        ];
    }

    /** @return list<Carbon> los lunes desde la semana del inicio hasta la del fin */
    public function semanasDelPeriodo(Pasantia $pasantia): array
    {
        $lunes = $pasantia->fecha_inicio->copy()->startOfWeek(CarbonInterface::MONDAY);
        $ultimo = $pasantia->fecha_fin_prevista->copy()->startOfWeek(CarbonInterface::MONDAY);
        $semanas = [];

        while ($lunes->lte($ultimo)) {
            $semanas[] = $lunes->copy();
            $lunes->addWeek();
        }

        return $semanas;
    }

    private function enPeriodo(Pasantia $pasantia, Carbon $fecha): bool
    {
        return $fecha->betweenIncluded($pasantia->fecha_inicio, $pasantia->fecha_fin_prevista);
    }

    /** Un día del horario, dentro del período y que no es feriado. */
    private function programado(Pasantia $pasantia, Carbon $fecha): bool
    {
        return $this->enPeriodo($pasantia, $fecha)
            && in_array($fecha->dayOfWeekIso, array_map('intval', $pasantia->dias_jornada ?? []), true)
            && ! $this->esFeriado($fecha, $this->feriados());
    }

    /** La semana ya pasó: su último día dentro del período es anterior a hoy. */
    private function termino(Pasantia $pasantia, Carbon $lunes, Carbon $hoy): bool
    {
        $ultimo = $lunes->copy()->endOfWeek(CarbonInterface::SUNDAY)->startOfDay();
        if ($ultimo->gt($pasantia->fecha_fin_prevista)) {
            $ultimo = $pasantia->fecha_fin_prevista->copy();
        }

        return $ultimo->lt($hoy);
    }
}
