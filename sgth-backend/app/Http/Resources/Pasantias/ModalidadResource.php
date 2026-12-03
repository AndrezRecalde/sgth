<?php

namespace App\Http\Resources\Pasantias;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Una modalidad de pasantía y si la institución la recibe hoy.
 *
 * @mixin \App\Models\Pasantias\Modalidad
 */
class ModalidadResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'          => $this->id,
            'modalidad'   => $this->modalidad->value,
            'etiqueta'    => $this->modalidad->etiqueta(),
            'descripcion' => $this->modalidad->descripcion(),
            // Solo la del Ministerio del Trabajo lleva reconocimiento económico e IESS.
            'es_pagada'   => $this->modalidad->esPagada(),
            'activa'      => $this->activa,
        ];
    }
}
