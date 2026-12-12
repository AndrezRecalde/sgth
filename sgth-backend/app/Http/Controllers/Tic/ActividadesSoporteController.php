<?php

namespace App\Http\Controllers\Tic;

use App\Enums\Permiso;
use App\Exports\Tic\ReportesTicExcel;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Estructura\UnidadAdministrativa;
use App\Models\User;
use App\Services\Actividades\MisActividadesService;
use App\Services\Tic\ActividadesSoporteService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Las actividades de soporte técnico de una persona de TIC en un rango de
 * fechas (pedido del 2026-12-11), en pantalla, Excel o PDF con `formato`.
 * Cada uno ve las suyas; las de otro, quien tiene
 * `ver-actividades-soporte-todos` (jefe de TIC, admin-ti, coordinador).
 */
final class ActividadesSoporteController extends Controller
{
    public function __construct(private readonly ActividadesSoporteService $actividades) {}

    public function index(Request $request, MisActividadesService $informe): JsonResponse|BinaryFileResponse|Response
    {
        $datos = $request->validate([
            'desde'      => ['required', 'date'],
            'hasta'      => ['required', 'date', 'after_or_equal:desde'],
            'tecnico_id' => ['nullable', 'integer', 'exists:users,id'],
            'formato'    => ['nullable', Rule::in(['json', 'excel', 'pdf'])],
        ], [], ['desde' => 'desde', 'hasta' => 'hasta', 'tecnico_id' => 'técnico']);

        $desde = Carbon::parse($datos['desde'])->startOfDay();
        $hasta = Carbon::parse($datos['hasta'])->endOfDay();
        if ($desde->diffInDays($hasta) > 366) {
            throw ValidationException::withMessages(['hasta' => 'El informe cubre hasta un año.']);
        }

        $tecnico = $this->tecnicoPedido($request, $datos['tecnico_id'] ?? null);
        $reporte = $this->actividades->generar($tecnico, $desde, $hasta);
        $archivo = 'actividades-de-soporte-' . str($tecnico->nombre_completo)->slug() . "-{$reporte['desde']}-a-{$reporte['hasta']}";

        return match ($datos['formato'] ?? null) {
            'excel' => Excel::download(ReportesTicExcel::actividadesSoporte($reporte), "{$archivo}.xlsx"),
            'pdf'   => $this->pdf($informe, $tecnico, $reporte, $desde, $hasta, $archivo),
            default => ApiResponse::ok($reporte, 'Actividades de soporte técnico.'),
        };
    }

    /** De quién se puede elegir el informe: solo para quien ve a todos. */
    public function tecnicos(): JsonResponse
    {
        return ApiResponse::ok($this->actividades->tecnicos(), 'Técnicos de TIC.');
    }

    /** El propio, o el elegido si quien pide puede ver a todos. */
    private function tecnicoPedido(Request $request, ?int $tecnicoId): User
    {
        $usuario = $request->user();
        if ($tecnicoId === null || $tecnicoId === $usuario->id) {
            return $usuario;
        }
        abort_unless($usuario->can(Permiso::VER_ACTIVIDADES_SOPORTE_TODOS->value), 403, 'Solo puede ver sus propias actividades de soporte.');

        return User::with('servidor:id,nombre,apellido')->findOrFail($tecnicoId);
    }

    /**
     * El informe firmado, en la hoja membretada del informe de actividades del
     * Portal. Va al jefe de la Unidad de TIC y lo firman él y el técnico, no
     * el jefe de la unidad del técnico (pedido del 2026-12-11). Si el técnico
     * es el jefe de TIC, lo recibe el de la unidad de arriba.
     *
     * @param  array<string, mixed>  $reporte
     */
    private function pdf(MisActividadesService $informe, User $tecnico, array $reporte, Carbon $desde, Carbon $hasta, string $archivo): Response
    {
        $encabezado = $informe->encabezado($tecnico, 'La cuenta no está vinculada a un servidor: el informe firmado necesita su nombre y su cargo. Descárguelo en Excel.');
        $unidadTic = UnidadAdministrativa::where('codigo', (string) config('helpdesk.unidad_tic_codigo'))->value('id');
        $encabezado['jefe'] = $informe->firmaDeJefatura($encabezado['servidor'], $unidadTic, 'Jefe de la Unidad de TIC');

        $pdf = Pdf::loadView('pdf.tic.actividades-soporte', [
            ...$encabezado,
            'reporte' => $reporte,
            'periodo' => MisActividadesService::periodo($desde, $hasta),
            ...app(\App\Contracts\Comunicacion\IdentidadInstitucionalServiceInterface::class)->paraDocumento(),
        ])->setPaper('a4');

        // Sobre la línea del pie: de dónde salió y qué día, a la izquierda, y la
        // página a la derecha, como en el informe del Portal. Sin hora: el
        // informe no muestra horas en ninguna parte (pedido del 2026-12-11).
        $pdf->render();
        $dompdf = $pdf->getDomPDF();
        $fuente = $dompdf->getFontMetrics()->getFont('helvetica');
        $dompdf->getCanvas()->page_text(57, 774, 'Generado en el SGTH el ' . now()->format('d/m/Y'), $fuente, 7.5, [0.4, 0.4, 0.4]);
        $dompdf->getCanvas()->page_text(495, 774, 'Página {PAGE_NUM} de {PAGE_COUNT}', $fuente, 7.5, [0.4, 0.4, 0.4]);

        return $pdf->download("{$archivo}.pdf");
    }
}
