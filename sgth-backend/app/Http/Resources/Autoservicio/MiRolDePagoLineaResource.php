<?php

namespace App\Http\Resources\Autoservicio;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Una línea del rol de pago: el concepto y su valor en la columna de ingresos
 * o en la de descuentos. La otra columna va en null.
 *
 * @mixin \App\Services\Nomina\Olympo\LineaRolDePago
 */
class MiRolDePagoLineaResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'concepto'  => $this->concepto,
            'ingreso'   => $this->ingreso,
            'descuento' => $this->descuento,
        ];
    }
}
