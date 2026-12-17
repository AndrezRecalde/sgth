<?php

namespace App\Http\Controllers\Expediente;

use App\Contracts\Expediente\SubrogacionServiceInterface;
use App\Http\Controllers\Controller;
use App\Http\Requests\Expediente\CancelarSubrogacionRequest;
use App\Http\Requests\Expediente\RegistrarSubrogacionRequest;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Models\Expediente\Subrogacion;
use App\Services\Expediente\AusenciaDelTitularService;

class SubrogacionController extends Controller
{
    private SubrogacionServiceInterface $subrogacionService;

    public function __construct(SubrogacionServiceInterface $subrogacionService)
    {
        $this->subrogacionService = $subrogacionService;
    }

    public function registrar(RegistrarSubrogacionRequest $request): JsonResponse
    {
        $this->authorize('registrar', Subrogacion::class);

        // Se responde sin las relaciones que el servicio cargó al vuelo para
        // redactar la acción: el subrogante y el titular venían con su ficha
        // entera, como el listado hasta el 2026-12-07. Lo mismo al finalizar y
        // al cancelar.
        $subrogacion = $this->subrogacionService->registrar($request->validated());

        return ApiResponse::created($subrogacion->withoutRelations(), 'Subrogación/Encargo registrado exitosamente.');
    }

    /**
     * Las ausencias del titular que pueden motivar su subrogación, para el
     * formulario (fase 5.2).
     */
    public function ausenciasDelTitular(Request $request, AusenciaDelTitularService $ausencias): JsonResponse
    {
        $this->authorize('registrar', Subrogacion::class);

        $datos = $request->validate([
            'servidor_id' => ['required', 'integer', 'exists:servidores,id'],
            'desde'       => ['nullable', 'date'],
            'hasta'       => ['nullable', 'date', 'after_or_equal:desde'],
        ], [], ['servidor_id' => 'titular']);

        return ApiResponse::ok(
            $ausencias->listar((int) $datos['servidor_id'], $datos['desde'] ?? null, $datos['hasta'] ?? null),
            'Ausencias del titular.'
        );
    }

    public function finalizar(int $id): JsonResponse
    {
        $this->authorize('finalizar', Subrogacion::class);

        $subrogacion = $this->subrogacionService->finalizar($id);

        return ApiResponse::ok($subrogacion->withoutRelations(), 'Subrogación/Encargo finalizado correctamente.');
    }

    public function cancelar(CancelarSubrogacionRequest $request, int $id): JsonResponse
    {
        $this->authorize('cancelar', Subrogacion::class);

        $subrogacion = $this->subrogacionService->cancelar($id, $request->validated()['motivo']);

        return ApiResponse::ok($subrogacion->withoutRelations(), 'Subrogación/Encargo cancelado exitosamente.');
    }

    public function listarVigentes(Request $request): JsonResponse
    {
        $this->authorize('verAny', Subrogacion::class);

        $vigentes = $this->subrogacionService->listarVigentes(
            $request->only(['unidad_administrativa_id', 'tipo', 'vence_en_dias', 'per_page', 'page'])
        );

        // `datos` y `meta` por separado, como el resto de los listados
        // paginados del expediente: la tabla necesita el total para dibujar su
        // paginador, y devolver el paginador entero metía sus enlaces dentro de
        // `datos`.
        return response()->json([
            'exito'   => true,
            'mensaje' => 'Subrogaciones pendientes y activas',
            'datos'   => $vigentes->items(),
            'meta'    => [
                'pagina_actual' => $vigentes->currentPage(),
                'por_pagina'    => $vigentes->perPage(),
                'total'         => $vigentes->total(),
                'ultima_pagina' => $vigentes->lastPage(),
            ],
        ]);
    }
}
