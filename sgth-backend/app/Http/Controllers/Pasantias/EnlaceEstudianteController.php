<?php

namespace App\Http\Controllers\Pasantias;

use App\Http\Controllers\Controller;
use App\Http\Resources\Pasantias\PasantiaResource;
use App\Http\Responses\ApiResponse;
use App\Models\Pasantias\Pasantia;
use App\Services\Pasantias\EnlaceEstudianteService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * El enlace personal del estudiante, del lado de Talento Humano
 * (docs/diseno-pasantias.md, 9.1). Solo quien gestiona las pasantías lo ve:
 * quien tiene el enlace ve el avance del estudiante sin iniciar sesión.
 */
class EnlaceEstudianteController extends Controller
{
    public function __construct(private EnlaceEstudianteService $enlaces)
    {
    }

    public function show(Pasantia $pasantia): JsonResponse
    {
        return ApiResponse::ok($this->datos($pasantia), 'Enlace del estudiante.');
    }

    public function generar(Request $request, Pasantia $pasantia): JsonResponse
    {
        $habia = $pasantia->enlace_codigo !== null;
        $this->enlaces->generar($pasantia, $request->user()->id);

        return ApiResponse::ok(
            $this->datos($pasantia),
            $habia ? 'Se generó otro enlace. El anterior ya no abre.' : 'Enlace generado. Compártalo solo con el estudiante.',
        );
    }

    public function anular(Pasantia $pasantia): JsonResponse
    {
        $this->enlaces->anular($pasantia);

        return ApiResponse::ok($this->datos($pasantia), 'Enlace anulado. Ya no abre.');
    }

    /** @return array{url: ?string, generado_en: ?string, generado_por: ?string} */
    private function datos(Pasantia $pasantia): array
    {
        $pasantia->load('enlaceGeneradoPor.servidor');
        $usuario = $pasantia->enlaceGeneradoPor;

        return [
            'url'          => $pasantia->urlEnlace(),
            'generado_en'  => $pasantia->enlace_generado_en?->toIso8601String(),
            'generado_por' => $usuario ? (PasantiaResource::nombreDe($usuario->servidor) ?? $usuario->name) : null,
        ];
    }
}
