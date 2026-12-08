<?php

namespace App\Http\Resources\Pasantias;

use App\Services\Pasantias\AsistenciaPasantia;
use App\Services\Pasantias\EvaluacionPasantiaService;
use App\Services\Pasantias\ReglasPasantia;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Una pasantía como la ven el tutor en «Mis pasantes» y el jefe en «Mi
 * equipo» (docs/diseno-pasantias.md, 6.5 y 6.12): lo de la práctica y el
 * avance, sin los datos personales del estudiante —discapacidad, etnia,
 * contacto—, que son de Talento Humano.
 *
 * @mixin \App\Models\Pasantias\Pasantia
 */
class PasantiaPortalResource extends JsonResource
{
    /** Con el detalle: las actividades planificadas y el tutor académico. */
    public bool $conDetalle = false;

    /**
     * El cálculo de la asistencia que comparten las filas de una lista: lee
     * los feriados una vez. Con uno nuevo por fila, se leían una vez por
     * estudiante (segunda revisión del #764).
     */
    private ?AsistenciaPasantia $asistencia = null;

    public function conDetalle(): static
    {
        $this->conDetalle = true;

        return $this;
    }

    public function usando(AsistenciaPasantia $asistencia): static
    {
        $this->asistencia = $asistencia;

        return $this;
    }

    public function toArray(Request $request): array
    {
        $situacion = $this->situacionEn();

        return [
            'id'                 => $this->id,
            'estudiante'         => $this->pasante->nombreCompleto(),
            'modalidad_etiqueta' => $this->modalidad->etiqueta(),
            'institucion'        => $this->institucion?->siglas ?? $this->institucion?->nombre,
            'carrera'            => $this->carrera,
            'unidad'             => $this->unidad?->nombre,
            'tutor_servidor_id'  => $this->tutor_servidor_id,
            'tutor'              => PasantiaResource::nombreDe($this->tutor),
            // Dejó la institución: ya no entra, y en «Mi equipo» se pide otro
            // (segunda revisión del #764).
            'tutor_sin_vinculo'  => ReglasPasantia::tutorSinVinculo($this->resource),
            'fecha_inicio'       => $this->fecha_inicio->toDateString(),
            'fecha_fin_prevista' => $this->fecha_fin_prevista->toDateString(),
            // El día que se fue, si terminó antes: el tutor confirma hasta ahí.
            'fecha_fin_real'     => $this->fecha_fin_real?->toDateString(),
            'dias_jornada'       => array_map('intval', $this->dias_jornada ?? []),
            'hora_entrada'       => substr((string) $this->hora_entrada, 0, 5),
            'hora_salida'        => substr((string) $this->hora_salida, 0, 5),
            'situacion'          => $situacion->value,
            'situacion_etiqueta' => $situacion->etiqueta(),
            'avance'             => ($this->asistencia ?? app(AsistenciaPasantia::class))->resumen($this->resource),
            // Desde 10 días antes del fin, hasta que el tutor la registre (diseño, 6.11).
            'evaluacion_pendiente' => app(EvaluacionPasantiaService::class)->habilitada($this->resource)
                && ! ($this->relationLoaded('evaluacion') ? $this->evaluacion : $this->evaluacion()->exists()),
            $this->mergeWhen($this->conDetalle, fn () => [
                'actividades_planificadas' => $this->actividades_planificadas,
                'nivel'                    => $this->nivel,
                'tutor_academico_nombre'   => $this->tutor_academico_nombre,
                'tutor_academico_correo'   => $this->tutor_academico_correo,
                'tutor_academico_telefono' => $this->tutor_academico_telefono,
            ]),
        ];
    }
}
