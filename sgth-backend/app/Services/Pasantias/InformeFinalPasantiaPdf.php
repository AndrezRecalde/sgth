<?php

namespace App\Services\Pasantias;

use App\Contracts\Comunicacion\IdentidadInstitucionalServiceInterface;
use App\Http\Resources\Pasantias\PasantiaResource;
use App\Models\Pasantias\EvaluacionPasantia;
use App\Models\Pasantias\Pasantia;
use App\Services\Estructura\DependenciaDelDocumento;
use App\Services\Estructura\FirmanteOrganigramaService;
use App\Support\CargoSegunGenero;
use Symfony\Component\HttpFoundation\Response;

/**
 * El «Informe final de la práctica» (docs/diseno-pasantias.md, 6.6): la
 * evaluación del tutor impresa, para su firma y la del jefe de la unidad. Es
 * el informe que la institución receptora debe emitir (Reglamento de Régimen
 * Académico, art. 44; Instructivo del Ministerio del Trabajo, art. 17).
 *
 * Se arma al descargarlo: el jefe es el de ese día, porque el papel lo firma
 * quien ocupe el cargo cuando se lo lleven.
 */
class InformeFinalPasantiaPdf
{
    public function __construct(
        private AsistenciaPasantia $asistencia,
        private FirmanteOrganigramaService $organigrama,
        private IdentidadInstitucionalServiceInterface $identidad,
        private DependenciaDelDocumento $dependencias,
    ) {
    }

    public function descargar(Pasantia $pasantia): Response
    {
        $pasantia->load([...PasantiaService::RELACIONES, 'meses', 'evaluacion.evaluador.puesto.cargo']);
        $evaluacion = $pasantia->evaluacion;
        $evaluador = $evaluacion->evaluador;
        $jefe = $this->organigrama->jefeDeUnidadEn($pasantia->unidad_administrativa_id, now()->toDateString());
        // Se imprime desde que hay evaluación, diez días antes del fin, y las
        // cifras salen solo de los meses confirmados: el papel dice cuáles
        // faltan (revisión del #768).
        $sinConfirmar = $this->asistencia->mesesSinConfirmar($pasantia);

        $pdf = app('dompdf.wrapper')
            ->setPaper('a4', 'portrait')
            ->loadView('pdf.pasantias.informe-final', [
                'pasantia'   => $pasantia,
                'evaluacion' => $evaluacion,
                'criterios'  => EvaluacionPasantia::CRITERIOS,
                'resumen'    => $this->asistencia->resumen($pasantia),
                'pendientes' => $sinConfirmar ? CierrePasantiaService::lista($sinConfirmar) : null,
                // Los cargos del catálogo traen su «/a»: se escriben con el
                // género de quien firma, y sin género quedan como están
                // (revisión de los PDF, M3; 2026-12-08).
                'tutor'      => [
                    'id'     => $evaluador?->id,
                    'nombre' => PasantiaResource::nombreDe($evaluador),
                    'cargo'  => CargoSegunGenero::escribir($evaluador?->puesto?->cargo?->nombre, $evaluador?->genero),
                ],
                'jefe'       => [
                    'id'       => $jefe['servidor']?->id,
                    'nombre'   => PasantiaResource::nombreDe($jefe['servidor']),
                    'cargo'    => CargoSegunGenero::escribir($jefe['cargo'], $jefe['servidor']?->genero),
                    'subrogado' => $jefe['subrogado'],
                    'encargo'  => $jefe['encargo'],
                ],
                ...$this->identidad->paraDocumento(now()),
                // Para el membrete de una pasantía sin unidad: el nombre de
                // Talento Humano en Estructura (revisión de los PDF, 2026-12-08).
                'dependenciaTalentoHumano' => $this->dependencias->talentoHumano(),
            ]);

        // Sin el subconjunto, DejaVu pesa cerca de 1 MB por PDF (hallazgo del #665).
        $pdf->getDomPDF()->getOptions()->setIsFontSubsettingEnabled(true);

        return $pdf->download("informe-final-practica-{$pasantia->pasante->numero_documento}.pdf");
    }
}
