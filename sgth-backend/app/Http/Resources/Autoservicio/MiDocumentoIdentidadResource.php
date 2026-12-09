<?php

namespace App\Http\Resources\Autoservicio;

use App\Enums\DocumentoDeIdentidad;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * La cédula o la papeleta vigente en el expediente del servidor, para
 * mostrarla y descargarla desde «Mi perfil»
 * (docs/diseno-actualizacion-documentos-identidad.md, 6.2). Sin quién la
 * subió ni la ruta.
 *
 * @mixin \App\Models\Expediente\DocumentoServidor
 */
class MiDocumentoIdentidadResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $documento = DocumentoDeIdentidad::from($this->tipo_documento);

        return [
            'id'                      => $this->id,
            'tipo_documento'          => $documento,
            'tipo_documento_etiqueta' => $documento->etiqueta(),
            'nombre_archivo'          => $this->nombre_archivo,
            'fecha_vencimiento'       => $this->fecha_vencimiento?->toDateString(),
            'created_at'              => $this->created_at?->toIso8601String(),
        ];
    }
}
