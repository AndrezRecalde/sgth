<?php

namespace App\Http\Controllers\Pasantias;

use App\Enums\TipoCertificadoPasantia;
use App\Http\Controllers\Controller;
use App\Http\Requests\Pasantias\EmitirCertificadoPasantiaRequest;
use App\Http\Resources\Pasantias\EmisionCertificadoPasantiaResource;
use App\Http\Responses\ApiResponse;
use App\Models\Pasantias\EmisionCertificadoPasantia;
use App\Models\Pasantias\Pasantia;
use App\Services\Pasantias\CertificadoPasantiaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * El certificado de culminación y la constancia de horas
 * (docs/diseno-pasantias.md, 6.7). Los emite Talento Humano; los ve y los
 * descarga quien tenga `ver-pasantias`.
 */
class CertificadoPasantiaController extends Controller
{
    public function __construct(private CertificadoPasantiaService $certificados)
    {
    }

    /** Qué corresponde emitir, quién firmaría hoy y lo que ya se emitió. */
    public function show(Request $request, Pasantia $pasantia): JsonResponse
    {
        return ApiResponse::ok($this->datos($pasantia, $request), 'Certificado de la pasantía.');
    }

    public function emitir(EmitirCertificadoPasantiaRequest $request, Pasantia $pasantia): JsonResponse
    {
        $emision = $this->certificados->emitir($pasantia, $request->validated('actividades'), $request->user()->id);
        $emision->load('emitidoPor.servidor');
        $emitido = $emision->tipo === TipoCertificadoPasantia::CERTIFICADO ? 'emitido' : 'emitida';

        return ApiResponse::ok(
            ['emision' => (new EmisionCertificadoPasantiaResource($emision))->resolve($request)],
            "{$emision->tipo->titulo()} {$emitido} con el código {$emision->codigo}.",
        );
    }

    /** El PDF de una emisión, siempre con lo que decía el día que se emitió. */
    public function descargar(Pasantia $pasantia, EmisionCertificadoPasantia $emision): Response|JsonResponse
    {
        if ($emision->pasantia_id !== $pasantia->id) {
            return ApiResponse::error('Ese documento no es de esta pasantía.', null, 404);
        }

        return response($this->certificados->pdf($emision), 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$this->certificados->nombreArchivo($emision).'"',
        ]);
    }

    /**
     * `firmante.motivo` dice por qué no hay quien firme; sin firmante no se
     * emite, y la pantalla no ofrece el botón.
     *
     * @return array{tipo: ?string, titulo: ?string, motivo: string, actividades_sugeridas: string, firmante: array{nombre: ?string, cargo: string, motivo: ?string}, emisiones: list<array<string, mixed>>}
     */
    private function datos(Pasantia $pasantia, Request $request): array
    {
        $disponible = $this->certificados->disponible($pasantia);
        $firmante = $this->certificados->firmanteDeHoy();
        $emisiones = $pasantia->emisiones()->with('emitidoPor.servidor')->get();

        return [
            'tipo'                  => $disponible['tipo']?->value,
            'titulo'                => $disponible['tipo']?->titulo(),
            'motivo'                => $disponible['motivo'],
            'actividades_sugeridas' => $disponible['tipo'] ? $this->certificados->actividadesSugeridas($pasantia) : '',
            'firmante'              => [
                'nombre' => $firmante['nombre'],
                'cargo'  => $firmante['cargo'],
                'motivo' => $firmante['motivo'],
            ],
            'emisiones'             => EmisionCertificadoPasantiaResource::collection($emisiones)->resolve($request),
        ];
    }
}
