<?php

namespace App\Http\Resources\Expediente;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\Expediente\DocumentoServidor
 */
class DocumentoServidorResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'                => $this->id,
            'tipo_documento'    => $this->tipo_documento,
            'nombre_archivo'    => $this->nombre_archivo,
            'tamanio_bytes'     => $this->tamanio_bytes,
            'mime_type'         => $this->mime_type,
            'fecha_vencimiento' => $this->fecha_vencimiento?->format('Y-m-d'),
            'descripcion'       => $this->descripcion,
            'estado'            => $this->estado,
            // Una cédula o papeleta con otra más nueva en el expediente.
            'reemplazado'       => $this->resource->reemplazado,
            'subido_por'        => $this->whenLoaded('subidoPor', fn() => [
                'id'         => $this->subidoPor?->id,
                'usuario_ti' => $this->subidoPor?->usuario_ti,
            ]),
            // Sin `url_descarga`: el frontend descarga por su servicio, con la
            // sesión, y ese enlace no lo leía nadie.
            'created_at'        => $this->created_at?->format('Y-m-d H:i'),
        ];
    }
}
