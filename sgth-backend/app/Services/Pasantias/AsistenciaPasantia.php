<?php

namespace App\Services\Pasantias;

use App\Enums\EstadoPasantia;
use App\Helpers\DiasHabilesHelper;
use App\Models\Pasantias\AsistenciaMensualPasantia;
use App\Models\Pasantias\Pasantia;
use App\Http\Resources\Pasantias\PasantiaResource;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * La asistencia de una pasantía (docs/diseno-pasantias.md, 6.5; D5 y D14). Se
 * confirma por mes con la hoja de firmas y se anotan solo las excepciones
 * (decisión del 2026-12-04). Una sola regla para el avance, el cierre y el
 * certificado:
 *
 * - **Días programados:** los del horario dentro del período, sin los feriados
 *   institucionales. Valen las horas de la jornada salvo que se anote otra cosa.
 * - **Días asistidos:** los programados con horas.
 * - **Faltas justificadas:** salen de los programados; no suman ni restan.
 * - **Un día fuera del horario o un feriado con horas** es jornada
 *   diferenciada: suma horas, no días.
 * - **Porcentaje** = asistidos ÷ (programados − justificadas), sobre los meses
 *   confirmados. Los que ya terminaron sin confirmar se cuentan aparte.
 */
class AsistenciaPasantia
{
    use DiasHabilesHelper;

    /** El mínimo para el certificado de culminación (D5). */
    public const MINIMO = 80;

    private const MESES = [
        1 => 'enero', 2 => 'febrero', 3 => 'marzo', 4 => 'abril', 5 => 'mayo', 6 => 'junio',
        7 => 'julio', 8 => 'agosto', 9 => 'septiembre', 10 => 'octubre', 11 => 'noviembre', 12 => 'diciembre',
    ];

    /**
     * Los meses del período, con lo confirmado en cada uno. Un mes sin
     * confirmar enseña cómo quedaría: todos los días del horario asistidos.
     *
     * @return list<array<string, mixed>>
     */
    public function calendario(Pasantia $pasantia, ?CarbonInterface $hoy = null): array
    {
        $hoy = Carbon::parse($hoy ?? now())->startOfDay();
        $confirmados = $pasantia->meses->keyBy(fn (AsistenciaMensualPasantia $m) => $m->mes->format('Y-m'));

        return array_map(function (Carbon $mes) use ($pasantia, $hoy, $confirmados) {
            /** @var AsistenciaMensualPasantia|null $registro */
            $registro = $confirmados->get($mes->format('Y-m'));
            $dias = $this->diasDelMes($pasantia, $mes, $registro?->excepciones ?? [], $hoy);
            $confirmable = $this->confirmable($pasantia, $mes, $hoy);

            return [
                'mes'            => $mes->format('Y-m'),
                'etiqueta'       => self::etiqueta($mes),
                'desde'          => $this->primerDia($pasantia, $mes)->toDateString(),
                'hasta'          => $this->ultimoDia($pasantia, $mes)->toDateString(),
                'confirmable'    => $confirmable,
                'confirmado'     => $registro !== null,
                'pendiente'      => $registro === null && $confirmable,
                'confirmado_por' => $registro ? PasantiaResource::nombreDe($registro->confirmadoPor?->servidor) ?? $registro->confirmadoPor?->name : null,
                'confirmado_en'  => $registro?->updated_at?->toIso8601String(),
                'actividades'    => $registro?->actividades,
                'hoja'           => $registro?->documento ? ['id' => $registro->documento->id, 'nombre' => $registro->documento->nombre] : null,
                'dias'           => $dias,
                ...$this->totales($dias),
            ];
        }, $this->mesesDelPeriodo($pasantia));
    }

    /** @return array<string, mixed> */
    public function resumen(Pasantia $pasantia, ?CarbonInterface $hoy = null): array
    {
        $hoy = Carbon::parse($hoy ?? now())->startOfDay();
        $meses = $pasantia->meses;
        $programados = (int) $meses->sum('dias_programados');
        $asistidos = (int) $meses->sum('dias_asistidos');
        $justificadas = (int) $meses->sum('faltas_justificadas');
        $base = $programados - $justificadas;
        $porcentaje = $base > 0 ? round($asistidos / $base * 100, 1) : null;
        $todos = $this->mesesDelPeriodo($pasantia);
        $confirmados = $meses->map(fn (AsistenciaMensualPasantia $m) => $m->mes->format('Y-m'))->all();

        return [
            'horas'                 => round((float) $meses->sum('horas_total'), 2),
            'horas_requeridas'      => $pasantia->horas_requeridas,
            'dias_programados'      => $programados,
            'dias_asistidos'        => $asistidos,
            'faltas_justificadas'   => $justificadas,
            'faltas_injustificadas' => (int) $meses->sum('faltas_injustificadas'),
            'porcentaje'            => $porcentaje,
            'minimo'                => self::MINIMO,
            'alcanza_minimo'        => $porcentaje === null ? null : $porcentaje >= self::MINIMO,
            'meses_total'           => count($todos),
            'meses_confirmados'     => count($confirmados),
            'meses_pendientes'      => count(array_filter(
                $todos,
                fn (Carbon $mes) => ! in_array($mes->format('Y-m'), $confirmados, true) && $this->confirmable($pasantia, $mes, $hoy),
            )),
        ];
    }

    /**
     * Los días del mes dentro del período y lo que vale cada uno: la excepción
     * anotada o, si es del horario, las horas de la jornada.
     *
     * @param  array<string, array{horas?: mixed, falta?: ?string}>  $excepciones
     * @return list<array<string, mixed>>
     */
    public function diasDelMes(Pasantia $pasantia, Carbon $mes, array $excepciones, ?CarbonInterface $hoy = null): array
    {
        $hoy = Carbon::parse($hoy ?? now())->startOfDay();
        $jornada = $pasantia->horasDiarias();
        $dias = [];

        for ($fecha = $this->primerDia($pasantia, $mes); $fecha->lte($this->ultimoDia($pasantia, $mes)); $fecha->addDay()) {
            $programado = $this->programado($pasantia, $fecha);
            $excepcion = $excepciones[$fecha->toDateString()] ?? null;

            $dias[] = [
                'fecha'      => $fecha->toDateString(),
                'dia'        => $fecha->dayOfWeekIso,
                'programado' => $programado,
                'feriado'    => $this->esFeriado($fecha, $this->feriados()),
                'futuro'     => $fecha->gt($hoy),
                'excepcion'  => $excepcion !== null,
                'horas'      => $excepcion ? self::horas($excepcion) : ($programado ? $jornada : null),
                'falta'      => $excepcion['falta'] ?? null,
            ];
        }

        return $dias;
    }

    /**
     * Los totales del mes, que se guardan al confirmarlo.
     *
     * @param  list<array<string, mixed>>  $dias
     * @return array{horas_total: float, dias_programados: int, dias_asistidos: int, faltas_justificadas: int, faltas_injustificadas: int}
     */
    public function totales(array $dias): array
    {
        $totales = ['horas_total' => 0.0, 'dias_programados' => 0, 'dias_asistidos' => 0, 'faltas_justificadas' => 0, 'faltas_injustificadas' => 0];

        foreach ($dias as $dia) {
            $totales['horas_total'] += (float) ($dia['horas'] ?? 0);
            if (! $dia['programado']) {
                continue;
            }
            $totales['dias_programados']++;
            match (true) {
                ($dia['horas'] ?? 0) > 0              => $totales['dias_asistidos']++,
                $dia['falta'] === 'justificada'       => $totales['faltas_justificadas']++,
                $dia['falta'] === 'injustificada'     => $totales['faltas_injustificadas']++,
                default                               => null,
            };
        }
        $totales['horas_total'] = round($totales['horas_total'], 2);

        return $totales;
    }

    /**
     * Lo que está mal antes de confirmar un mes, por campo: `mes` o
     * `excepciones.{fecha}`.
     *
     * @param  array<string, array{horas?: mixed, falta?: ?string}>  $excepciones
     * @return array<string, string>
     */
    public function erroresDelMes(Pasantia $pasantia, Carbon $mes, array $excepciones, ?CarbonInterface $hoy = null): array
    {
        $hoy = Carbon::parse($hoy ?? now())->startOfDay();

        if (! in_array($mes->format('Y-m'), array_map(fn (Carbon $m) => $m->format('Y-m'), $this->mesesDelPeriodo($pasantia)), true)) {
            return ['mes' => 'Ese mes está fuera de la pasantía.'];
        }
        if (! $this->confirmable($pasantia, $mes, $hoy)) {
            return ['mes' => 'El mes se confirma cuando termina: su último día es el '.$this->ultimoDia($pasantia, $mes)->format('d/m/Y').'.'];
        }

        $errores = [];
        foreach ($excepciones as $fecha => $valor) {
            $dia = Carbon::hasFormat((string) $fecha, 'Y-m-d') ? Carbon::parse($fecha)->startOfDay() : null;
            $horas = self::horas($valor);
            $falta = $valor['falta'] ?? null;

            $error = match (true) {
                ! $dia || $dia->lt($this->primerDia($pasantia, $mes)) || $dia->gt($this->ultimoDia($pasantia, $mes))
                    => 'Ese día no es de este mes de la pasantía.',
                ($horas === null) === ($falta === null) => 'Anote otras horas o la falta.',
                $horas !== null && ($horas <= 0 || $horas > 16) => 'Más de 0 y hasta 16 horas.',
                $falta !== null && ! $this->programado($pasantia, $dia) => 'No le tocaba ese día: no hay falta que anotar.',
                default => null,
            };

            if ($error) {
                $errores["excepciones.{$fecha}"] = $error;
            }
        }

        return $errores;
    }

    /** Se confirma cuando termina: su último día dentro del período ya llegó. */
    public function confirmable(Pasantia $pasantia, Carbon $mes, Carbon $hoy): bool
    {
        return $this->ultimoDia($pasantia, $mes)->lte($hoy);
    }

    /** @return list<Carbon> el primer día de cada mes del período */
    public function mesesDelPeriodo(Pasantia $pasantia): array
    {
        $mes = $pasantia->fecha_inicio->copy()->startOfMonth();
        $ultimo = $pasantia->fechaFin()->startOfMonth();
        $meses = [];

        while ($mes->lte($ultimo)) {
            $meses[] = $mes->copy();
            $mes->addMonthNoOverflow();
        }

        return $meses;
    }

    /**
     * Los meses del período que nadie confirmó. Sin ellos no hay porcentaje:
     * frenan el cierre y la emisión de la constancia.
     *
     * @return list<string> sus etiquetas, «enero de 2027»
     */
    public function mesesSinConfirmar(Pasantia $pasantia): array
    {
        $confirmados = $pasantia->meses->map(fn (AsistenciaMensualPasantia $m) => $m->mes->format('Y-m'))->all();

        return array_values(array_map(
            fn (Carbon $mes) => self::etiqueta($mes),
            array_filter($this->mesesDelPeriodo($pasantia), fn (Carbon $mes) => ! in_array($mes->format('Y-m'), $confirmados, true)),
        ));
    }

    /**
     * Una terminada a la que todavía le falta confirmar algún mes. De esos
     * meses sale la constancia de horas: la ficha lo pide y el tutor la sigue
     * viendo en «Mis pasantes». Con incumplimiento no hay constancia, así que
     * no se pide, aunque se pueda seguir confirmando (decisión del 2026-12-07).
     */
    public function esperaAsistencia(Pasantia $pasantia): bool
    {
        return $pasantia->estado === EstadoPasantia::TERMINADA
            && $pasantia->motivo_terminacion?->daConstancia() === true
            && $this->mesesSinConfirmar($pasantia) !== [];
    }

    public static function etiqueta(Carbon $mes): string
    {
        return self::MESES[$mes->month].' de '.$mes->year;
    }

    /** «7 de diciembre de 2026», como va en el certificado. */
    public static function fechaEnLetras(CarbonInterface $dia): string
    {
        return $dia->day.' de '.self::MESES[$dia->month].' de '.$dia->year;
    }

    /** Siempre una copia: las fechas del modelo no se tocan. */
    private function primerDia(Pasantia $pasantia, Carbon $mes): Carbon
    {
        $inicio = $mes->copy()->startOfMonth();

        return $inicio->lt($pasantia->fecha_inicio) ? $pasantia->fecha_inicio->copy()->startOfDay() : $inicio;
    }

    private function ultimoDia(Pasantia $pasantia, Carbon $mes): Carbon
    {
        $fin = $mes->copy()->endOfMonth()->startOfDay();

        return $fin->gt($pasantia->fechaFin()) ? $pasantia->fechaFin()->startOfDay() : $fin;
    }

    /** Un día del horario, dentro del período y que no es feriado. */
    private function programado(Pasantia $pasantia, Carbon $fecha): bool
    {
        return $fecha->betweenIncluded($pasantia->fecha_inicio, $pasantia->fechaFin())
            && in_array($fecha->dayOfWeekIso, array_map('intval', $pasantia->dias_jornada ?? []), true)
            && ! $this->esFeriado($fecha, $this->feriados());
    }

    private static function horas(mixed $valor): ?float
    {
        $horas = is_array($valor) ? ($valor['horas'] ?? null) : null;

        return $horas === null || $horas === '' ? null : (float) $horas;
    }
}
