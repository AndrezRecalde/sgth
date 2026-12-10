<?php

namespace App\Http\Resources\Expediente;

use App\Enums\EstadoEntregaDocumento;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Una cédula o papeleta que el servidor entregó desde el Portal: qué es, para
 * qué campaña y en qué quedó. La ven el servidor —las suyas— y Talento
 * Humano, que en la bandeja recibe además los datos de la ficha con que la
 * compara y lo que midió la guía de captura
 * (docs/diseno-actualizacion-documentos-identidad.md, 7.3). Los archivos no
 * salen: se piden por su endpoint.
 *
 * @mixin \App\Models\Expediente\EntregaDocumento
 */
class EntregaDocumentoResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $enLaBandeja = $request->routeIs('documentos-por-validar.*');

        return [
            'id'                        => $this->id,
            'tipo_documento'            => $this->tipo_documento,
            'tipo_documento_etiqueta'   => $this->tipo_documento->etiqueta(),
            'estado'                    => $this->estado,
            'estado_etiqueta'           => $this->estado->etiqueta(),
            'campana'                   => $this->whenLoaded('campana', fn () => $this->campana ? [
                'id'        => $this->campana->id,
                'nombre'    => $this->campana->nombre,
                'cierra_el' => $this->campana->cierra_el?->toDateString(),
            ] : null),
            'servidor'                  => $this->whenLoaded('servidor', fn () => [
                'id'               => $this->servidor->id,
                'cedula'           => $this->servidor->cedula,
                'nombre'           => $this->servidor->nombre,
                'segundo_nombre'   => $this->servidor->segundo_nombre,
                'apellido'         => $this->servidor->apellido,
                'segundo_apellido' => $this->servidor->segundo_apellido,
                'unidad'           => $this->servidor->unidadAdministrativa?->nombre,
            ]),
            // Lo de la ficha con que se compara al revisar (diseño, 4.5).
            'ficha'                     => $this->when($enLaBandeja && $this->resource->relationLoaded('servidor'), fn () => [
                'estado_civil'             => $this->servidor->estado_civil,
                'numero_papeleta_votacion' => $this->servidor->numero_papeleta_votacion,
            ]),

            'archivo_nombre'            => $this->archivo_nombre,
            'archivo_mime'              => $this->archivo_mime,
            'es_pdf'                    => $this->resource->esPdf(),
            'tiene_reverso'             => $this->reverso_ruta !== null,
            'reverso_mime'              => $this->reverso_mime,
            'archivos_disponibles'      => $this->archivos_borrados_en === null,

            'fecha_vencimiento'         => $this->fecha_vencimiento?->toDateString(),
            'tipo_certificado'          => $this->tipo_certificado,
            'tipo_certificado_etiqueta' => $this->tipo_certificado?->etiqueta(),
            'numero_documento'          => $this->numero_documento,

            // La guía advirtió que una foto parecía borrosa y el servidor la
            // envió igual (regla 13).
            'advertida_por_nitidez'     => $this->resource->advertidaPorNitidez(),
            'medidas_captura'           => $this->when($enLaBandeja, fn () => $this->medidas_captura),

            'motivo_rechazo'            => $this->motivo_rechazo,
            'documento_servidor_id'     => $this->documento_servidor_id,
            'resuelto_en'               => $this->resuelto_en?->toIso8601String(),
            'created_at'                => $this->created_at?->toIso8601String(),
            'puede_retirar'             => (bool) ($this->estado === EstadoEntregaDocumento::POR_VALIDAR
                && $request->user()?->servidor_id === $this->servidor_id),
        ];
    }
}
