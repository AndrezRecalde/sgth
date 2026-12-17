<?php

namespace App\Services\Expediente;

use App\Enums\EstadoAccionPersonal;
use App\Models\Expediente\ContratoServidor;
use App\Models\Expediente\MovimientoPersonal;
use Illuminate\Support\Collection;

/**
 * Lo que vence en una ventana de fechas: las ausencias temporales por acto
 * (comisiones, licencias sin remuneración) y los contratos con plazo.
 *
 * Vivía dentro de `AplicarAccionesVigentesCommand`, que lo avisaba por consola
 * cada madrugada. Desde el 2026-12-16 lo lee también el Inicio de Talento
 * Humano, así que la regla está aquí una sola vez y el comando la usa.
 */
class VencimientosService
{
    /**
     * Ausencias registradas o notificadas cuyo `fecha_fin` cae en la ventana.
     * La que ya tiene reintegro, en trámite o emitido, no está por vencer:
     * Talento Humano ya se ocupó.
     *
     * @return Collection<int, MovimientoPersonal>
     */
    public function ausenciasPorVencer(string $desde, string $hasta): Collection
    {
        // Por query(): el modelo tiene también un esAusenciaTemporal() de
        // instancia, y la llamada estática caería en ese.
        return MovimientoPersonal::query()->esAusenciaTemporal()
            ->whereIn('estado', [EstadoAccionPersonal::REGISTRADA->value, EstadoAccionPersonal::NOTIFICADA->value])
            ->whereBetween('fecha_fin', [$desde, $hasta])
            ->whereDoesntHave('reintegro')
            ->with('servidor:id,nombre,apellido')
            ->orderBy('fecha_fin')
            ->orderBy('id')
            ->get();
    }

    /**
     * Vínculos vigentes cuyo `fecha_fin` cae en la ventana: ocasionales,
     * servicios profesionales y Código del Trabajo a plazo.
     *
     * @return Collection<int, ContratoServidor>
     */
    public function contratosPorVencer(string $desde, string $hasta): Collection
    {
        return ContratoServidor::where('estado', 'vigente')
            ->whereBetween('fecha_fin', [$desde, $hasta])
            ->with(['servidor:id,nombre,apellido', 'unidadAdministrativa:id,nombre'])
            ->orderBy('fecha_fin')
            ->orderBy('id')
            ->get();
    }
}
