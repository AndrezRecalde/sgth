<?php

namespace App\Http\Controllers\Pasantias;

use App\Enums\SituacionConvenio;
use App\Http\Controllers\Controller;
use App\Http\Requests\Pasantias\GuardarConvenioRequest;
use App\Http\Requests\Pasantias\TerminarConvenioRequest;
use App\Http\Resources\Pasantias\ConvenioResource;
use App\Http\Responses\ApiResponse;
use App\Models\Pasantias\ConvenioInstitucionEducativa;
use App\Services\Pasantias\ConvenioService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** Los convenios con las instituciones educativas (docs/diseno-pasantias.md, 6.8). */
class ConvenioController extends Controller
{
    public function __construct(private ConvenioService $convenios)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $filtros = $request->validate([
            'institucion_educativa_id' => ['nullable', 'integer'],
            'situacion'                => ['nullable', Rule::enum(SituacionConvenio::class)],
            'buscar'                   => ['nullable', 'string', 'max:100'],
        ]);

        return ApiResponse::ok(
            ConvenioResource::collection($this->convenios->listar($filtros))->resolve($request),
            'Convenios con instituciones educativas.'
        );
    }

    public function store(GuardarConvenioRequest $request): JsonResponse
    {
        $convenio = $this->convenios->guardar(
            $request->safe()->except('archivo'), $request->file('archivo'), null, $request->user()->id,
        );

        return ApiResponse::ok((new ConvenioResource($convenio))->resolve($request), 'Convenio registrado.', 201);
    }

    /** Corrige el convenio. Va por POST: lleva el PDF, y PUT no admite multipart. */
    public function update(GuardarConvenioRequest $request, ConvenioInstitucionEducativa $convenio): JsonResponse
    {
        $convenio = $this->convenios->guardar(
            $request->safe()->except('archivo'), $request->file('archivo'), $convenio, $request->user()->id,
        );

        return ApiResponse::ok((new ConvenioResource($convenio))->resolve($request), 'Convenio actualizado.');
    }

    public function terminar(TerminarConvenioRequest $request, ConvenioInstitucionEducativa $convenio): JsonResponse
    {
        $convenio = $this->convenios->terminar(
            $convenio, $request->validated('terminado_en'), $request->validated('motivo'), $request->user()->id,
        );

        return ApiResponse::ok((new ConvenioResource($convenio))->resolve($request), 'Convenio terminado.');
    }

    /** Descarga el PDF: el archivo vive en el disco privado. */
    public function descargar(ConvenioInstitucionEducativa $convenio): mixed
    {
        if (! $convenio->documento_ruta || ! Storage::disk('local')->exists($convenio->documento_ruta)) {
            return ApiResponse::error('Este convenio no tiene el PDF adjunto.', null, 404);
        }

        return Storage::disk('local')->download(
            $convenio->documento_ruta,
            $convenio->documento_nombre ?: "convenio-{$convenio->numero}.pdf"
        );
    }
}
