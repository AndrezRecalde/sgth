<?php

namespace App\Http\Controllers\Autoservicio;

use App\Http\Controllers\Controller;
use App\Http\Resources\Pasantias\PasantiaPortalResource;
use App\Http\Responses\ApiResponse;
use App\Models\Pasantias\Pasantia;
use App\Services\Pasantias\AsistenciaPasantia;
use App\Services\Pasantias\PasantiaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * «Mis pasantes» del Portal (docs/diseno-pasantias.md, 6.5): las pasantías
 * que el servidor tiene a su cargo como tutor. Son las registradas y las
 * terminadas a las que les falta confirmar algún mes (`PasantiaService::delTutor`).
 * Sin rol ni permiso: lo da la designación.
 */
class MisPasantesController extends Controller
{
    public function __construct(private PasantiaService $pasantias)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $pasantias = $this->pasantias->delTutor(
            (int) ($request->user()->servidor_id ?? 0),
            [...PasantiaService::RELACIONES, 'evaluacion'],
        );
        // Un solo cálculo de asistencia para todas las filas: los feriados se leen una vez.
        $asistencia = app(AsistenciaPasantia::class);

        return ApiResponse::ok(
            $pasantias->map(fn (Pasantia $p) => (new PasantiaPortalResource($p))->usando($asistencia)->resolve($request))->values()->all(),
            'Mis pasantes.',
        );
    }

    public function show(Request $request, Pasantia $pasantia): JsonResponse
    {
        $this->authorize('verComoTutor', $pasantia);
        $pasantia->load([...PasantiaService::RELACIONES, 'meses', 'evaluacion']);

        return ApiResponse::ok((new PasantiaPortalResource($pasantia))->conDetalle()->resolve($request), 'Pasantía.');
    }
}
