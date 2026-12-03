<?php

namespace App\Services\Autoservicio;

use App\Models\Expediente\Servidor;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Los cumpleaños del día, para el inicio del Portal (2026-12-02).
 *
 * Los servidores activos de toda la institución cuya fecha de nacimiento cae
 * en el día y el mes de hoy; el año no cuenta, y no sale de aquí. Quien nació
 * un 29 de febrero los cumple el 28 en los años que no son bisiestos: si no,
 * pasaría tres años sin que el Portal lo felicite.
 */
final class CumpleanosService
{
    /** @return Collection<int, Servidor> */
    public function de(CarbonInterface $dia): Collection
    {
        $fechas = [[$dia->month, $dia->day]];

        if ($dia->month === 2 && $dia->day === 28 && ! $dia->isLeapYear()) {
            $fechas[] = [2, 29];
        }

        return Servidor::query()
            ->select(['id', 'nombre', 'apellido', 'puesto_id', 'unidad_administrativa_id'])
            ->with(['puesto:id,cargo_id', 'puesto.cargo:id,nombre', 'unidadAdministrativa:id,nombre'])
            ->where('estado', true)
            ->where(function (Builder $q) use ($fechas) {
                foreach ($fechas as [$mes, $diaDelMes]) {
                    $q->orWhere(fn (Builder $f) => $f
                        ->whereMonth('fecha_nacimiento', $mes)
                        ->whereDay('fecha_nacimiento', $diaDelMes));
                }
            })
            ->orderBy('apellido')
            ->orderBy('nombre')
            ->orderBy('id')
            ->get();
    }
}
