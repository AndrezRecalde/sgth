<?php

namespace App\Http\Controllers\Pasantias;

use App\Enums\MotivoTerminacionPasantia;
use App\Http\Controllers\Controller;
use App\Http\Requests\Pasantias\TerminarPasantiaRequest;
use App\Http\Resources\Pasantias\PasantiaDetalleResource;
use App\Http\Responses\ApiResponse;
use App\Models\Pasantias\Pasantia;
use App\Services\Pasantias\CierrePasantiaService;
use App\Services\Pasantias\PasantiaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** El cierre y la terminación antes de tiempo (docs/diseno-pasantias.md, 6.3 y 6.7). Solo Talento Humano. */
class CierrePasantiaController extends Controller
{
    public function __construct(private CierrePasantiaService $cierre)
    {
    }

    /** Lo que impide cerrar y lo que conviene saber antes. */
    public function revision(Pasantia $pasantia): JsonResponse
    {
        return ApiResponse::ok($this->cierre->revision($pasantia), 'Revisión del cierre.');
    }

    public function cerrar(Request $request, Pasantia $pasantia): JsonResponse
    {
        $pasantia = $this->cierre->cerrar($pasantia, $request->user()->id);

        return ApiResponse::ok($this->ficha($pasantia, $request), 'Pasantía cerrada.');
    }

    public function terminar(TerminarPasantiaRequest $request, Pasantia $pasantia): JsonResponse
    {
        $pasantia = $this->cierre->terminar(
            $pasantia, $request->validated('fecha_fin_real'), MotivoTerminacionPasantia::from($request->validated('motivo')),
            $request->validated('detalle'), $request->user()->id,
        );

        return ApiResponse::ok($this->ficha($pasantia, $request), 'Pasantía terminada antes de tiempo.');
    }

    /** @return array<string, mixed> */
    private function ficha(Pasantia $pasantia, Request $request): array
    {
        $pasantia->load([...PasantiaService::RELACIONES, 'documentos', 'cerradaPor.servidor']);

        return (new PasantiaDetalleResource($pasantia))->resolve($request);
    }
}
