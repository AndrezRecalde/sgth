<?php

namespace App\Http\Controllers\Pasantias;

use App\Http\Controllers\Controller;
use App\Http\Requests\Pasantias\GuardarInstitucionEducativaRequest;
use App\Http\Resources\Pasantias\InstitucionEducativaResource;
use App\Http\Responses\ApiResponse;
use App\Models\Pasantias\InstitucionEducativa;
use App\Services\Pasantias\InstitucionEducativaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** El catálogo de instituciones educativas (docs/diseno-pasantias.md, 6.8). */
class InstitucionEducativaController extends Controller
{
    public function __construct(private InstitucionEducativaService $instituciones)
    {
    }

    /** Todas, sin páginas: son decenas. Con `activa=1`, las que se ofrecen al registrar. */
    public function index(Request $request): JsonResponse
    {
        $filtros = $request->validate([
            'buscar' => ['nullable', 'string', 'max:100'],
            'tipo'   => ['nullable', 'string', 'max:30'],
            'activa' => ['nullable', 'boolean'],
        ]);

        if ($request->has('activa')) {
            $filtros['activa'] = $request->boolean('activa');
        }

        return ApiResponse::ok(
            InstitucionEducativaResource::collection($this->instituciones->listar($filtros))->resolve($request),
            'Instituciones educativas.'
        );
    }

    public function store(GuardarInstitucionEducativaRequest $request): JsonResponse
    {
        $institucion = $this->instituciones->guardar($request->validated(), null, $request->user()->id);

        return ApiResponse::ok(
            (new InstitucionEducativaResource($institucion))->resolve($request),
            'Institución educativa registrada.',
            201
        );
    }

    public function update(GuardarInstitucionEducativaRequest $request, InstitucionEducativa $institucion): JsonResponse
    {
        $institucion = $this->instituciones->guardar($request->validated(), $institucion, $request->user()->id);

        return ApiResponse::ok(
            (new InstitucionEducativaResource($institucion))->resolve($request),
            'Institución educativa actualizada.'
        );
    }
}
