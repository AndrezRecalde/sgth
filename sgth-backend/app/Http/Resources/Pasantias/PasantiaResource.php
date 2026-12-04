<?php

namespace App\Http\Resources\Pasantias;

use App\Models\Expediente\Servidor;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Una pasantía en el listado, con su situación de hoy
 * (docs/diseno-pasantias.md, 6.3 y 6.10).
 *
 * @mixin \App\Models\Pasantias\Pasantia
 */
class PasantiaResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $situacion = $this->situacionEn();

        return [
            'id'                  => $this->id,
            'pasante'             => [
                'id'               => $this->pasante->id,
                'numero_documento' => $this->pasante->numero_documento,
                'nombre_completo'  => $this->pasante->nombreCompleto(),
            ],
            'modalidad'           => $this->modalidad->value,
            'modalidad_etiqueta'  => $this->modalidad->etiqueta(),
            'institucion'         => $this->institucion?->nombre,
            'institucion_siglas'  => $this->institucion?->siglas,
            'carrera'             => $this->carrera,
            'unidad'              => $this->unidad?->nombre,
            'tutor'               => self::nombreDe($this->tutor),
            'fecha_inicio'        => $this->fecha_inicio->toDateString(),
            'fecha_fin_prevista'  => $this->fecha_fin_prevista->toDateString(),
            'estado'              => $this->estado->value,
            'situacion'           => $situacion->value,
            'situacion_etiqueta'  => $situacion->etiqueta(),
        ];
    }

    /** Solo el nombre: la pasantía no abre el expediente de nadie. */
    public static function nombreDe(?Servidor $servidor): ?string
    {
        if (! $servidor) {
            return null;
        }

        return trim(implode(' ', array_filter([
            $servidor->apellido, $servidor->segundo_apellido, $servidor->nombre, $servidor->segundo_nombre,
        ])));
    }
}
