<?php

namespace App\Services\Asistencia\Feriados;

use App\Enums\Permiso;
use App\Enums\TipoDiaNoLaborable;
use App\Enums\TrasladoFeriado;
use App\Exceptions\ReglaNegocioException;
use App\Models\Asistencia\CalendarioFeriados;
use App\Models\Asistencia\DiaNoLaborable;
use App\Models\Asistencia\FeriadoInstitucional;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * La pantalla «Feriados» (docs/diseno-feriados.md, sección 4): el calendario de
 * un año, y registrar, cambiar, quitar y confirmar sus días.
 *
 * El primer cambio guarda el año con los días que propone la ley. Se tocan el
 * año en curso y el siguiente; los anteriores son solo de consulta (D8). Ningún
 * cambio recalcula los trámites que ya tienen su fecha (D5).
 */
final class GestionCalendarioService
{
    /** El primer año con calendario en el SGTH (D6). */
    public const PRIMER_ANIO = 2026;

    /** Más lejos de su fecha, el descanso es un error al escribirlo. */
    private const MAXIMO_DIAS_DE_TRASLADO = 15;

    public function __construct(
        private readonly CalendarioInstitucional $calendario,
        private readonly CalendarioDeLey $ley,
    ) {
    }

    /** @return list<int>  los años que se pueden abrir */
    public static function anios(): array
    {
        return range(self::PRIMER_ANIO, max(self::PRIMER_ANIO, now()->year) + 1);
    }

    /** En diciembre se prepara el siguiente; el resto del año, el que corre. */
    public static function anioInicial(): int
    {
        return now()->year + (now()->month === 12 ? 1 : 0);
    }

    /**
     * El calendario de un año. Trae también los descansos del siguiente que
     * caen en este: el Año Nuevo de 2028 se descansa el 31 de diciembre de 2027.
     *
     * @return array{
     *     anio: int, anios: list<int>, cerrado: bool, por_confirmar: bool, puede_gestionar: bool,
     *     confirmado_en: string|null, confirmado_por: string|null, norma: string|null,
     *     dias: list<array{
     *         clave: string, anio: int, nombre: string, tipo: string, tipo_etiqueta: string,
     *         fecha: string, descanso: string, trasladado: bool, norma: string|null,
     *         se_repite: bool, puede_cambiar: bool, puede_quitar: bool
     *     }>
     * }
     */
    public function ver(int $anio, User $usuario): array
    {
        $gestiona = $usuario->can(Permiso::GESTIONAR_FERIADOS->value) && $this->abierto($anio);
        $guardado = $this->calendario->guardado($anio)?->loadMissing('confirmadoPor.servidor:id,nombre,apellido');
        $confirmo = $guardado?->confirmadoPor;

        $filas = array_map(fn (DiaDeDescanso $dia) => $this->fila($dia, $anio, $gestiona), $this->calendario->dias($anio));
        foreach ($this->calendario->dias($anio + 1) as $dia) {
            if ($dia->descanso->year === $anio) {
                $filas[] = $this->fila($dia, $anio + 1, false);
            }
        }
        usort($filas, fn (array $a, array $b) => [$a['descanso'], $a['fecha']] <=> [$b['descanso'], $b['fecha']]);

        return [
            'anio'            => $anio,
            'anios'           => self::anios(),
            'cerrado'         => ! $this->abierto($anio),
            'por_confirmar'   => $this->porConfirmar($anio),
            'puede_gestionar' => $gestiona,
            'confirmado_en'   => $guardado?->confirmado_en?->toIso8601String(),
            'confirmado_por'  => $confirmo?->servidor
                ? trim("{$confirmo->servidor->apellido} {$confirmo->servidor->nombre}")
                : $confirmo?->usuario_ti,
            'norma'           => $guardado?->norma,
            'dias'            => $filas,
        ];
    }

    /**
     * Si falta que Talento Humano lo compare con el cronograma oficial. 2026 se
     * guardó con los días que ya se habían descansado (D6): no hay qué esperar.
     */
    public function porConfirmar(int $anio): bool
    {
        return $this->abierto($anio) && $anio > self::PRIMER_ANIO && ! $this->calendario->guardado($anio)?->confirmado_en;
    }

    /** El día en que se descansaría un feriado local de esa fecha, según la ley. */
    public function descansoPropuesto(CarbonImmutable $fecha): CarbonImmutable
    {
        return $this->ley->trasladar($fecha, array_map(
            fn (DiaDeDescanso $dia) => $dia->fecha,
            // La suspensión de la jornada no es un feriado: no forma días continuos.
            array_filter($this->calendario->dias($fecha->year), fn (DiaDeDescanso $dia) => $dia->tipo !== TipoDiaNoLaborable::SUSPENSION),
        ));
    }

    /** @param array{tipo: string, nombre: string, fecha: string, descanso?: string|null, se_repite?: bool, norma?: string|null} $datos */
    public function registrar(int $anio, array $datos): void
    {
        $this->exigirAbierto($anio);

        $tipo = TipoDiaNoLaborable::from($datos['tipo']);
        $esLocal = $tipo === TipoDiaNoLaborable::LOCAL;
        $fecha = CarbonImmutable::parse($datos['fecha'])->startOfDay();
        $descanso = $esLocal ? CarbonImmutable::parse($datos['descanso'])->startOfDay() : $fecha;

        if ($fecha->year !== $anio) {
            $this->fallar('fecha', "La fecha tiene que ser de {$anio}.");
        }
        if ($esLocal) {
            foreach ($this->calendario->dias($anio) as $dia) {
                if ($dia->tipo !== TipoDiaNoLaborable::SUSPENSION && $dia->fecha->equalTo($fecha)) {
                    $this->fallar('fecha', "Ese día ya es feriado: {$dia->nombre}.");
                }
            }
        }
        $this->exigirDescansoValido($fecha, $descanso, $esLocal ? 'descanso' : 'fecha');
        $this->exigirNorma($datos['norma'] ?? null, $tipo === TipoDiaNoLaborable::SUSPENSION, $descanso);

        DB::transaction(function () use ($anio, $datos, $tipo, $fecha, $descanso, $esLocal) {
            $calendario = $this->calendario->guardar($anio);
            $feriado = $esLocal && ($datos['se_repite'] ?? false) ? $this->repetirDesde($anio, $datos['nombre'], $fecha) : null;

            $calendario->dias()->create([
                'feriado_id'     => $feriado?->id,
                'nombre'         => $datos['nombre'],
                'tipo'           => $tipo,
                'fecha'          => $fecha,
                'fecha_descanso' => $descanso,
                'norma'          => $datos['norma'] ?? null,
            ]);
        });
    }

    /** Cuando el decreto se aparta de la regla: el día nuevo, con su norma. */
    public function cambiarDescanso(int $anio, string $clave, string $descanso, string $norma): void
    {
        $this->exigirAbierto($anio);

        DB::transaction(function () use ($anio, $clave, $descanso, $norma) {
            $dia = $this->dia($anio, $clave);
            if ($dia->tipo === TipoDiaNoLaborable::SUSPENSION) {
                throw new ReglaNegocioException('Una suspensión de la jornada no se traslada. Quítela y regístrela con la fecha correcta.');
            }

            $nuevo = CarbonImmutable::parse($descanso)->startOfDay();
            $this->exigirDescansoValido($dia->fecha->toImmutable(), $nuevo, 'descanso', $dia);
            $dia->update(['fecha_descanso' => $nuevo, 'norma' => $norma]);
        });
    }

    /**
     * Quita un día registrado a mano. Si se repite cada año, puede quitarse
     * solo de este o también de los siguientes.
     */
    public function quitar(int $anio, string $clave, bool $tambienLosSiguientes): void
    {
        $this->exigirAbierto($anio);

        DB::transaction(function () use ($anio, $clave, $tambienLosSiguientes) {
            $dia = $this->dia($anio, $clave);
            if ($dia->tipo === TipoDiaNoLaborable::NACIONAL) {
                throw new ReglaNegocioException('Un feriado nacional no se quita. Si el decreto lo movió, cambie el día en que se descansa.');
            }

            $feriado = $dia->feriado;
            if (! $tambienLosSiguientes || $feriado === null) {
                $dia->delete();

                return;
            }

            $this->congelarHasta($anio);
            DiaNoLaborable::where('feriado_id', $feriado->id)
                ->whereRelation('calendario', 'anio', '>=', $anio)
                ->get()
                ->each(fn (DiaNoLaborable $d) => $d->delete());
            $feriado->delete();
        });
    }

    /** Talento Humano lo comparó con el cronograma oficial. Volver a confirmarlo cambia la norma. */
    public function confirmar(int $anio, ?string $norma, User $usuario): void
    {
        $this->exigirAbierto($anio);

        DB::transaction(fn () => $this->calendario->guardar($anio)->update([
            'norma'          => $norma,
            'confirmado_por' => $usuario->id,
            'confirmado_en'  => now(),
        ]));
    }

    // ── Apoyos ──────────────────────────────────────────────────

    private function abierto(int $anio): bool
    {
        return $anio >= now()->year && $anio <= now()->year + 1;
    }

    private function exigirAbierto(int $anio): void
    {
        if (! $this->abierto($anio)) {
            throw new ReglaNegocioException("El calendario de {$anio} es solo de consulta: se cambian el del año en curso y el del siguiente.");
        }
    }

    /** El día guardado, por su clave. Si el año era una propuesta, lo guarda. */
    private function dia(int $anio, string $clave): DiaNoLaborable
    {
        return $this->calendario->guardar($anio)->dias()
            ->where($clave[0] === 'f' ? 'feriado_id' : 'id', (int) substr($clave, 1))
            ->firstOrFail();
    }

    private function exigirDescansoValido(CarbonImmutable $fecha, CarbonImmutable $descanso, string $campo, ?DiaNoLaborable $elMismo = null): void
    {
        $anterior = $elMismo?->fecha_descanso;

        if ($descanso->year < now()->year || ($anterior && $anterior->year < now()->year)) {
            $this->fallar($campo, 'Ese descanso cae en un año anterior, que es solo de consulta.');
        }
        if ($descanso->isWeekend()) {
            $this->fallar($campo, 'Ese día es sábado o domingo, que ya no son hábiles. Elija uno de lunes a viernes.');
        }
        if (abs($fecha->diffInDays($descanso)) > self::MAXIMO_DIAS_DE_TRASLADO) {
            $this->fallar($campo, 'El descanso no puede estar a más de '.self::MAXIMO_DIAS_DE_TRASLADO.' días del feriado.');
        }

        foreach ([$descanso->year - 1, $descanso->year, $descanso->year + 1] as $anio) {
            foreach ($this->calendario->dias($anio) as $dia) {
                if ($dia->descanso->equalTo($descanso) && ($elMismo === null || $dia->id !== $elMismo->id)) {
                    $this->fallar($campo, "Ese día ya se descansa: {$dia->nombre}.");
                }
            }
        }
    }

    /** La suspensión sale de un decreto; y un día que ya pasó se corrige con la norma que lo respalda (D8). */
    private function exigirNorma(?string $norma, bool $esSuspension, CarbonImmutable $descanso): void
    {
        if (blank($norma) && ($esSuspension || $descanso->lt(today()))) {
            $this->fallar('norma', $esSuspension
                ? 'Escriba el decreto o la resolución que suspende la jornada.'
                : 'Ese día ya pasó: escriba la norma que lo respalda.');
        }
    }

    /** Pone el feriado en el catálogo, y en los calendarios posteriores que ya estén guardados. */
    private function repetirDesde(int $anio, string $nombre, CarbonImmutable $fecha): FeriadoInstitucional
    {
        $this->congelarHasta($anio);

        $feriado = FeriadoInstitucional::firstOrCreate(
            ['mes' => $fecha->month, 'dia' => $fecha->day],
            ['descripcion' => $nombre, 'traslado' => TrasladoFeriado::LEY, 'es_nacional' => false],
        );

        CalendarioFeriados::where('anio', '>', $anio)->get()->each(function (CalendarioFeriados $calendario) use ($feriado, $nombre) {
            if (! checkdate($feriado->mes, $feriado->dia, $calendario->anio)
                || $calendario->dias()->where('feriado_id', $feriado->id)->exists()) {
                return;
            }
            $fecha = CarbonImmutable::create($calendario->anio, $feriado->mes, $feriado->dia);
            $calendario->dias()->create([
                'feriado_id'     => $feriado->id,
                'nombre'         => $nombre,
                'tipo'           => TipoDiaNoLaborable::LOCAL,
                'fecha'          => $fecha,
                'fecha_descanso' => $this->descansoPropuesto($fecha),
            ]);
        });

        return $feriado;
    }

    /**
     * Guarda los años hasta ese. Los que no están guardados se calculan con el
     * catálogo: sin esto, cambiarlo movería también los que ya pasaron.
     */
    private function congelarHasta(int $anio): void
    {
        foreach (range(self::PRIMER_ANIO, $anio) as $cada) {
            $this->calendario->guardar($cada);
        }
    }

    /** @return array<string, mixed> */
    private function fila(DiaDeDescanso $dia, int $anio, bool $gestiona): array
    {
        // Un descanso en un año que ya cerró no se toca (el Año Nuevo que se adelantó).
        $editable = $gestiona && $dia->descanso->year >= now()->year;

        return [
            'clave'         => $dia->clave(),
            'anio'          => $anio,
            'nombre'        => $dia->nombre,
            'tipo'          => $dia->tipo->value,
            'tipo_etiqueta' => $dia->tipo->etiqueta(),
            'fecha'         => $dia->fecha->toDateString(),
            'descanso'      => $dia->descanso->toDateString(),
            'trasladado'    => ! $dia->fecha->equalTo($dia->descanso),
            'norma'         => $dia->norma,
            'se_repite'     => $dia->feriadoId !== null,
            'puede_cambiar' => $editable && $dia->tipo !== TipoDiaNoLaborable::SUSPENSION,
            'puede_quitar'  => $editable && $dia->tipo !== TipoDiaNoLaborable::NACIONAL,
        ];
    }

    private function fallar(string $campo, string $mensaje): never
    {
        throw ValidationException::withMessages([$campo => $mensaje]);
    }
}
