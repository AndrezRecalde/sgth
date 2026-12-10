<?php

namespace App\Http\Resources\Autoservicio;

use App\Http\Resources\Expediente\EntregaDocumentoResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Lo que se le pide al servidor de un documento, como lo arma
 * PedidoDeDocumentos: la campaña —o, sin ella, por qué se le ofrece subir la
 * cédula (D2)—, en qué está y su última entrega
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
            'campana'                 => $this->campana ? [
                'id'            => (int) $this->campana->id,
                'nombre'        => (string) $this->campana->nombre,
                'instrucciones' => $this->campana->instrucciones,
                'cierra_el'     => $this->campana->cierra_el->toDateString(),
            ] : null,
            // La cédula sin campaña (D2): por qué se le ofrece.
            'fuera_de_campana'        => $this->fueraDeCampana ? [
                'motivo'    => $this->fueraDeCampana,
                'mensaje'   => $this->fueraDeCampana->mensaje(),
                'caduca_el' => $this->caducaEl?->toDateString(),
            ] : null,
            'estado'                  => $this->estado,
            'estado_etiqueta'         => $this->estado->etiqueta(),
            'puede_entregar'          => $this->estado->admiteEntrega(),
            'entrega'                 => $this->entrega ? new EntregaDocumentoResource($this->entrega) : null,
        ];
    }
}
