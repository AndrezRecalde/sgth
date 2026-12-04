<?php

namespace App\Http\Resources\Pasantias;

use App\Enums\TipoDocumentoPasantia;
use App\Models\Pasantias\PasantiaDocumento;
use App\Services\Pasantias\PasantiaService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * La ficha de una pasantía: el estudiante, la práctica, el tutor, los
 * documentos y lo que conviene revisar (docs/diseno-pasantias.md, 6.4).
 *
 * @mixin \App\Models\Pasantias\Pasantia
 */
class PasantiaDetalleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $situacion = $this->situacionEn();
        $documentos = $this->documentos;
        $tiposSubidos = $documentos->map(fn (PasantiaDocumento $d) => $d->tipo)->all();

        return [
            'id'                           => $this->id,
            'pasante'                      => (new PasanteResource($this->pasante))->resolve($request),
            'modalidad'                    => $this->modalidad->value,
            'modalidad_etiqueta'           => $this->modalidad->etiqueta(),
            'es_pagada'                    => $this->modalidad->esPagada(),
            'institucion_educativa_id'     => $this->institucion_educativa_id,
            'institucion'                  => $this->institucion?->nombre,
            'institucion_siglas'           => $this->institucion?->siglas,
            'convenio_id'                  => $this->convenio_id,
            'convenio_numero'              => $this->convenio?->numero,
            'oficio_institucion_numero'    => $this->oficio_institucion_numero,
            'oficio_institucion_fecha'     => $this->oficio_institucion_fecha->toDateString(),
            'oficio_institucion_firmante'  => $this->oficio_institucion_firmante,
            'oficio_institucion_cargo'     => $this->oficio_institucion_cargo,
            'carrera'                      => $this->carrera,
            'nivel'                        => $this->nivel,
            'tutor_academico_nombre'       => $this->tutor_academico_nombre,
            'tutor_academico_correo'       => $this->tutor_academico_correo,
            'tutor_academico_telefono'     => $this->tutor_academico_telefono,
            'unidad_administrativa_id'     => $this->unidad_administrativa_id,
            'unidad'                       => $this->unidad?->nombre,
            'tutor_servidor_id'            => $this->tutor_servidor_id,
            'tutor'                        => PasantiaResource::nombreDe($this->tutor),
            // Sin quien lo designó, es el jefe que puso el sistema al registrar.
            'tutor_designado_en'           => $this->tutor_designado_en?->toIso8601String(),
            'oficio_aceptacion_quipux'     => $this->oficio_aceptacion_quipux,
            'fecha_inicio'                 => $this->fecha_inicio->toDateString(),
            'fecha_fin_prevista'           => $this->fecha_fin_prevista->toDateString(),
            'dias_jornada'                 => array_map('intval', $this->dias_jornada ?? []),
            'hora_entrada'                 => substr((string) $this->hora_entrada, 0, 5),
            'hora_salida'                  => substr((string) $this->hora_salida, 0, 5),
            'horas_diarias'                => $this->horasDiarias(),
            'horas_semanales'              => $this->horasSemanales(),
            'horas_requeridas'             => $this->horas_requeridas,
            'actividades_planificadas'     => $this->actividades_planificadas,
            'reconocimiento_mensual'       => $this->reconocimiento_mensual !== null ? (float) $this->reconocimiento_mensual : null,
            'certificacion_presupuestaria' => $this->certificacion_presupuestaria,
            'iess_entrada'                 => $this->iess_entrada?->toDateString(),
            'iess_salida'                  => $this->iess_salida?->toDateString(),
            'estado'                       => $this->estado->value,
            'situacion'                    => $situacion->value,
            'situacion_etiqueta'           => $situacion->etiqueta(),
            'fecha_fin_real'               => $this->fecha_fin_real?->toDateString(),
            'motivo_terminacion'           => $this->motivo_terminacion?->value,
            'motivo_terminacion_etiqueta'  => $this->motivo_terminacion?->etiqueta(),
            'detalle_terminacion'          => $this->detalle_terminacion,
            'cerrada_en'                   => $this->cerrada_en?->toIso8601String(),
            'cerrada_por'                  => $this->cerrada_por
                ? (PasantiaResource::nombreDe($this->cerradaPor?->servidor) ?? $this->cerradaPor?->name)
                : null,
            'motivo_anulacion'             => $this->motivo_anulacion,
            'anulada_en'                   => $this->anulada_en?->toIso8601String(),
            'documentos'                   => $documentos->map(fn (PasantiaDocumento $d) => [
                'id'          => $d->id,
                'tipo'        => $d->tipo->value,
                'tipo_etiqueta' => $d->tipo->etiqueta(),
                'nombre'      => $d->nombre,
                'observacion' => $d->observacion,
                'subido_en'   => $d->created_at?->toIso8601String(),
            ])->values()->all(),
            // Los que pide la lista de Talento Humano (D8) y todavía no se suben.
            'documentos_faltantes'         => array_values(array_map(
                fn (TipoDocumentoPasantia $t) => ['tipo' => $t->value, 'etiqueta' => $t->etiqueta()],
                array_filter(
                    TipoDocumentoPasantia::requeridos($this->modalidad),
                    fn (TipoDocumentoPasantia $t) => ! in_array($t, $tiposSubidos, true),
                ),
            )),
            'advertencias'                 => app(PasantiaService::class)->advertencias($this->resource),
        ];
    }
}
