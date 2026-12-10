<?php

namespace App\Services\Expediente\DocumentosIdentidad;

use App\Enums\DocumentoDeIdentidad;
use App\Enums\EstadoPedidoDocumento;
use App\Enums\MotivoCedulaFueraDeCampana;
use App\Models\Expediente\CampanaDocumentos;
use App\Models\Expediente\EntregaDocumento;
use Illuminate\Support\Carbon;

/**
 * Lo que se le pide a un servidor de un documento, y en qué está
 * (docs/diseno-actualizacion-documentos-identidad.md, 6.2). Lo arma
 * PedidoDeDocumentos; no se guarda.
 *
 * Viene de una campaña, o es la cédula fuera de campaña (D2): entonces no
 * tiene campaña y dice por qué se ofrece.
 *
 * Un objeto y no un arreglo para que PedidoDocumentoResource lo declare con
 * `@mixin` y Scramble lea sus tipos.
 */
final readonly class PedidoDocumento
{
    public function __construct(
        public DocumentoDeIdentidad $documento,
        public ?CampanaDocumentos $campana,
        public EstadoPedidoDocumento $estado,
        /** La que espera a Talento Humano o la última que cuenta para este pedido. */
        public ?EntregaDocumento $entrega,
        /** Solo sin campaña: por qué puede subir su cédula. */
        public ?MotivoCedulaFueraDeCampana $fueraDeCampana = null,
        /** Solo sin campaña: cuándo caduca la cédula de su expediente, si se sabe. */
        public ?Carbon $caducaEl = null,
    ) {}
}
