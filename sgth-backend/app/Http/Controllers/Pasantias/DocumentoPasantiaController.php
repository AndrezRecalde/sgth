<?php

namespace App\Http\Controllers\Pasantias;

use App\Enums\TipoDocumentoPasantia;
use App\Http\Controllers\Controller;
use App\Http\Requests\Pasantias\SubirDocumentoPasantiaRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Pasantias\Pasantia;
use App\Models\Pasantias\PasantiaDocumento;
use App\Services\Pasantias\DocumentoPasantiaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;

/** Los archivos de una pasantía, en el disco privado. */
class DocumentoPasantiaController extends Controller
{
    public function __construct(private DocumentoPasantiaService $documentos)
    {
    }

    public function store(SubirDocumentoPasantiaRequest $request, Pasantia $pasantia): JsonResponse
    {
        $documento = $this->documentos->subir(
            $pasantia,
            TipoDocumentoPasantia::from($request->validated('tipo')),
            $request->file('archivo'),
            $request->validated('observacion'),
            $request->user()->id,
        );

        return ApiResponse::ok(['id' => $documento->id], 'Documento subido.', 201);
    }

    public function descargar(Pasantia $pasantia, PasantiaDocumento $documento): mixed
    {
        if (! Storage::disk(DocumentoPasantiaService::DISCO)->exists($documento->ruta)) {
            return ApiResponse::error('El archivo ya no está en el servidor.', null, 404);
        }

        return Storage::disk(DocumentoPasantiaService::DISCO)->download($documento->ruta, $documento->nombre);
    }

    public function destroy(Pasantia $pasantia, PasantiaDocumento $documento): JsonResponse
    {
        $this->documentos->eliminar($documento);

        return ApiResponse::ok(null, 'Documento quitado.');
    }
}
