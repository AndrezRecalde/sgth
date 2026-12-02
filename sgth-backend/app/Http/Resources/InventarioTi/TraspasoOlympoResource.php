<?php

namespace App\Http\Resources\InventarioTi;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Un traspaso aprobado en el historial de un bien de Olympo. `de` y `a` son
 * personas, «Custodio externo» o null (sale de bodega o va a una ubicación).
 *
 * @mixin \App\Services\Bienes\Olympo\TraspasoOlympo
 */
class TraspasoOlympoResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'        => $this->id,
            'fecha'     => $this->fecha,
            'documento' => $this->documento,
            'de'        => $this->de,
            'a'         => $this->a,
            'ubicacion' => $this->ubicacion,
        ];
    }
}
