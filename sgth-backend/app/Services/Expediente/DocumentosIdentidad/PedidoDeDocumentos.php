<?php

namespace App\Services\Expediente\DocumentosIdentidad;

use App\Enums\DocumentoDeIdentidad;
use App\Enums\EstadoEntregaDocumento;
use App\Enums\EstadoPedidoDocumento;
use App\Enums\MotivoCedulaFueraDeCampana;
use App\Models\Expediente\CampanaDocumentos;
use App\Models\Expediente\DocumentoServidor;
use App\Models\Expediente\EntregaDocumento;
use App\Models\Expediente\Servidor;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Qué se le pide hoy a un servidor
 * (docs/diseno-actualizacion-documentos-identidad.md, 9.2). Lo usan la
 * pestaña del Portal, el aviso de la portada y la regla 2: sin un pedido
 * abierto, no se entrega.
 *
 * Un pedido por documento:
 *
 * - **De una campaña.** Si dos campañas abiertas le piden lo mismo —solo pasa
 *   con quien cambió de unidad entre una y otra—, manda la que cierra más
 *   tarde, y una entrega cumple las dos.
 * - **La cédula fuera de campaña (D2).** Si ninguna campaña se la pide, puede
 *   subirla cuando la de su expediente falta, no tiene fecha de caducidad,
 *   caducó o caduca en los próximos 60 días. La papeleta, solo con campaña.
 */
final class PedidoDeDocumentos
{
    /** Cuánto antes de caducar se ofrece actualizarla (D2). */
    public const DIAS_ANTES_DE_CADUCAR = 60;

    public function __construct(private readonly AlcanceCampana $alcance) {}

    /** @return list<PedidoDocumento> */
    public function para(Servidor $servidor): array
    {
        $campanas = $this->campanasQueLoAlcanzan($servidor);

        return array_values(array_filter(array_map(
            fn (DocumentoDeIdentidad $documento) => $this->resolver($servidor, $documento, $campanas),
            DocumentoDeIdentidad::cases(),
        )));
    }

    /** El pedido de un documento, o null si no hay ninguno abierto. */
    public function de(Servidor $servidor, DocumentoDeIdentidad $documento): ?PedidoDocumento
    {
        return $this->resolver($servidor, $documento, $this->campanasQueLoAlcanzan($servidor));
    }

    /** @param Collection<int, CampanaDocumentos> $campanas */
    private function resolver(Servidor $servidor, DocumentoDeIdentidad $documento, Collection $campanas): ?PedidoDocumento
    {
        $campana = $campanas->first(fn (CampanaDocumentos $c) => $c->pide($documento));

        if ($campana) {
            return $this->deCampana($servidor, $documento, $campana);
        }

        return $documento === DocumentoDeIdentidad::CEDULA ? $this->cedulaFueraDeCampana($servidor) : null;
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
    private function deCampana(Servidor $servidor, DocumentoDeIdentidad $documento, CampanaDocumentos $campana): PedidoDocumento
    {
        $desde = $campana->abre_el->copy()->startOfDay();

        $enElExpediente = DocumentoServidor::where('servidor_id', $servidor->id)
            ->where('tipo_documento', $documento->value)
            ->where('created_at', '>=', $desde)
            ->exists();

        $porValidar = $this->porValidar($servidor, $documento);
        $ultima = $porValidar ?? $this->ultimaDesde($servidor, $documento, $desde);

        $estado = match (true) {
            $enElExpediente                                        => EstadoPedidoDocumento::ENTREGADO,
            $porValidar !== null                                   => EstadoPedidoDocumento::POR_VALIDAR,
            $ultima?->estado === EstadoEntregaDocumento::RECHAZADA => EstadoPedidoDocumento::RECHAZADO,
            default                                                => EstadoPedidoDocumento::PENDIENTE,
        };

        return new PedidoDocumento($documento, $campana, $estado, $ultima);
    }

    /**
     * La cédula sin campaña (D2), o null si la de su expediente está al día.
     *
     * Si la actualizó cuando ya le faltaban menos de 60 días, no se le vuelve a
     * ofrecer: es la que tiene, y caduca cuando caduca.
     */
    private function cedulaFueraDeCampana(Servidor $servidor): ?PedidoDocumento
    {
        $documento = DocumentoDeIdentidad::CEDULA;
        $vigente = DocumentoServidor::where('servidor_id', $servidor->id)
            ->where('tipo_documento', $documento->value)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->first();

        $hoy = today();
        $caduca = $vigente?->fecha_vencimiento;
        $avisoDesde = $caduca?->copy()->subDays(self::DIAS_ANTES_DE_CADUCAR);

        $motivo = match (true) {
            $vigente === null => MotivoCedulaFueraDeCampana::FALTA,
            $caduca === null  => MotivoCedulaFueraDeCampana::SIN_FECHA,
            $caduca->lt($hoy) => MotivoCedulaFueraDeCampana::CADUCADA,
            $avisoDesde->lte($hoy) && $vigente->created_at->lt($avisoDesde) => MotivoCedulaFueraDeCampana::POR_CADUCAR,
            default           => null,
        };

        if (! $motivo) {
            return null;
        }

        // Cuenta lo que entregó después de la cédula que tiene el expediente.
        $porValidar = $this->porValidar($servidor, $documento);
        $ultima = $porValidar ?? $this->ultimaDesde($servidor, $documento, $vigente?->created_at);

        $estado = match (true) {
            $porValidar !== null                                   => EstadoPedidoDocumento::POR_VALIDAR,
            $ultima?->estado === EstadoEntregaDocumento::RECHAZADA => EstadoPedidoDocumento::RECHAZADO,
            default                                                => EstadoPedidoDocumento::PENDIENTE,
        };

        return new PedidoDocumento($documento, null, $estado, $ultima, $motivo, $caduca);
    }

    /** La que espera a Talento Humano, venga de donde venga. */
    private function porValidar(Servidor $servidor, DocumentoDeIdentidad $documento): ?EntregaDocumento
    {
        return EntregaDocumento::where('servidor_id', $servidor->id)
            ->where('tipo_documento', $documento->value)
            ->where('estado', EstadoEntregaDocumento::POR_VALIDAR)
            ->first();
    }

    private function ultimaDesde(Servidor $servidor, DocumentoDeIdentidad $documento, ?Carbon $desde): ?EntregaDocumento
    {
        return EntregaDocumento::where('servidor_id', $servidor->id)
            ->where('tipo_documento', $documento->value)
            ->where('estado', '!=', EstadoEntregaDocumento::RETIRADA)
            ->when($desde, fn ($q) => $q->where('created_at', '>=', $desde))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->first();
    }
}
