<?php

namespace App\Http\Resources\Pasantias;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Una institución educativa del catálogo.
 *
 * @mixin \App\Models\Pasantias\InstitucionEducativa
 */
class InstitucionEducativaResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'              => $this->id,
            'nombre'          => $this->nombre,
            'siglas'          => $this->siglas,
            'tipo'            => $this->tipo->value,
            'tipo_etiqueta'   => $this->tipo->etiqueta(),
            'pais'            => $this->pais,
            'extranjera'      => $this->esExtranjera(),
            'canton_id'       => $this->canton_id,
            'canton'          => $this->canton?->nombre,
            'provincia_id'    => $this->canton?->provincia_id,
            'provincia'       => $this->canton?->provincia?->nombre,
            'activa'          => $this->activa,
            'convenios_count' => (int) ($this->convenios_count ?? 0),
        ];
    }
}
