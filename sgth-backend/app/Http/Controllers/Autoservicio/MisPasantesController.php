<?php

namespace App\Http\Controllers\Autoservicio;

use App\Enums\EstadoPasantia;
use App\Http\Controllers\Controller;
use App\Http\Resources\Pasantias\PasantiaPortalResource;
use App\Http\Responses\ApiResponse;
use App\Models\Pasantias\Pasantia;
use App\Services\Pasantias\PasantiaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * «Mis pasantes» del Portal (docs/diseno-pasantias.md, 6.5): las pasantías
 * registradas que el servidor tiene a su cargo como tutor. Sin rol ni
 * permiso: lo da la designación.
 */
class MisPasantesController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $pasantias = Pasantia::query()
            ->where('tutor_servidor_id', $request->user()->servidor_id ?? 0)
            ->where('estado', EstadoPasantia::REGISTRADA->value)
            ->with([...PasantiaService::RELACIONES, 'meses', 'evaluacion'])
            ->orderBy('fecha_inicio')
            ->orderBy('id')
            ->get();

        return ApiResponse::ok(PasantiaPortalResource::collection($pasantias)->resolve($request), 'Mis pasantes.');
    }

    public function show(Request $request, Pasantia $pasantia): JsonResponse
    {
        $this->authorize('verComoTutor', $pasantia);
        $pasantia->load([...PasantiaService::RELACIONES, 'meses', 'evaluacion']);

        return ApiResponse::ok((new PasantiaPortalResource($pasantia))->conDetalle()->resolve($request), 'Pasantía.');
    }
}
