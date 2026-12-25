<?php

namespace App\Http\Resources\Expediente;

use App\Support\NombreDelServidor;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Una fila de «Por presentar» (docs/diseno-declaraciones-juramentadas.md, 4.5).
 *
 * @mixin \App\Services\Expediente\Declaraciones\DeclaracionPorPresentar
 */
class DeclaracionPorPresentarResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            // No existe todavía: la identifican su tipo y su vínculo.
            'id'               => $this->tipo->value.'-'.$this->vinculo->id,
            'servidor'         => [
                'id'     => $this->servidor->id,
                'nombre' => NombreDelServidor::de($this->servidor),
                'cedula' => $this->servidor->cedula,
            ],
            'tipo_declaracion' => $this->tipo->value,
            'contrato_id'      => $this->vinculo->id,
            'vinculo'          => $this->vinculo->tipo_nombramiento->etiqueta(),
            'cargo'            => $this->vinculo->puesto?->cargo?->nombre,
            // El ingreso, la salida o la última declaración.
            'fecha'            => $this->fecha->toDateString(),
            'limite'           => $this->limite->toDateString(),
            // Negativo si el plazo ya pasó.
            'dias_restantes'   => $this->diasRestantes(),
        ];
    }
}
