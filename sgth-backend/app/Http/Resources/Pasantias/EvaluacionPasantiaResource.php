<?php

namespace App\Http\Resources\Pasantias;

use App\Models\Pasantias\EvaluacionPasantia;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * La evaluación final del tutor, con cada criterio y su nota.
 *
 * @mixin \App\Models\Pasantias\EvaluacionPasantia
 */
class EvaluacionPasantiaResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'criterios'          => array_map(fn (string $clave, string $etiqueta) => [
                'clave'    => $clave,
                'etiqueta' => $etiqueta,
                'valor'    => (int) ($this->criterios[$clave] ?? 0),
            ], array_keys(EvaluacionPasantia::CRITERIOS), EvaluacionPasantia::CRITERIOS),
            'puntaje'            => (float) $this->puntaje,
            'resultado'          => $this->resultado->value,
            'resultado_etiqueta' => $this->resultado->etiqueta(),
            'fortalezas'         => $this->fortalezas,
            'por_mejorar'        => $this->por_mejorar,
            'evaluador'          => PasantiaResource::nombreDe($this->evaluador),
            'evaluado_en'        => $this->updated_at?->toIso8601String(),
        ];
    }
}
