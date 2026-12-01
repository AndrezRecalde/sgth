<?php

namespace App\Http\Resources\Autoservicio;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Un rol de pago completo en el Portal: lo mismo que el PDF de Olympo. El
 * encabezado (quién, dónde trabajaba ese mes y desde cuándo), las líneas que
 * imprime Olympo y los totales de esas líneas.
 *
 * @mixin \App\Services\Nomina\Olympo\RolDePago
 */
class MiRolDePagoResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'               => $this->resumen->id,
            'tipo_codigo'      => $this->resumen->tipoCodigo,
            'tipo'             => $this->resumen->tipo,
            'periodo_desde'    => $this->resumen->periodoDesde,
            'periodo_hasta'    => $this->resumen->periodoHasta,
            'institucion'      => $this->institucion,
            'servidor'         => $this->servidor,
            'identificacion'   => $this->identificacion,
            'correo'           => $this->correo,
            'departamento'     => $this->departamento,
            'cargo'            => $this->cargo,
            'fecha_ingreso'    => $this->fechaIngreso,
            'observacion'      => $this->observacion,
            'lineas'           => MiRolDePagoLineaResource::collection($this->lineas),
            'total_ingresos'   => $this->resumen->totalIngresos,
            'total_descuentos' => $this->resumen->totalDescuentos,
            'a_pagar'          => $this->resumen->aPagar,
        ];
    }
}
