<?php

namespace App\Http\Controllers\Expediente;

use App\Http\Controllers\Controller;
use App\Http\Requests\Expediente\FiltrosDeclaracionesRequest;
use App\Http\Requests\Expediente\PorPresentarRequest;
use App\Http\Requests\Expediente\RevisionContraloriaRequest;
use App\Http\Resources\Expediente\DeclaracionInformadaResource;
use App\Http\Resources\Expediente\DeclaracionPorPresentarResource;
use App\Http\Responses\ApiResponse;
use App\Services\Expediente\Declaraciones\ArchivoContraloria;
use App\Services\Expediente\Declaraciones\DeclaracionesInstitucionales;
use App\Services\Expediente\Declaraciones\DeclaracionesPorPresentar;
use Illuminate\Http\JsonResponse;

/**
 * «Declaraciones juramentadas»: las de todos los servidores y el archivo que se
 * sube cada mes a la Contraloría (docs/diseno-declaraciones-juramentadas.md).
 * Registrar, editar y eliminar siguen en las rutas del expediente
 * (DeclaracionJuramentadaController), con el mismo permiso; el archivo se genera
 * y se descarga en «Envíos» (EnviosDeclaracionesController).
 */
final class DeclaracionesContraloriaController extends Controller
{
    private const POR_PAGINA = 15;

    public function __construct(
        private readonly DeclaracionesInstitucionales $declaraciones,
        private readonly ArchivoContraloria $archivo,
    ) {}

    public function index(FiltrosDeclaracionesRequest $request): JsonResponse
    {
        $filtros = $request->safe()->only(['desde', 'hasta', 'tipo', 'vinculo', 'estado', 'buscar']);
        $pagina = $this->declaraciones->listar($filtros, (int) ($request->validated('per_page') ?? self::POR_PAGINA));

        return ApiResponse::paginadoDe(
            $pagina,
            DeclaracionInformadaResource::collection($pagina->items()),
            'Declaraciones juramentadas.',
        );
    }

    /** Cuántas hay de cada tipo con esos filtros. */
    public function resumen(FiltrosDeclaracionesRequest $request): JsonResponse
    {
        return ApiResponse::ok(
            $this->declaraciones->resumen($request->safe()->only(['desde', 'hasta', 'vinculo', 'estado', 'buscar'])),
            'Resumen de las declaraciones juramentadas.',
        );
    }

    /** Las filas que llevaría el archivo, con lo que conviene revisar antes. */
    public function revision(RevisionContraloriaRequest $request): JsonResponse
    {
        return ApiResponse::ok(
            DeclaracionInformadaResource::collection($this->archivo->revisar($request->validated('hasta'))),
            'Revisión del archivo para la Contraloría.',
        );
    }

    /** Quién entró, salió o cumple dos años ese mes y no tiene su declaración. */
    public function porPresentar(PorPresentarRequest $request, DeclaracionesPorPresentar $faltan): JsonResponse
    {
        return ApiResponse::ok(
            DeclaracionPorPresentarResource::collection($faltan->delMes($request->validated('mes'))),
            'Declaraciones por presentar.',
        );
    }
}
