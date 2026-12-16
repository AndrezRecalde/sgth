<?php

namespace App\Services\InventarioTi;

use App\Models\InventarioTi\BienInformatico;
use App\Models\InventarioTi\OrigenBien;
use App\Models\InventarioTi\TipoBien;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * El fin de la vida útil de un equipo: su fecha de compra (o, sin ella, la de
 * adquisición de su origen) más los años de vida útil de su tipo. Sin años en
 * el tipo o sin ninguna fecha, no tiene.
 *
 * Se calcula al registrar y al editar el equipo y, desde el 2026-12-16, también
 * al cambiar los años de su tipo: antes los equipos ya registrados se quedaban
 * con la fecha vieja, o sin fecha, hasta que alguien editara su ficha, y el
 * reporte de obsolescencia y el tablero no veían el cambio.
 */
final class VidaUtilBien
{
    /** El fin de la vida útil de un equipo con ese tipo, esa compra y ese origen. */
    public function fin(int|string|null $tipoId, mixed $fechaCompra, int|string|null $origenId): ?Carbon
    {
        $tipo = empty($tipoId) ? null : TipoBien::find($tipoId);
        $desde = $fechaCompra ?: (empty($origenId) ? null : OrigenBien::find($origenId)?->fecha_adquisicion);

        return $tipo ? $this->desde($tipo, $desde) : null;
    }

    /**
     * Rehace la fecha de los equipos del tipo con sus años actuales. Devuelve
     * cuántos cambiaron. Va directo a la tabla, por lotes de la misma fecha:
     * es un dato que se deriva del tipo, no una edición de la ficha.
     */
    public function recalcularDelTipo(TipoBien $tipo): int
    {
        /** @var array<string, list<int>> $porFecha La fecha nueva ('' si queda sin) y sus equipos. */
        $porFecha = [];

        BienInformatico::query()
            ->where('tipo_bien_id', $tipo->id)
            ->with('origen:id,fecha_adquisicion')
            ->select(['id', 'tipo_bien_id', 'fecha_compra', 'origen_bien_id', 'fecha_fin_vida_util'])
            ->chunkById(500, function (Collection $bienes) use ($tipo, &$porFecha) {
                foreach ($bienes as $bien) {
                    $nueva = $this->desde($tipo, $bien->fecha_compra ?? $bien->origen?->fecha_adquisicion)?->toDateString();
                    if ($nueva !== $bien->fecha_fin_vida_util?->toDateString()) {
                        $porFecha[$nueva ?? ''][] = $bien->id;
                    }
                }
            });

        $cambiados = 0;
        foreach ($porFecha as $fecha => $ids) {
            foreach (array_chunk($ids, 1000) as $lote) {
                $cambiados += BienInformatico::whereKey($lote)->toBase()
                    ->update(['fecha_fin_vida_util' => $fecha === '' ? null : $fecha]);
            }
        }

        return $cambiados;
    }

    private function desde(TipoBien $tipo, mixed $fecha): ?Carbon
    {
        return $tipo->anios_vida_util <= 0 || empty($fecha) ? null : Carbon::parse($fecha)->addYears($tipo->anios_vida_util);
    }
}
