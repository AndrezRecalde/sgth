<?php

namespace App\Http\Controllers\Pasantias;

use App\Contracts\Comunicacion\IdentidadInstitucionalServiceInterface;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Pasantias\Pasantia;
use App\Services\Estructura\DependenciaDelDocumento;
use App\Services\Pasantias\AsistenciaPasantia;
use App\Services\Pasantias\ConvenioOficioPasantia;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * El convenio individual y el oficio de aceptación de una pasantía
 * (docs/diseno-pasantias.md, 6.9; anexos A y B). Los genera Talento Humano:
 * el convenio, en PDF para imprimir y firmar; el oficio, como texto para
 * Quipux y como borrador en PDF (DU6).
 */
class ConvenioOficioPasantiaController extends Controller
{
    public function __construct(
        private ConvenioOficioPasantia $documentos,
        private IdentidadInstitucionalServiceInterface $identidad,
        private DependenciaDelDocumento $dependencias,
    ) {
    }

    /** El texto del oficio y lo que les falta a los dos documentos. */
    public function show(Pasantia $pasantia): JsonResponse
    {
        $oficio = $this->documentos->oficio($pasantia);

        return ApiResponse::ok([
            'oficio'   => [
                'asunto'       => $oficio['asunto'],
                'destinatario' => $oficio['destinatario'],
                'texto'        => $oficio['texto'],
                'numero_quipux' => $pasantia->oficio_aceptacion_quipux,
                'faltan'       => $oficio['faltan'],
            ],
            'convenio' => ['faltan' => $this->documentos->convenio($pasantia)['faltan']],
        ], 'Convenio individual y oficio de aceptación.');
    }

    public function convenio(Pasantia $pasantia): Response
    {
        // Primero el documento: comprueba la pasantía y carga lo que usa.
        $convenio = $this->documentos->convenio($pasantia);

        return $this->pdf('pdf.pasantias.convenio-individual', ['convenio' => $convenio],
            "convenio-individual_{$pasantia->pasante->numero_documento}.pdf");
    }

    public function oficio(Pasantia $pasantia): Response
    {
        $oficio = $this->documentos->oficio($pasantia);

        return $this->pdf('pdf.pasantias.oficio-aceptacion', [
            'oficio' => $oficio,
            'fecha'  => AsistenciaPasantia::fechaEnLetras(now()),
        ], "borrador-oficio-aceptacion_{$pasantia->pasante->numero_documento}.pdf");
    }

    /** @param array<string, mixed> $datos */
    private function pdf(string $vista, array $datos, string $nombre): Response
    {
        $pdf = app('dompdf.wrapper')
            ->setPaper('a4', 'portrait')
            ->loadView($vista, [
                ...$datos,
                ...$this->identidad->paraDocumento(now()),
                'dependencia' => $this->dependencias->talentoHumano(),
            ]);

        // Sin el subconjunto, DejaVu pesa cerca de 1 MB por PDF (hallazgo del #665).
        $pdf->getDomPDF()->getOptions()->setIsFontSubsettingEnabled(true);

        return $pdf->download($nombre);
    }
}
