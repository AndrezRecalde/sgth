<?php

namespace App\Http\Resources\Pasantias;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Un certificado o una constancia emitidos, para la ficha de la pasantía.
 *
 * @mixin \App\Models\Pasantias\EmisionCertificadoPasantia
 */
class EmisionCertificadoPasantiaResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'               => $this->id,
            'codigo'           => $this->codigo,
            'tipo'             => $this->tipo->value,
            'titulo'           => $this->tipo->titulo(),
            'emitido_en'       => $this->emitido_en->toIso8601String(),
            'emitido_por'      => PasantiaResource::nombreDe($this->emitidoPor?->servidor) ?? $this->emitidoPor?->name,
            'firmante_nombre'  => $this->firmante_nombre,
            'firmante_cargo'   => $this->firmante_cargo,
            'horas'            => (float) ($this->datos['horas'] ?? 0),
            'url_verificacion' => $this->urlVerificacion(),
        ];
    }
}
