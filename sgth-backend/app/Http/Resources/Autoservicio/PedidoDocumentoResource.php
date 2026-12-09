<?php

namespace App\Http\Resources\Autoservicio;

use App\Http\Resources\Expediente\EntregaDocumentoResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Lo que Talento Humano le pide al servidor de un documento, como lo arma
 * PedidoDeDocumentos: la campaña, en qué está y su última entrega
 * (docs/diseno-actualizacion-documentos-identidad.md, 6.2).
 *
 * @mixin \App\Services\Expediente\DocumentosIdentidad\PedidoDocumento
 */
class PedidoDocumentoResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'tipo_documento'          => $this->documento,
            'tipo_documento_etiqueta' => $this->documento->etiqueta(),
            'campana'                 => [
                'id'            => (int) $this->campana->id,
                'nombre'        => (string) $this->campana->nombre,
                'instrucciones' => $this->campana->instrucciones,
                'cierra_el'     => $this->campana->cierra_el->toDateString(),
            ],
            'estado'                  => $this->estado,
            'estado_etiqueta'         => $this->estado->etiqueta(),
            'puede_entregar'          => $this->estado->admiteEntrega(),
            'entrega'                 => $this->entrega ? new EntregaDocumentoResource($this->entrega) : null,
        ];
    }
}
