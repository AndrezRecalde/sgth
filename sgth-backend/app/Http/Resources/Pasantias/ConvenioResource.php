<?php

namespace App\Http\Resources\Pasantias;

use App\Enums\ModalidadPasantia;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Un convenio con una institución educativa, con su situación de hoy. La ruta
 * del PDF no sale: se descarga por su endpoint.
 *
 * @mixin \App\Models\Pasantias\ConvenioInstitucionEducativa
 */
class ConvenioResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $situacion = $this->situacionEn();
        $administrador = $this->administrador;

        return [
            'id'                        => $this->id,
            'institucion_educativa_id'  => $this->institucion_educativa_id,
            'institucion'               => $this->institucion?->nombre,
            'institucion_siglas'        => $this->institucion?->siglas,
            'numero'                    => $this->numero,
            'objeto'                    => $this->objeto,
            'modalidades'               => array_map(fn (ModalidadPasantia $m) => [
                'modalidad' => $m->value,
                'etiqueta'  => $m->etiqueta(),
            ], $this->modalidadesCubiertas()),
            'fecha_suscripcion'         => $this->fecha_suscripcion?->toDateString(),
            'vigente_desde'             => $this->vigente_desde->toDateString(),
            'vigente_hasta'             => $this->vigente_hasta?->toDateString(),
            'administrador_servidor_id' => $this->administrador_servidor_id,
            // Solo el nombre: el convenio no abre el expediente de nadie.
            'administrador'             => $administrador
                ? trim(implode(' ', array_filter([
                    $administrador->apellido, $administrador->segundo_apellido,
                    $administrador->nombre, $administrador->segundo_nombre,
                ])))
                : null,
            'observacion'               => $this->observacion,
            'tiene_documento'           => filled($this->documento_ruta),
            'documento_nombre'          => $this->documento_nombre,
            'situacion'                 => $situacion->value,
            'situacion_etiqueta'        => $situacion->etiqueta(),
            'rige'                      => $situacion->rige(),
            // Con terminación, aunque sea futura, ya no se corrige ni se vuelve a
            // terminar; la situación dice «vigente» hasta ese día (revisión del #758).
            'terminado'                 => $this->estaTerminado(),
            'terminado_en'              => $this->terminado_en?->toDateString(),
            'motivo_terminacion'        => $this->motivo_terminacion,
        ];
    }
}
