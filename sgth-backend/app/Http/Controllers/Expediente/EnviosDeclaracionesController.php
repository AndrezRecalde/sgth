<?php

namespace App\Http\Controllers\Expediente;

use App\Http\Controllers\Controller;
use App\Http\Requests\Expediente\GenerarEnvioDeclaracionesRequest;
use App\Http\Requests\Expediente\MarcarEnvioSubidoRequest;
use App\Http\Resources\Expediente\EnvioDeclaracionesResource;
use App\Http\Responses\ApiResponse;
use App\Models\Expediente\EnvioDeclaraciones;
use App\Services\Expediente\Declaraciones\EnviosDeDeclaraciones;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * «Envíos»: los archivos generados para la Contraloría y si ya se subieron
 * (docs/diseno-declaraciones-juramentadas.md, 4.4).
 */
final class EnviosDeclaracionesController extends Controller
{
    private const POR_PAGINA = 15;

    public function __construct(private readonly EnviosDeDeclaraciones $envios) {}

    public function index(Request $request): JsonResponse
    {
        $request->validate(['page' => ['nullable', 'integer', 'min:1']]);
        $pagina = $this->envios->listar(self::POR_PAGINA);

        return ApiResponse::paginadoDe(
            $pagina,
            EnvioDeclaracionesResource::collection($pagina->items()),
            'Archivos para la Contraloría.',
        );
    }

    public function store(GenerarEnvioDeclaracionesRequest $request): JsonResponse
    {
        $envio = $this->envios->generar(
            $request->validated('desde'),
            $request->validated('hasta'),
            array_map('intval', $request->validated('declaraciones')),
            $request->user(),
        );

        return ApiResponse::created($this->recurso($envio), 'Archivo para la Contraloría generado.');
    }

    /** El mismo archivo que se generó, aunque después cambie una ficha o un cargo. */
    public function archivo(EnvioDeclaraciones $envio): StreamedResponse|JsonResponse
    {
        $disco = Storage::disk(EnviosDeDeclaraciones::DISCO);

        return $disco->exists($envio->archivo_ruta)
            ? $disco->download($envio->archivo_ruta, $envio->nombreArchivo(), ['Content-Type' => 'text/plain; charset=UTF-8'])
            : ApiResponse::noEncontrado('El archivo de este envío ya no está guardado.');
    }

    public function subido(MarcarEnvioSubidoRequest $request, EnvioDeclaraciones $envio): JsonResponse
    {
        return ApiResponse::ok(
            $this->recurso($this->envios->marcarSubido(
                $envio->id,
                $request->validated('subido_en'),
                $request->validated('nota'),
                $request->user(),
            )),
            'Archivo marcado como subido.',
        );
    }

    public function quitarSubido(EnvioDeclaraciones $envio): JsonResponse
    {
        return ApiResponse::ok($this->recurso($this->envios->quitarSubido($envio->id)), 'El archivo vuelve a estar por subir.');
    }

    public function destroy(EnvioDeclaraciones $envio): JsonResponse
    {
        $this->envios->descartar($envio->id);

        return ApiResponse::noContent('Archivo descartado: sus declaraciones vuelven a estar por informar.');
    }

    private function recurso(EnvioDeclaraciones $envio): EnvioDeclaracionesResource
    {
        return new EnvioDeclaracionesResource($envio->load(EnviosDeDeclaraciones::AUTORES));
    }
}
