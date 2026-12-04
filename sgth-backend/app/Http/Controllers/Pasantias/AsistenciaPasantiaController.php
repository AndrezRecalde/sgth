<?php

namespace App\Http\Controllers\Pasantias;

use App\Enums\EstadoPasantia;
use App\Http\Controllers\Controller;
use App\Http\Requests\Pasantias\ConfirmarMesRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Pasantias\Pasantia;
use App\Services\Pasantias\AsistenciaMensualService;
use App\Services\Pasantias\AsistenciaPasantia;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * La asistencia de una pasantía, mes por mes (docs/diseno-pasantias.md, 6.5).
 * La comparten Talento Humano, el tutor y el jefe de la unidad: quién ve y
 * quién confirma lo dice `PasantiaPolicy`.
 */
class AsistenciaPasantiaController extends Controller
{
    public function __construct(
        private AsistenciaPasantia $asistencia,
        private AsistenciaMensualService $meses,
    ) {
    }

    public function show(Request $request, Pasantia $pasantia): JsonResponse
    {
        $this->authorize('verAsistencia', $pasantia);

        return ApiResponse::ok($this->datos($pasantia, $request), 'Asistencia de la pasantía.');
    }

    /** Confirma un mes (`YYYY-MM`) con sus excepciones y la hoja escaneada. Por POST: lleva el archivo. */
    public function confirmar(ConfirmarMesRequest $request, Pasantia $pasantia, string $mes): JsonResponse
    {
        $this->authorize('registrarAsistencia', $pasantia);

        $pasantia = $this->meses->confirmar(
            $pasantia, $mes, $request->validated('excepciones') ?? [], $request->validated('actividades'),
            $request->file('archivo'), $request->user()->id,
        );

        return ApiResponse::ok($this->datos($pasantia, $request), 'Mes confirmado.');
    }

    /** @return array{resumen: array<string, mixed>, meses: list<array<string, mixed>>, horas_diarias: float, editable: bool} */
    private function datos(Pasantia $pasantia, Request $request): array
    {
        $pasantia->loadMissing(AsistenciaMensualService::RELACIONES);

        return [
            'resumen'       => $this->asistencia->resumen($pasantia),
            'meses'         => $this->asistencia->calendario($pasantia),
            'horas_diarias' => $pasantia->horasDiarias(),
            // Una que terminó antes de tiempo todavía confirma sus meses (PR 4).
            'editable'      => in_array($pasantia->estado, [EstadoPasantia::REGISTRADA, EstadoPasantia::TERMINADA], true)
                && $request->user()->can('registrarAsistencia', $pasantia),
        ];
    }
}
