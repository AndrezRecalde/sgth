<?php

namespace App\Services\Expediente\DocumentosIdentidad;

use App\Enums\DocumentoDeIdentidad;
use App\Enums\EstadoPedidoDocumento;
use App\Models\Expediente\CampanaDocumentos;
use App\Models\Expediente\EntregaDocumento;

/**
 * Lo que una campaña le pide a un servidor de un documento, y en qué está
 * (docs/diseno-actualizacion-documentos-identidad.md, 6.2). Lo arma
 * PedidoDeDocumentos; no se guarda.
 *
 * Un objeto y no un arreglo para que PedidoDocumentoResource lo declare con
 * `@mixin` y Scramble lea sus tipos.
 */
final readonly class PedidoDocumento
{
    public function __construct(
        public DocumentoDeIdentidad $documento,
        public CampanaDocumentos $campana,
        public EstadoPedidoDocumento $estado,
        /** La que espera a Talento Humano o la última desde que abrió la campaña. */
        public ?EntregaDocumento $entrega,
    ) {}
}
