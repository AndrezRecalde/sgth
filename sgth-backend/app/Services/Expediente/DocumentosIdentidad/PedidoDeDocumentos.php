<?php

namespace App\Services\Expediente\DocumentosIdentidad;

use App\Enums\DocumentoDeIdentidad;
use App\Enums\EstadoEntregaDocumento;
use App\Enums\EstadoPedidoDocumento;
use App\Models\Expediente\CampanaDocumentos;
use App\Models\Expediente\DocumentoServidor;
use App\Models\Expediente\EntregaDocumento;
use App\Models\Expediente\Servidor;
use Illuminate\Support\Collection;

/**
 * Qué le pide hoy Talento Humano a un servidor
 * (docs/diseno-actualizacion-documentos-identidad.md, 9.2). Lo usan la
 * pestaña del Portal, el aviso de la portada y la regla 2: sin un pedido
 * abierto, no se entrega.
 *
 * Un pedido por documento. Si dos campañas abiertas le piden lo mismo —solo
 * pasa con quien cambió de unidad entre una y otra—, manda la que cierra más
 * tarde, y una entrega cumple las dos.
 *
 * La cédula fuera de campaña (D2) llega con el PR 6.
 */
final class PedidoDeDocumentos
{
    public function __construct(private readonly AlcanceCampana $alcance) {}

    /** @return list<PedidoDocumento> */
    public function para(Servidor $servidor): array
    {
        $campanas = $this->campanasQueLoAlcanzan($servidor);
        $pedidos = [];

        foreach (DocumentoDeIdentidad::cases() as $documento) {
            $campana = $campanas->first(fn (CampanaDocumentos $c) => $c->pide($documento));

            if ($campana) {
                $pedidos[] = $this->pedido($servidor, $documento, $campana);
            }
        }

        return $pedidos;
    }

    /** El pedido de un documento, o null si no hay ninguno abierto. */
    public function de(Servidor $servidor, DocumentoDeIdentidad $documento): ?PedidoDocumento
    {
        $campana = $this->campanasQueLoAlcanzan($servidor)
            ->first(fn (CampanaDocumentos $c) => $c->pide($documento));

        return $campana ? $this->pedido($servidor, $documento, $campana) : null;
    }

    /** @return Collection<int, CampanaDocumentos> */
    private function campanasQueLoAlcanzan(Servidor $servidor): Collection
    {
        return CampanaDocumentos::abiertas()
            ->orderByDesc('cierra_el')
            ->orderByDesc('id')
            ->get()
            ->each(fn (CampanaDocumentos $c) => $this->alcance->fijar($c))
            ->filter(fn (CampanaDocumentos $c) => $this->alcance->alcanza($c, $servidor))
            ->values()
            ->toBase();
    }

    /** En qué está: entregado, por validar, rechazado o pendiente. */
    private function pedido(Servidor $servidor, DocumentoDeIdentidad $documento, CampanaDocumentos $campana): PedidoDocumento
    {
        $desde = $campana->abre_el->copy()->startOfDay();

        $enElExpediente = DocumentoServidor::where('servidor_id', $servidor->id)
            ->where('tipo_documento', $documento->value)
            ->where('created_at', '>=', $desde)
            ->exists();

        // La que espera a Talento Humano, venga de la campaña que venga.
        $porValidar = EntregaDocumento::where('servidor_id', $servidor->id)
            ->where('tipo_documento', $documento->value)
            ->where('estado', EstadoEntregaDocumento::POR_VALIDAR)
            ->first();

        $ultima = $porValidar ?? EntregaDocumento::where('servidor_id', $servidor->id)
            ->where('tipo_documento', $documento->value)
            ->where('estado', '!=', EstadoEntregaDocumento::RETIRADA)
            ->where('created_at', '>=', $desde)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->first();

        $estado = match (true) {
            $enElExpediente                                      => EstadoPedidoDocumento::ENTREGADO,
            $porValidar !== null                                 => EstadoPedidoDocumento::POR_VALIDAR,
            $ultima?->estado === EstadoEntregaDocumento::RECHAZADA => EstadoPedidoDocumento::RECHAZADO,
            default                                              => EstadoPedidoDocumento::PENDIENTE,
        };

        return new PedidoDocumento($documento, $campana, $estado, $ultima);
    }
}
