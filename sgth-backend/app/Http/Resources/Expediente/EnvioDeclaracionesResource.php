<?php

namespace App\Http\Resources\Expediente;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Expediente\EnvioDeclaraciones */
class EnvioDeclaracionesResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'             => $this->id,
            'desde'          => $this->desde->toDateString(),
            'hasta'          => $this->hasta->toDateString(),
            'filas'          => $this->filas,
            'nombre_archivo' => $this->nombreArchivo(),
            'generado_en'    => $this->created_at->toIso8601String(),
            // Solo el nombre: el usuario entero lleva su ficha detrás.
            'generado_por'   => $this->generadoPor?->nombre_completo,
            'subido_en'      => $this->subido_en?->toDateString(),
            'subido_por'     => $this->subidoPor?->nombre_completo,
            'nota'           => $this->nota,
        ];
    }
}
