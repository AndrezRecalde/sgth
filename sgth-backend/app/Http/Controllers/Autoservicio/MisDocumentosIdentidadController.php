<?php

namespace App\Http\Controllers\Autoservicio;

use App\Http\Controllers\Controller;
use App\Http\Requests\Autoservicio\EntregarDocumentoIdentidadRequest;
use App\Http\Resources\Autoservicio\MiDocumentoIdentidadResource;
use App\Http\Resources\Autoservicio\PedidoDocumentoResource;
use App\Http\Resources\Expediente\EntregaDocumentoResource;
use App\Http\Responses\ApiResponse;
use App\Models\Expediente\Servidor;
use App\Services\Expediente\DocumentosIdentidad\EntregaDocumentoService;
use App\Services\Expediente\DocumentosIdentidad\PedidoDeDocumentos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * La cédula y la papeleta en «Mi perfil»
 * (docs/diseno-actualizacion-documentos-identidad.md, 6.2): lo que Talento
 * Humano le pide, lo que entregó y lo que ya está en su expediente. Siempre
 * lo de la cuenta. Nada de lo que entrega cuenta hasta que Talento Humano lo
 * valida.
 *
 * No usa `mis-documentos`, que es de los documentos laborales por acusar.
 */
final class MisDocumentosIdentidadController extends Controller
{
    public function __construct(
        private readonly EntregaDocumentoService $entregas,
        private readonly PedidoDeDocumentos $pedidos,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $servidor = Servidor::find($request->user()->servidor_id ?? 0);

        // Los recursos van sin `resolve()`: así Scramble infiere su forma y
        // el Portal tiene los tipos generados.
        return ApiResponse::ok([
            'pedidos'  => PedidoDocumentoResource::collection($servidor ? $this->pedidos->para($servidor) : []),
            'entregas' => EntregaDocumentoResource::collection($servidor ? $this->entregas->delServidor($servidor->id) : []),
            'vigentes' => MiDocumentoIdentidadResource::collection($servidor ? $this->entregas->vigentes($servidor->id) : []),
        ], 'Sus documentos de identidad.');
    }

    public function store(EntregarDocumentoIdentidadRequest $request): JsonResponse
    {
        $entrega = $this->entregas->entregar(
            $request->user(),
            $request->safe()->except(['archivo', 'reverso']),
            $request->file('archivo'),
            $request->file('reverso'),
        );

        return ApiResponse::created(
            new EntregaDocumentoResource($entrega),
            'Documento enviado. Talento Humano lo revisará y aquí verá el resultado.'
        );
    }

    public function retirar(Request $request, int $entrega): JsonResponse
    {
        return ApiResponse::ok(
            new EntregaDocumentoResource($this->entregas->retirar($request->user(), $entrega)),
            'Entrega retirada.'
        );
    }

    /** Una cara de lo que entregó, para verla antes de que la revisen. */
    public function archivo(Request $request, int $entrega, string $cara): StreamedResponse
    {
        return $this->entregas->archivo(
            $this->entregas->deLaCuenta($request->user(), $entrega),
            $cara,
            $request->user(),
        );
    }

    /** Su cédula o su papeleta del expediente. */
    public function descargar(Request $request, int $documento): StreamedResponse
    {
        return $this->entregas->descargarDocumento(
            $this->entregas->documentoDeLaCuenta($request->user(), $documento)
        );
    }
}
