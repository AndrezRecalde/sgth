<?php

namespace App\Http\Controllers\Pasantias;

use App\Http\Controllers\Controller;
use App\Http\Requests\Pasantias\GuardarEvaluacionRequest;
use App\Http\Resources\Pasantias\EvaluacionPasantiaResource;
use App\Http\Responses\ApiResponse;
use App\Models\Pasantias\EvaluacionPasantia;
use App\Models\Pasantias\Pasantia;
use App\Services\Pasantias\EvaluacionPasantiaService;
use App\Services\Pasantias\InformeFinalPasantiaPdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * La evaluación final del tutor y su informe impreso
 * (docs/diseno-pasantias.md, 6.6). La ven Talento Humano, el tutor y el jefe;
 * la registra el tutor o Talento Humano (`PasantiaPolicy`).
 */
class EvaluacionPasantiaController extends Controller
{
    public function __construct(private EvaluacionPasantiaService $evaluaciones)
    {
    }

    public function show(Request $request, Pasantia $pasantia): JsonResponse
    {
        $this->authorize('verAsistencia', $pasantia);

        return ApiResponse::ok($this->datos($pasantia, $request), 'Evaluación final.');
    }

    public function guardar(GuardarEvaluacionRequest $request, Pasantia $pasantia): JsonResponse
    {
        $this->authorize('evaluar', $pasantia);
        $this->evaluaciones->guardar($pasantia, $request->validated(), $request->user());

        return ApiResponse::ok($this->datos($pasantia->fresh(), $request), 'Evaluación guardada.');
    }

    /** El «Informe final de la práctica», para la firma del tutor y del jefe. */
    public function informe(Pasantia $pasantia, InformeFinalPasantiaPdf $informe): mixed
    {
        $this->authorize('verAsistencia', $pasantia);

        if (! $pasantia->evaluacion) {
            return ApiResponse::error('Todavía no hay evaluación: el informe sale de ella.', null, 404);
        }

        return $informe->descargar($pasantia);
    }

    /** @return array{evaluacion: ?array<string, mixed>, criterios: list<array{clave: string, etiqueta: string}>, abre_el: string, habilitada: bool, editable: bool} */
    private function datos(Pasantia $pasantia, Request $request): array
    {
        $pasantia->loadMissing('evaluacion.evaluador:id,nombre,segundo_nombre,apellido,segundo_apellido');
        $habilitada = $this->evaluaciones->habilitada($pasantia);

        return [
            'evaluacion' => $pasantia->evaluacion ? (new EvaluacionPasantiaResource($pasantia->evaluacion))->resolve($request) : null,
            'criterios'  => array_map(
                fn (string $clave, string $etiqueta) => ['clave' => $clave, 'etiqueta' => $etiqueta],
                array_keys(EvaluacionPasantia::CRITERIOS), EvaluacionPasantia::CRITERIOS,
            ),
            'abre_el'    => $this->evaluaciones->abreEl($pasantia)->toDateString(),
            'habilitada' => $habilitada,
            'editable'   => $habilitada && $request->user()->can('evaluar', $pasantia),
        ];
    }
}
