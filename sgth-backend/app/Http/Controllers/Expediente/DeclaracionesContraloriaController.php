<?php

namespace App\Http\Controllers\Expediente;

use App\Http\Controllers\Controller;
use App\Http\Requests\Expediente\ArchivoContraloriaRequest;
use App\Http\Requests\Expediente\FiltrosDeclaracionesRequest;
use App\Http\Resources\Expediente\DeclaracionInformadaResource;
use App\Http\Responses\ApiResponse;
use App\Services\Expediente\Declaraciones\ArchivoContraloria;
use App\Services\Expediente\Declaraciones\DeclaracionesInstitucionales;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * «Declaraciones juramentadas»: las de todos los servidores y el archivo que se
 * sube cada mes a la Contraloría (docs/diseno-declaraciones-juramentadas.md).
 * Registrar, editar y eliminar siguen en las rutas del expediente
 * (DeclaracionJuramentadaController), con el mismo permiso.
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
        $filtros = $request->safe()->only(['desde', 'hasta', 'tipo', 'vinculo', 'buscar']);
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
            $this->declaraciones->resumen($request->safe()->only(['desde', 'hasta', 'vinculo', 'buscar'])),
            'Resumen de las declaraciones juramentadas.',
        );
    }

    /** Las filas que llevaría el archivo, con lo que conviene revisar antes. */
    public function revision(ArchivoContraloriaRequest $request): JsonResponse
    {
        return ApiResponse::ok(
            DeclaracionInformadaResource::collection(
                $this->archivo->revisar($request->validated('desde'), $request->validated('hasta'))
            ),
            'Revisión del archivo para la Contraloría.',
        );
    }

    public function archivo(ArchivoContraloriaRequest $request): Response|JsonResponse
    {
        [$desde, $hasta] = [$request->validated('desde'), $request->validated('hasta')];
        $texto = $this->archivo->texto($desde, $hasta, array_map('intval', $request->validated('excluidas') ?? []));

        if ($texto === '') {
            return ApiResponse::error('No hay declaraciones para el archivo en ese rango de fechas.');
        }

        return response($texto, 200, [
            'Content-Type'        => 'text/plain; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.ArchivoContraloria::nombre($desde, $hasta).'"',
        ]);
    }
}
