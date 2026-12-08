<?php

namespace App\Http\Resources\Pasantias;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Un estudiante, con todo lo que se le registra (docs/diseno-pasantias.md,
 * 6.4). Solo lo ve Talento Humano y el auditor.
 *
 * @mixin \App\Models\Pasantias\Pasante
 */
class PasanteResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'                             => $this->id,
            'tipo_documento'                 => $this->tipo_documento,
            'numero_documento'               => $this->numero_documento,
            'nombres'                        => $this->nombres,
            'apellidos'                      => $this->apellidos,
            'nombre_completo'                => $this->nombreCompleto(),
            'genero'                         => $this->genero,
            'fecha_nacimiento'               => $this->fecha_nacimiento->toDateString(),
            'correo'                         => $this->correo,
            'telefono'                       => $this->telefono,
            'contacto_emergencia_nombre'     => $this->contacto_emergencia_nombre,
            'contacto_emergencia_parentesco' => $this->contacto_emergencia_parentesco,
            'contacto_emergencia_telefono'   => $this->contacto_emergencia_telefono,
            'tiene_discapacidad'             => $this->tiene_discapacidad,
            'tipo_discapacidad'              => $this->tipo_discapacidad?->value,
            'tipo_discapacidad_etiqueta'     => $this->tipo_discapacidad?->etiqueta(),
            'porcentaje_discapacidad'        => $this->porcentaje_discapacidad,
            'autoidentificacion_etnica'      => $this->autoidentificacion_etnica?->value,
            'autoidentificacion_etnica_etiqueta' => $this->autoidentificacion_etnica?->etiqueta(),
            'representante_nombre'           => $this->representante_nombre,
            'representante_documento'        => $this->representante_documento,
            'representante_parentesco'       => $this->representante_parentesco,
            'representante_telefono'         => $this->representante_telefono,
            // Desde ese día se mide si lleva representante: los datos sirven
            // para todas sus pasantías (revisión del #761).
            'primer_inicio'                  => $this->primerInicio(),
        ];
    }
}
