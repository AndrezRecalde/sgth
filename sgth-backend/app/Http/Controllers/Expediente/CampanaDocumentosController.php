<?php

namespace App\Http\Controllers\Expediente;

use App\Enums\DocumentoDeIdentidad;
use App\Enums\EstadoCampanaDocumentos;
use App\Enums\RegimenLaboral;
use App\Exceptions\ReglaNegocioException;
use App\Exports\IncumplidosCampanaDocumentosExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Expediente\GuardarCampanaDocumentosRequest;
use App\Http\Resources\Expediente\CampanaDocumentosResource;
use App\Http\Responses\ApiResponse;
use App\Models\Expediente\CampanaDocumentos;
use App\Services\Expediente\DocumentosIdentidad\AvanceCampana;
use App\Services\Expediente\DocumentosIdentidad\CampanaDocumentosService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Las campañas con que Talento Humano pide la cédula y la papeleta a los
 * servidores (docs/diseno-actualizacion-documentos-identidad.md, 7.2). Las
 * abre, prorroga y cierra solo quien tiene `gestionar-campanas-documentos`
 * (D1).
 */
final class CampanaDocumentosController extends Controller
{
    public function __construct(
        private readonly CampanaDocumentosService $campanas,
        private readonly AvanceCampana $avance,
    ) {}

    public function index(): JsonResponse
    {
        return ApiResponse::ok(
            CampanaDocumentosResource::collection($this->campanas->listar()),
            'Campañas de documentos.'
        );
    }

    public function store(GuardarCampanaDocumentosRequest $request): JsonResponse
    {
        $campana = $this->campanas->crear($request->validated(), $request->user());

        return ApiResponse::created(
            new CampanaDocumentosResource($campana),
            $campana->estado() === EstadoCampanaDocumentos::ABIERTA
                ? 'Ya está abierta: los servidores ven el pedido en el Portal.'
                : 'Queda programada: abrirá el '.$campana->abre_el->format('d/m/Y').'.'
        );
    }

    public function show(int $campana): JsonResponse
    {
        return ApiResponse::ok(
            new CampanaDocumentosResource(CampanaDocumentos::with('creadaPor:id,usuario_ti')->findOrFail($campana)),
            'Campaña de documentos.'
        );
    }

    public function update(GuardarCampanaDocumentosRequest $request, int $campana): JsonResponse
    {
        $actualizada = $this->campanas->actualizar($campana, $request->validated());

        return ApiResponse::ok(
            new CampanaDocumentosResource($actualizada),
            $actualizada->estado() === EstadoCampanaDocumentos::ABIERTA
                ? 'Los servidores ya ven en el Portal el nombre y las instrucciones nuevas.'
                : 'Abrirá el '.$actualizada->abre_el->format('d/m/Y').'.'
        );
    }

    public function destroy(int $campana): JsonResponse
    {
        $this->campanas->eliminar($campana);

        return ApiResponse::ok(null, 'Se borró antes de abrir: ningún servidor la vio.');
    }

    public function prorrogar(Request $request, int $campana): JsonResponse
    {
        $datos = $request->validate([
            'cierra_el' => ['required', 'date'],
        ], [], ['cierra_el' => 'nueva fecha de cierre']);

        $prorrogada = $this->campanas->prorrogar($campana, $datos['cierra_el']);

        return ApiResponse::ok(
            new CampanaDocumentosResource($prorrogada),
            'Los servidores pueden entregar hasta el '.$prorrogada->cierra_el->format('d/m/Y').'.'
        );
    }

    public function cerrar(int $campana): JsonResponse
    {
        return ApiResponse::ok(
            new CampanaDocumentosResource($this->campanas->cerrar($campana)),
            'Ya no se entrega nada por el Portal. Lo que está por validar se sigue revisando.'
        );
    }

    /** Cómo va: de los alcanzados, quién entregó qué, por documento y por unidad. */
    public function avance(int $campana): JsonResponse
    {
        $campana = CampanaDocumentos::findOrFail($campana);

        return ApiResponse::ok([
            'campana' => new CampanaDocumentosResource($campana),
            'avance'  => $this->avance->detalle($campana),
        ], 'Avance de la campaña.');
    }

    /**
     * Quienes no entregaron todo lo pedido, en Excel (diseño, 7.2): uno por
     * persona y documento, con el motivo del último rechazo.
     */
    public function excel(int $campana): BinaryFileResponse
    {
        $campana = CampanaDocumentos::findOrFail($campana);

        if ($campana->estado() === EstadoCampanaDocumentos::PROGRAMADA) {
            throw new ReglaNegocioException('La campaña todavía no abre: no hay a quién listar.');
        }

        return Excel::download(
            new IncumplidosCampanaDocumentosExport(collect($this->avance->incumplidos($campana))),
            "campana_documentos_{$campana->id}_sin_entregar_".now()->format('Ymd_His').'.xlsx',
        );
    }

    /**
     * Lo que el formulario muestra mientras se llena: a cuántos alcanzaría,
     * cuántos no tienen cuenta en el Portal y con qué campañas se cruzaría.
     */
    public function vistaPrevia(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'tipos_documento'     => ['nullable', 'array'],
            'tipos_documento.*'   => [Rule::enum(DocumentoDeIdentidad::class)],
            'alcance'             => ['nullable', 'array:unidades,regimenes'],
            'alcance.unidades'    => ['nullable', 'array'],
            'alcance.unidades.*'  => ['integer'],
            'alcance.regimenes'   => ['nullable', 'array'],
            'alcance.regimenes.*' => [Rule::enum(RegimenLaboral::class)],
            'abre_el'             => ['nullable', 'date'],
            'cierra_el'           => ['nullable', 'date'],
            'excepto_id'          => ['nullable', 'integer'],
        ]);

        return ApiResponse::ok(
            $this->campanas->vistaPrevia($datos, isset($datos['excepto_id']) ? (int) $datos['excepto_id'] : null),
            'A quién alcanzaría.'
        );
    }
}
