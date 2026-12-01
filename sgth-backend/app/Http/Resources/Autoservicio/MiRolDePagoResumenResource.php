<?php

namespace App\Http\Resources\Autoservicio;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Un rol de pago en el listado de «Mis roles de pago» del Portal. Los montos
 * van como texto con dos decimales, igual que los `decimal:2` del resto de la
 * API.
 *
 * @mixin \App\Services\Nomina\Olympo\RolDePagoResumen
 */
class MiRolDePagoResumenResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'               => $this->id,
            'tipo_codigo'      => $this->tipoCodigo,
            'tipo'             => $this->tipo,
            'periodo_desde'    => $this->periodoDesde,
            'periodo_hasta'    => $this->periodoHasta,
            'total_ingresos'   => $this->totalIngresos,
            'total_descuentos' => $this->totalDescuentos,
            'a_pagar'          => $this->aPagar,
        ];
    }
}
