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
    public function calendario(Pasantia $pasantia, ?CarbonInterface $ahora = null): array
    {
        $ahora = Carbon::parse($ahora ?? now());
        $hoy = $ahora->copy()->startOfDay();
        $registros = $this->registrosPorMes($pasantia);

        return array_map(function (Carbon $mes) use ($pasantia, $ahora, $hoy, $registros) {
            /** @var AsistenciaMensualPasantia|null $registro */
            $registro = $registros->get($mes->format('Y-m'));
            $dias = $this->diasDelMes($pasantia, $mes, $registro?->excepciones ?? [], $hoy);
            $confirmable = $this->confirmable($pasantia, $mes, $ahora);
            $cubierto = $registro !== null && $this->cubierto($pasantia, $registro);
            $sinJornada = $this->ultimoDelHorario($pasantia, $mes) === null;

            return [
                'mes'              => $mes->format('Y-m'),
                'etiqueta'         => self::etiqueta($mes),
                'desde'            => $this->primerDia($pasantia, $mes)->toDateString(),
                'hasta'            => $this->ultimoDia($pasantia, $mes)->toDateString(),
                'confirmable'      => $confirmable,
                'confirmado'       => $cubierto,
                // Confirmado, pero el período le agregó días que nadie confirmó.
                'incompleto'       => $registro !== null && ! $cubierto,
                'confirmado_hasta' => $registro?->hasta->toDateString(),
                // Ningún día del horario cae en él: no se pide, aunque se puede
                // confirmar si hubo jornada diferenciada (segunda revisión del #764).
                'sin_jornada'      => $sinJornada,
                'pendiente'        => ! $cubierto && $confirmable && ! ($sinJornada && $registro === null),
                'confirmado_por'   => $registro ? PasantiaResource::nombreDe($registro->confirmadoPor?->servidor) ?? $registro->confirmadoPor?->name : null,
                'confirmado_en'    => $registro?->updated_at?->toIso8601String(),
                'actividades'      => $registro?->actividades,
                'hoja'             => $registro?->documento ? ['id' => $registro->documento->id, 'nombre' => $registro->documento->nombre] : null,
                'dias'             => $dias,
                ...($registro ? $this->totalesDe($pasantia, $registro) : $this->totales($dias)),
            ];
        }, $this->mesesDelPeriodo($pasantia));
    }

    /**
     * El avance, en vivo: lo anotado en cada mes confirmado con el horario y
     * los feriados de hoy, solo en los días que cubrió su confirmación. Así no
     * queda viejo si después se corrige el horario, se amplía el plazo o se
     * registra un feriado (revisión del #764).
     *
     * @return array<string, mixed>
     */
    public function resumen(Pasantia $pasantia, ?CarbonInterface $ahora = null): array
    {
        $ahora = Carbon::parse($ahora ?? now());
        $registros = $this->registrosPorMes($pasantia);
        $todos = $this->mesesDelPeriodo($pasantia);
        $suma = ['horas_total' => 0.0, 'dias_programados' => 0, 'dias_asistidos' => 0, 'faltas_justificadas' => 0, 'faltas_injustificadas' => 0];
        $total = 0;
        $confirmados = 0;
        $pendientes = 0;

        // Solo los meses del período: uno que quedó fuera tras una corrección ya no cuenta.
        foreach ($todos as $mes) {
            /** @var AsistenciaMensualPasantia|null $registro */
            $registro = $registros->get($mes->format('Y-m'));

            // Sin días del horario y sin nada anotado, el mes no se pide ni cuenta.
            if ($registro === null && $this->ultimoDelHorario($pasantia, $mes) === null) {
                continue;
            }

            if ($registro) {
                foreach ($this->totalesDe($pasantia, $registro) as $clave => $valor) {
                    $suma[$clave] += $valor;
                }
            }

            $cubierto = $registro !== null && $this->cubierto($pasantia, $registro);
            $total++;
            $confirmados += $cubierto ? 1 : 0;
            $pendientes += ! $cubierto && $this->confirmable($pasantia, $mes, $ahora) ? 1 : 0;
        }

        $base = $suma['dias_programados'] - $suma['faltas_justificadas'];
        $porcentaje = $base > 0 ? round($suma['dias_asistidos'] / $base * 100, 1) : null;

        return [
            'horas'                 => round($suma['horas_total'], 2),
            'horas_requeridas'      => $pasantia->horas_requeridas,
            'dias_programados'      => $suma['dias_programados'],
            'dias_asistidos'        => $suma['dias_asistidos'],
            'faltas_justificadas'   => $suma['faltas_justificadas'],
            'faltas_injustificadas' => $suma['faltas_injustificadas'],
            'porcentaje'            => $porcentaje,
            'minimo'                => self::MINIMO,
            'alcanza_minimo'        => $porcentaje === null ? null : $porcentaje >= self::MINIMO,
            'meses_total'           => $total,
            'meses_confirmados'     => $confirmados,
            'meses_pendientes'      => $pendientes,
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
    public function erroresDelMes(Pasantia $pasantia, Carbon $mes, array $excepciones, ?CarbonInterface $ahora = null): array
    {
        $ahora = Carbon::parse($ahora ?? now());

        if (! in_array($mes->format('Y-m'), array_map(fn (Carbon $m) => $m->format('Y-m'), $this->mesesDelPeriodo($pasantia)), true)) {
            return ['mes' => 'Ese mes está fuera de la pasantía.'];
        }
        if (! $this->confirmable($pasantia, $mes, $ahora)) {
            $termina = $this->terminaEl($pasantia, $mes);

            return ['mes' => 'El mes se confirma cuando termina: el '.$termina->format('d/m/Y').' desde las '.$termina->format('H:i').'.'];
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

    /**
     * Se confirma cuando termina: desde la hora de salida de su último día del
     * horario dentro del período, cuando la hoja de ese día ya está firmada
     * (decisión del 2026-12-07). Antes se podía desde la mañana de ese día; y
     * hasta la segunda revisión del #764, un mes que acababa en fin de semana
     * esperaba a ese sábado o domingo.
     */
    public function confirmable(Pasantia $pasantia, Carbon $mes, CarbonInterface $ahora): bool
    {
        return Carbon::parse($ahora)->gte($this->terminaEl($pasantia, $mes));
    }

    /**
     * Si la confirmación del mes cubrió todos los días del horario que hoy
     * tiene en el período. Una ampliación del plazo le agrega días que nadie
     * confirmó: el mes vuelve a pedirse para completarlo. Un fin de semana o
     * un feriado que gane no lo deja incompleto.
     */
    public function cubierto(Pasantia $pasantia, AsistenciaMensualPasantia $registro): bool
    {
        $mes = $registro->mes->copy()->startOfMonth();

        for ($fecha = $this->primerDia($pasantia, $mes); $fecha->lte($this->ultimoDia($pasantia, $mes)); $fecha->addDay()) {
            $fuera = $fecha->lt($registro->desde) || $fecha->gt($registro->hasta);
            if ($fuera && $this->programado($pasantia, $fecha)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Los días del mes dentro del período, que cubre una confirmación.
     *
     * @return array{desde: string, hasta: string}
     */
    public function diasCubiertos(Pasantia $pasantia, Carbon $mes): array
    {
        return [
            'desde' => $this->primerDia($pasantia, $mes)->toDateString(),
            'hasta' => $this->ultimoDia($pasantia, $mes)->toDateString(),
        ];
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
     * Los meses del período que nadie confirmó, o que una ampliación dejó
     * incompletos. Sin ellos no hay porcentaje: frenan el cierre y la emisión
     * de la constancia. Uno sin días del horario no se pide: antes había que
     * subir la hoja de un mes en que no hubo asistencia (segunda revisión del #764).
     *
     * @return list<string> sus etiquetas, «enero de 2027»
     */
    public function mesesSinConfirmar(Pasantia $pasantia): array
    {
        $registros = $this->registrosPorMes($pasantia);

        return array_values(array_map(
            fn (Carbon $mes) => self::etiqueta($mes),
            array_filter($this->mesesDelPeriodo($pasantia), function (Carbon $mes) use ($pasantia, $registros) {
                $registro = $registros->get($mes->format('Y-m'));

                return $registro === null
                    ? $this->ultimoDelHorario($pasantia, $mes) !== null
                    : ! $this->cubierto($pasantia, $registro);
            }),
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

    /** @return \Illuminate\Support\Collection<string, AsistenciaMensualPasantia> los meses confirmados, por `YYYY-MM` */
    private function registrosPorMes(Pasantia $pasantia): \Illuminate\Support\Collection
    {
        return $pasantia->meses->keyBy(fn (AsistenciaMensualPasantia $m) => $m->mes->format('Y-m'));
    }

    /**
     * Los totales de un mes confirmado, con el horario y los feriados de hoy y
     * solo en los días que cubrió su confirmación.
     *
     * @return array{horas_total: float, dias_programados: int, dias_asistidos: int, faltas_justificadas: int, faltas_injustificadas: int}
     */
    private function totalesDe(Pasantia $pasantia, AsistenciaMensualPasantia $registro): array
    {
        $desde = $registro->desde->toDateString();
        $hasta = $registro->hasta->toDateString();

        return $this->totales(array_values(array_filter(
            $this->diasDelMes($pasantia, $registro->mes->copy()->startOfMonth(), $registro->excepciones ?? []),
            fn (array $dia) => $dia['fecha'] >= $desde && $dia['fecha'] <= $hasta,
        )));
    }

    /**
     * El último día del horario del mes en el período, a la hora de salida.
     * Sin ninguno, el último día del período en el mes.
     */
    private function terminaEl(Pasantia $pasantia, Carbon $mes): Carbon
    {
        $ultimo = $this->ultimoDelHorario($pasantia, $mes) ?? $this->ultimoDia($pasantia, $mes);

        return $pasantia->hora_salida
            ? $ultimo->setTimeFromTimeString(substr((string) $pasantia->hora_salida, 0, 5))
            : $ultimo->endOfDay();
    }

    /** El último día del horario del mes dentro del período; `null` si no tiene ninguno. */
    private function ultimoDelHorario(Pasantia $pasantia, Carbon $mes): ?Carbon
    {
        $primero = $this->primerDia($pasantia, $mes);

        for ($fecha = $this->ultimoDia($pasantia, $mes); $fecha->gte($primero); $fecha->subDay()) {
            if ($this->programado($pasantia, $fecha)) {
                return $fecha->copy();
            }
        }

        return null;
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
