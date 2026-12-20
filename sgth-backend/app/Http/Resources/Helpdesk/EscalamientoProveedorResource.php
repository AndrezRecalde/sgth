<?php

namespace App\Http\Resources\Helpdesk;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Una vez que el ticket fue al proveedor (docs/diseno-mantenimientos-y-proveedor-tic.md,
 * §4.5): el contrato, el requerimiento, quién lo escaló, lo recibió o lo
 * devolvió, y el veredicto. Solo lo reciben quienes leen las notas internas:
 * el Portal muestra la etapa, sin nombres (lo filtra `TicketResource::para`).
 *
 * @mixin \App\Models\Helpdesk\EscalamientoProveedor
 */
class EscalamientoProveedorResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $persona = fn (string $relacion) => $this->whenLoaded($relacion, fn () => $this->{$relacion}?->nombre_completo);
        $contrato = $this->contrato;
        $admin = $contrato?->administrador;

        return [
            'id'                    => $this->id,
            'numero'                => $this->numero,
            'abierto'               => $this->abierto(),
            'contrato'              => $contrato ? [
                'id'                     => $contrato->id,
                'proceso'                => $contrato->proceso,
                'tipo_contrato'          => $contrato->tipo_contrato?->value,
                'tipo_contrato_etiqueta' => $contrato->tipo_contrato?->etiqueta(),
                'proveedor'              => $contrato->proveedor,
                'fecha_fin'              => $contrato->fecha_fin?->toDateString(),
                // El de hoy: si el contrato cambia de administrador, el ticket pasa al nuevo.
                'administrador'          => $admin ? trim("{$admin->apellido} {$admin->nombre}") : null,
            ] : null,
            'diagnostico'           => $this->diagnostico,
            'escalado_por'          => $persona('escaladoPor'),
            'escalado_en'           => $this->escalado_en,
            'recibido_por'          => $persona('recibidoPor'),
            'recibido_en'           => $this->recibido_en,
            'devuelto_por'          => $persona('devueltoPor'),
            'devuelto_en'           => $this->devuelto_en,
            'motivo_devolucion'     => $this->motivo_devolucion,
            'documento_generado_en' => $this->documento_generado_en,
            // El requerimiento se imprime desde que el administrador lo recibe (§4.7).
            'puede_imprimir_requerimiento' => $this->recibido_en !== null && $this->relationLoaded('ticket')
                && (bool) $request->user()?->can('imprimirRequerimiento', [$this->ticket, $this->resource]),
            'veredicto'             => $this->veredicto?->value,
            'veredicto_etiqueta'    => $this->veredicto?->etiqueta(),
            'resolucion_proveedor'  => $this->resolucion_proveedor,
            'atendido_en'           => $this->atendido_en?->toDateString(),
            'tecnico_proveedor'     => $this->tecnico_proveedor,
            'informe'               => $this->informe_ruta ? ['nombre' => $this->informe_nombre] : null,
            'veredicto_por'         => $persona('veredictoPor'),
            'veredicto_en'          => $this->veredicto_en,
            'mantenimiento_id'      => $this->mantenimiento_id,
        ];
    }
}
