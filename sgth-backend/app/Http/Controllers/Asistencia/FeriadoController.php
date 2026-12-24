<?php

namespace App\Http\Controllers\Asistencia;

use App\Http\Controllers\Controller;
use App\Http\Requests\Asistencia\StoreDiaNoLaborableRequest;
use App\Http\Responses\ApiResponse;
use App\Services\Asistencia\Feriados\GestionCalendarioService;
use App\Services\Asistencia\Feriados\TramitesEnCurso;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * El calendario de feriados (docs/diseno-feriados.md, sección 7). Lo consulta
 * quien ve la asistencia de todos; lo cambia quien tiene `gestionar-feriados`,
 * por su rol o porque TI se lo dio a la persona. Lo dicen las rutas.
 */
class FeriadoController extends Controller
{
    public function __construct(private readonly GestionCalendarioService $calendario)
    {
    }

    /** El calendario de un año. Sin `anio`, el que corre; en diciembre, el siguiente. */
    public function index(Request $request): JsonResponse
    {
        $datos = $request->validate(['anio' => ['nullable', 'integer', Rule::in(GestionCalendarioService::anios())]], [], ['anio' => 'año']);

        return $this->calendarioDe((int) ($datos['anio'] ?? GestionCalendarioService::anioInicial()), $request, 'Calendario de feriados.');
    }

    /** El día en que se descansaría un feriado local de esa fecha, para proponerlo en el formulario. */
    public function descanso(Request $request): JsonResponse
    {
        $datos = $request->validate(['fecha' => ['required', 'date_format:Y-m-d']]);
        $fecha = CarbonImmutable::parse($datos['fecha'])->startOfDay();

        return ApiResponse::ok([
            'fecha'    => $fecha->toDateString(),
            'descanso' => $this->calendario->descansoPropuesto($fecha)->toDateString(),
        ], 'Descanso según la ley.');
    }

    /**
     * Cuántos trámites en curso tienen ese día en su plazo, para avisarlo antes
     * de guardar. Con `anterior`, también los del descanso que se mueve.
     */
    public function impacto(Request $request, TramitesEnCurso $tramites): JsonResponse
    {
        $datos = $request->validate([
            'fecha'    => ['required', 'date_format:Y-m-d'],
            'anterior' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $dias = array_map(CarbonImmutable::parse(...), array_values(array_filter($datos)));

        return ApiResponse::ok($tramites->conAlguno($dias), 'Trámites en curso con ese día en su plazo.');
    }

    public function store(int $anio, StoreDiaNoLaborableRequest $request): JsonResponse
    {
        $this->calendario->registrar($anio, $request->validated());

        return $this->calendarioDe($anio, $request, 'Día registrado.');
    }

    public function update(int $anio, string $clave, Request $request): JsonResponse
    {
        $datos = $request->validate([
            'descanso' => ['required', 'date_format:Y-m-d'],
            'norma'    => ['required', 'string', 'max:255'],
        ], [], ['descanso' => 'día en que se descansa', 'norma' => 'norma']);

        $this->calendario->cambiarDescanso($anio, $clave, $datos['descanso'], trim($datos['norma']));

        return $this->calendarioDe($anio, $request, 'Descanso cambiado.');
    }

    public function destroy(int $anio, string $clave, Request $request): JsonResponse
    {
        $datos = $request->validate(['tambien_los_siguientes' => ['nullable', 'boolean']]);

        $this->calendario->quitar($anio, $clave, (bool) ($datos['tambien_los_siguientes'] ?? false));

        return $this->calendarioDe($anio, $request, 'Día quitado.');
    }

    public function confirmar(int $anio, Request $request): JsonResponse
    {
        $datos = $request->validate(['norma' => ['nullable', 'string', 'max:255']], [], ['norma' => 'norma del cronograma']);

        $this->calendario->confirmar($anio, trim((string) ($datos['norma'] ?? '')) ?: null, $request->user());

        return $this->calendarioDe($anio, $request, "Calendario de {$anio} confirmado.");
    }

    private function calendarioDe(int $anio, Request $request, string $mensaje): JsonResponse
    {
        return ApiResponse::ok($this->calendario->ver($anio, $request->user()), $mensaje);
    }
}
