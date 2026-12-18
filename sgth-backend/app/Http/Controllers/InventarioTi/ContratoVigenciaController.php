<?php

namespace App\Http\Controllers\InventarioTi;

use App\Contracts\InventarioTi\CatalogoInventarioServiceInterface;
use App\Http\Controllers\Controller;
use App\Http\Requests\InventarioTi\StoreContratoVigenciaRequest;
use App\Http\Requests\InventarioTi\UpdateContratoVigenciaRequest;
use App\Http\Resources\InventarioTi\ContratoVigenciaResource;
use App\Http\Responses\ApiResponse;
use App\Models\InventarioTi\ContratoVigencia;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Los contratos de vigencia tecnológica, su cronograma de mantenimientos y su PDF. */
final class ContratoVigenciaController extends Controller
{
    public function __construct(private readonly CatalogoInventarioServiceInterface $catalogos) {}

    public function index(): JsonResponse
    {
        return ApiResponse::ok(
            ContratoVigenciaResource::collection($this->catalogos->listarContratos()),
            'Contratos de vigencia tecnológica.'
        );
    }

    public function show(ContratoVigencia $contrato): JsonResponse
    {
        $contrato->load(['administrador:id,nombre,apellido,cedula', 'cronograma'])->loadCount('bienes');

        return ApiResponse::ok(new ContratoVigenciaResource($contrato), 'Contrato de vigencia.');
    }

    public function store(StoreContratoVigenciaRequest $request): JsonResponse
    {
        $contrato = $this->catalogos->guardarContrato(null, $request->validated());

        return ApiResponse::created(new ContratoVigenciaResource($contrato), 'Contrato registrado.');
    }

    public function update(UpdateContratoVigenciaRequest $request, ContratoVigencia $contrato): JsonResponse
    {
        $contrato = $this->catalogos->guardarContrato($contrato, $request->validated());

        return ApiResponse::ok(new ContratoVigenciaResource($contrato), 'Contrato actualizado.');
    }

    public function destroy(ContratoVigencia $contrato): JsonResponse
    {
        $this->catalogos->eliminarContrato($contrato);

        return ApiResponse::ok(null, 'Contrato eliminado.');
    }

    /** Subir el PDF del contrato, o reemplazar el que tenía (2026-12-18). */
    public function subirArchivo(Request $request, ContratoVigencia $contrato): JsonResponse
    {
        $request->validate(
            ['archivo' => ['required', 'file', 'mimes:pdf', 'max:20480']],
            [],
            ['archivo' => 'contrato en PDF'],
        );

        return ApiResponse::ok(
            new ContratoVigenciaResource($this->catalogos->guardarArchivoContrato($contrato, $request->file('archivo'))),
            'Archivo del contrato guardado.'
        );
    }

    /** El PDF del contrato: lo descarga quien ve los contratos. */
    public function archivo(ContratoVigencia $contrato): StreamedResponse|JsonResponse
    {
        if (! $contrato->archivo_ruta || ! Storage::disk('local')->exists($contrato->archivo_ruta)) {
            return ApiResponse::noEncontrado('Este contrato no tiene el archivo subido.');
        }

        return Storage::disk('local')->download($contrato->archivo_ruta, $contrato->archivo_nombre ?? "contrato-{$contrato->proceso}.pdf");
    }
}
