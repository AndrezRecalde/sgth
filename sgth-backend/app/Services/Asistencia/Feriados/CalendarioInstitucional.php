<?php

namespace App\Services\Asistencia\Feriados;

use App\Models\Asistencia\CalendarioFeriados;
use App\Models\Asistencia\DiaNoLaborable;
use App\Models\Asistencia\FeriadoInstitucional;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Los días no laborables de la institución (docs/diseno-feriados.md, 6.2): los
 * del año guardado y, si no lo está, los que propone la ley. Un año sin
 * confirmar no se queda sin feriados.
 *
 * Hay una instancia por petición (`AppServiceProvider`): las tablas, de pocas
 * decenas de filas, se leen enteras la primera vez que hacen falta.
 */
final class CalendarioInstitucional
{
    /** @var Collection<int, FeriadoInstitucional>|null */
    private ?Collection $catalogo = null;

    /** @var Collection<int, CalendarioFeriados>|null  por año */
    private ?Collection $guardados = null;

    /** @var array<int, list<DiaDeDescanso>> */
    private array $dias = [];

    /** @var array<int, array<string, true>> */
    private array $descansos = [];

    public function __construct(private readonly CalendarioDeLey $ley)
    {
    }

    /** Si ese día no es hábil por feriado o por suspensión de la jornada. */
    public function esFeriado(CarbonInterface $fecha): bool
    {
        $dia = $fecha->toDateString();

        // Un descanso puede caer en el año vecino: el Año Nuevo de 2028 es
        // sábado y se descansa el 31 de diciembre de 2027.
        foreach ([$fecha->year, $fecha->year + 1, $fecha->year - 1] as $anio) {
            if (isset($this->descansos($anio)[$dia])) {
                return true;
            }
        }

        return false;
    }

    /** @return list<DiaDeDescanso>  en el orden en que se descansan */
    public function dias(int $anio): array
    {
        return $this->dias[$anio] ??= $this->guardado($anio)?->dias
            ->map(fn (DiaNoLaborable $d) => new DiaDeDescanso(
                nombre: $d->nombre,
                tipo: $d->tipo,
                fecha: $d->fecha->toImmutable(),
                descanso: $d->fecha_descanso->toImmutable(),
                feriadoId: $d->feriado_id,
                norma: $d->norma,
                id: $d->id,
            ))->all() ?? $this->ley->dias($this->catalogo ??= FeriadoInstitucional::orderBy('id')->get(), $anio);
    }

    /** El calendario del año; si no está guardado, lo guarda con los días que propone la ley. */
    public function guardar(int $anio): CalendarioFeriados
    {
        if ($guardado = $this->guardado($anio)) {
            return $guardado;
        }

        $dias = $this->dias($anio);

        $calendario = DB::transaction(function () use ($anio, $dias) {
            $calendario = CalendarioFeriados::create(['anio' => $anio]);
            foreach ($dias as $dia) {
                $calendario->dias()->create([
                    'feriado_id'     => $dia->feriadoId,
                    'nombre'         => $dia->nombre,
                    'tipo'           => $dia->tipo,
                    'fecha'          => $dia->fecha,
                    'fecha_descanso' => $dia->descanso,
                    'norma'          => $dia->norma,
                ]);
            }

            return $calendario;
        });
        $this->olvidar();

        return $calendario;
    }

    /** Para volver a leer las tablas después de un cambio. */
    public function olvidar(): void
    {
        $this->catalogo = $this->guardados = null;
        $this->dias = $this->descansos = [];
    }

    /** El calendario guardado de ese año; nulo si todavía es la propuesta de la ley. */
    public function guardado(int $anio): ?CalendarioFeriados
    {
        $this->guardados ??= CalendarioFeriados::with('dias')->get()->keyBy('anio');

        return $this->guardados->get($anio);
    }

    /** @return array<string, true> */
    private function descansos(int $anio): array
    {
        if (! isset($this->descansos[$anio])) {
            $this->descansos[$anio] = [];
            foreach ($this->dias($anio) as $dia) {
                $this->descansos[$anio][$dia->descanso->toDateString()] = true;
            }
        }

        return $this->descansos[$anio];
    }
}
