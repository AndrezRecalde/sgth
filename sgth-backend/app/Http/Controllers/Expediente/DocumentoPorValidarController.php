<?php

namespace App\Http\Controllers\Expediente;

use App\Enums\DocumentoDeIdentidad;
use App\Http\Controllers\Controller;
use App\Http\Resources\Expediente\EntregaDocumentoResource;
use App\Http\Responses\ApiResponse;
use App\Models\Expediente\EntregaDocumento;
use App\Services\Estructura\ArbolUnidades;
use App\Services\Expediente\DocumentosIdentidad\EntregaDocumentoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * La bandeja «Documentos por validar» de Talento Humano
 * (docs/diseno-actualizacion-documentos-identidad.md, 7.3): la cédula y la
 * papeleta que entregaron los servidores desde el Portal. La ruta la limita a
 * quien sube documentos al expediente (`cargar-documentos`, D1): validar es
 * archivar. Nadie resuelve lo suyo.
 */
final class DocumentoPorValidarController extends Controller
{
    public function __construct(private readonly EntregaDocumentoService $entregas) {}

    public function index(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'campana_id'     => ['nullable', 'integer'],
            'tipo_documento' => ['nullable', Rule::enum(DocumentoDeIdentidad::class)],
            'unidad_id'      => ['nullable', 'integer'],
            'servidor_id'    => ['nullable', 'integer'],
        ], [], [
            'campana_id'     => 'campaña',
            'tipo_documento' => 'documento',
            'unidad_id'      => 'unidad',
            'servidor_id'    => 'servidor',
        ]);

        return ApiResponse::ok(
            EntregaDocumentoResource::collection($this->entregas->porValidar([
                'campana_id'     => isset($datos['campana_id']) ? (int) $datos['campana_id'] : null,
                'tipo_documento' => $datos['tipo_documento'] ?? null,
                // Una dirección trae también a sus jefaturas.
                'unidad_ids'     => isset($datos['unidad_id']) ? ArbolUnidades::conDescendientes((int) $datos['unidad_id']) : null,
                'servidor_id'    => isset($datos['servidor_id']) ? (int) $datos['servidor_id'] : null,
            ])),
            'Documentos por validar.'
        );
    }

    public function validar(Request $request, int $entrega): JsonResponse
    {
        return ApiResponse::ok(
            new EntregaDocumentoResource($this->entregas->validar($entrega, $request->user())),
            'Ya está en el expediente del servidor.'
        );
    }

    public function rechazar(Request $request, int $entrega): JsonResponse
    {
        $datos = $request->validate([
            'motivo' => ['required', 'string', 'min:5', 'max:500'],
        ], [], ['motivo' => 'motivo del rechazo']);

        return ApiResponse::ok(
            new EntregaDocumentoResource($this->entregas->rechazar($entrega, $datos['motivo'], $request->user())),
            'El servidor verá el motivo en el Portal y podrá volver a subirlo.'
        );
    }

    /** Una cara de la entrega, para el visor. Queda en la bitácora (T5). */
    public function archivo(Request $request, int $entrega, string $cara): StreamedResponse
    {
        return $this->entregas->archivo(EntregaDocumento::findOrFail($entrega), $cara, $request->user());
    }
}
