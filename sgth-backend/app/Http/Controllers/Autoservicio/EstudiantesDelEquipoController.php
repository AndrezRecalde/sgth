<?php

namespace App\Http\Controllers\Autoservicio;

use App\Enums\EstadoPasantia;
use App\Http\Controllers\Controller;
use App\Http\Resources\Pasantias\PasantiaPortalResource;
use App\Http\Resources\Pasantias\PasantiaResource;
use App\Http\Responses\ApiResponse;
use App\Models\Expediente\Servidor;
use App\Models\Pasantias\Pasantia;
use App\Services\Pasantias\AsistenciaPasantia;
use App\Services\Pasantias\PasantiaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Los estudiantes de la unidad que dirige, en «Mi equipo»
 * (docs/diseno-pasantias.md, 6.4 y 6.12). El jefe solo designa al tutor; lo
 * demás es de consulta (D13).
 */
class EstudiantesDelEquipoController extends Controller
{
    public function __construct(private PasantiaService $pasantias)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $unidades = $request->user()->unidadesQueDirige();

        $pasantias = $unidades === [] ? collect() : Pasantia::query()
            ->whereIn('unidad_administrativa_id', $unidades)
            ->where('estado', EstadoPasantia::REGISTRADA->value)
            ->with([...PasantiaService::RELACIONES, 'meses', 'evaluacion'])
            ->orderBy('fecha_inicio')
            ->orderBy('id')
            ->get();

        // Un solo cálculo de asistencia para todas las filas: los feriados se leen una vez.
        $asistencia = app(AsistenciaPasantia::class);

        return ApiResponse::ok(
            $pasantias->map(fn (Pasantia $p) => (new PasantiaPortalResource($p))->usando($asistencia)->resolve($request))->values()->all(),
            'Estudiantes de la unidad.',
        );
    }

    public function tutores(Pasantia $pasantia): JsonResponse
    {
        $this->authorize('verComoJefe', $pasantia);

        return ApiResponse::ok($this->pasantias->tutoresPosibles($pasantia)->map(fn (Servidor $s) => [
            'id'     => $s->id,
            'nombre' => PasantiaResource::nombreDe($s),
            'unidad' => $s->unidadAdministrativa?->nombre,
        ])->values()->all(), 'Servidores que pueden ser tutores.');
    }

    public function designarTutor(Request $request, Pasantia $pasantia): JsonResponse
    {
        $this->authorize('verComoJefe', $pasantia);
        $servidorId = $request->validate(['tutor_servidor_id' => ['required', 'integer']], [], ['tutor_servidor_id' => 'tutor'])['tutor_servidor_id'];

        $pasantia = $this->pasantias->designarTutor($pasantia, (int) $servidorId, $request->user()->id);
        $pasantia->load(['meses', 'evaluacion']);

        return ApiResponse::ok((new PasantiaPortalResource($pasantia))->resolve($request), 'Tutor designado.');
    }
}
