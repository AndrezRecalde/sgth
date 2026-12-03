<?php

namespace App\Http\Controllers\Pasantias;

use App\Http\Controllers\Controller;
use App\Http\Requests\Pasantias\GuardarAsistenciaRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Pasantias\Pasantia;
use App\Services\Pasantias\AsistenciaPasantia;
use App\Services\Pasantias\RegistroSemanalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * La asistencia de una pasantía, semana por semana (docs/diseno-pasantias.md,
 * 6.5). La comparten Talento Humano, el tutor y el jefe de la unidad: quién
 * ve y quién registra lo dice `PasantiaPolicy`.
 */
class AsistenciaPasantiaController extends Controller
{
    public function __construct(
        private AsistenciaPasantia $asistencia,
        private RegistroSemanalService $semanas,
    ) {
    }

    public function show(Request $request, Pasantia $pasantia): JsonResponse
    {
        $this->authorize('verAsistencia', $pasantia);

        return ApiResponse::ok($this->datos($pasantia, $request), 'Asistencia de la pasantía.');
    }

    /** Una o varias semanas de una vez. */
    public function update(GuardarAsistenciaRequest $request, Pasantia $pasantia): JsonResponse
    {
        $this->authorize('registrarAsistencia', $pasantia);

        $pasantia = $this->semanas->guardar($pasantia, $request->validated('semanas'), $request->user()->id);

        return ApiResponse::ok($this->datos($pasantia, $request), 'Asistencia guardada.');
    }

    /** @return array{resumen: array<string, mixed>, semanas: list<array<string, mixed>>, editable: bool} */
    private function datos(Pasantia $pasantia, Request $request): array
    {
        $pasantia->loadMissing('semanas');

        return [
            'resumen'  => $this->asistencia->resumen($pasantia),
            'semanas'  => $this->asistencia->calendario($pasantia),
            'editable' => $pasantia->estaRegistrada() && $request->user()->can('registrarAsistencia', $pasantia),
        ];
    }
}
