<?php

namespace App\Http\Resources\Autoservicio;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Quien cumple años hoy, como lo ve cualquier servidor en el Portal.
 *
 * Campo por campo y a propósito poco: el nombre de pila con el primer
 * apellido, el cargo y la unidad. Ni la fecha de nacimiento ni la edad, ni la
 * cédula, ni la foto: la foto de otro servidor solo la ven él, Talento Humano
 * y Comunicación (FotografiaServidorPolicy).
 *
 * @mixin \App\Models\Expediente\Servidor
 */
class CumpleaneroResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'       => $this->id,
            'nombre'   => trim("{$this->nombre} {$this->apellido}"),
            /** @var string|null */
            'cargo'    => $this->puesto?->cargo?->nombre,
            /** @var string|null */
            'unidad'   => $this->unidadAdministrativa?->nombre,
            /**
             * Para marcar en la lista al propio servidor.
             *
             * @var bool
             */
            'es_usted' => $this->id === $request->user()?->servidor_id,
        ];
    }
}
