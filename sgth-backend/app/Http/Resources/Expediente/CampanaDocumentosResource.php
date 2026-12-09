<?php

namespace App\Http\Resources\Expediente;

use App\Enums\DocumentoDeIdentidad;
use App\Enums\RegimenLaboral;
use App\Models\Estructura\UnidadAdministrativa;
use App\Services\Expediente\DocumentosIdentidad\AvanceCampana;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Una campaña de documentos para Talento Humano
 * (docs/diseno-actualizacion-documentos-identidad.md, 7.2). En la lista trae
 * además su resumen: a cuántos alcanzó y cuántos ya entregaron todo.
 *
 * @mixin \App\Models\Expediente\CampanaDocumentos
 */
class CampanaDocumentosResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $estado = $this->resource->estado();

        return [
            'id'              => $this->id,
            'nombre'          => $this->nombre,
            'instrucciones'   => $this->instrucciones,
            'tipos_documento' => $this->documentos(),
            'alcance'         => [
                'unidades'  => $this->unidades(),
                'regimenes' => $this->regimenes(),
            ],
            'abre_el'         => $this->abre_el?->toDateString(),
            'cierra_el'       => $this->cierra_el?->toDateString(),
            'cerrada_en'      => $this->cerrada_en?->toIso8601String(),
            'estado'          => $estado,
            'estado_etiqueta' => $estado->etiqueta(),
            'creada_por'      => $this->whenLoaded('creadaPor', fn () => $this->creadaPor?->usuario_ti),
            'created_at'      => $this->created_at?->toIso8601String(),
            'resumen'         => $this->when(
                $request->routeIs('campanas-documentos.index'),
                fn () => $this->resumen(),
            ),
        ];
    }

    /**
     * Con `collect()->map()` y no `array_map`: así Scramble lee la forma de
     * cada elemento y el frontend no la recibe como `unknown[]`.
     *
     * @return list<array{valor: string, etiqueta: string}>
     */
    private function documentos(): array
    {
        return collect($this->resource->documentos())
            ->map(fn (DocumentoDeIdentidad $d) => ['valor' => (string) $d->value, 'etiqueta' => (string) $d->etiqueta()])
            ->values()
            ->all();
    }

    /** @return list<array{id: int, nombre: string}> */
    private function unidades(): array
    {
        $ids = $this->resource->unidadesElegidas();

        if ($ids === []) {
            return [];
        }

        return UnidadAdministrativa::whereIn('id', $ids)
            ->orderBy('nombre')
            ->orderBy('id')
            ->get(['id', 'nombre'])
            ->map(fn (UnidadAdministrativa $u) => ['id' => (int) $u->id, 'nombre' => (string) $u->nombre])
            ->all();
    }

    /** @return list<array{valor: string, etiqueta: string}> */
    private function regimenes(): array
    {
        return collect($this->resource->regimenesElegidos())
            ->map(fn (string $valor) => RegimenLaboral::tryFrom($valor))
            ->filter()
            ->map(fn (RegimenLaboral $r) => ['valor' => (string) $r->value, 'etiqueta' => (string) $r->etiqueta()])
            ->values()
            ->all();
    }

    /** @return array{alcanzados: int, completos: int}|null */
    private function resumen(): ?array
    {
        return app(AvanceCampana::class)->resumen($this->resource);
    }
}
