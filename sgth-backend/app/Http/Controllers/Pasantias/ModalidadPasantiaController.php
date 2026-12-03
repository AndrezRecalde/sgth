<?php

namespace App\Http\Controllers\Pasantias;

use App\Http\Controllers\Controller;
use App\Http\Requests\Pasantias\CambiarModalidadRequest;
use App\Http\Resources\Pasantias\ModalidadResource;
use App\Http\Responses\ApiResponse;
use App\Models\Pasantias\Modalidad;
use App\Services\Pasantias\ModalidadPasantiaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Las modalidades de pasantía que recibe la institución (docs/diseno-pasantias.md, 6.2). */
class ModalidadPasantiaController extends Controller
{
    public function __construct(private ModalidadPasantiaService $modalidades)
    {
    }

    public function index(Request $request): JsonResponse
    {
        return ApiResponse::ok(
            ModalidadResource::collection($this->modalidades->listar())->resolve($request),
            'Modalidades de pasantía.'
        );
    }

    public function update(CambiarModalidadRequest $request, Modalidad $modalidad): JsonResponse
    {
        $modalidad = $this->modalidades->cambiar($modalidad, $request->boolean('activa'), $request->user()->id);

        return ApiResponse::ok(
            (new ModalidadResource($modalidad))->resolve($request),
            $modalidad->activa ? 'Modalidad encendida.' : 'Modalidad apagada: ya no se ofrece al registrar.'
        );
    }
}
