<?php

namespace App\Http\Controllers\Helpdesk;

use App\Contracts\Helpdesk\EscalamientoProveedorServiceInterface;
use App\Enums\EstadoBien;
use App\Enums\VeredictoProveedor;
use App\Http\Controllers\Controller;
use App\Http\Resources\Helpdesk\TicketResource;
use App\Http\Responses\ApiResponse;
use App\Models\Helpdesk\EscalamientoProveedor;
use App\Models\Helpdesk\Ticket;
use App\Services\Helpdesk\Proveedor\RequerimientoProveedorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Escalar un ticket al proveedor de un contrato
 * (docs/diseno-mantenimientos-y-proveedor-tic.md, §4). Lo escala quien atiende
 * el ticket; lo reciben, lo devuelven y lo cierran el administrador del
 * contrato o el jefe de TIC (`TicketPolicy::gestionarProveedor`). El trámite,
 * en `EscalamientoProveedorService`; el requerimiento en PDF, en
 * `RequerimientoProveedorService`.
 */
final class EscalamientoProveedorController extends Controller
{
    public function __construct(private readonly EscalamientoProveedorServiceInterface $proveedor) {}

    /** Los contratos vigentes para el formulario de escalar, y el del equipo aunque haya vencido. */
    public function contratos(Request $request, Ticket $ticket): JsonResponse
    {
        $this->authorize('atender', $ticket);
        // El equipo que se elige en el formulario, si el ticket no tiene uno.
        $datos = $request->validate(['bien_informatico_id' => ['nullable', 'integer']], [], ['bien_informatico_id' => 'equipo']);

        return ApiResponse::ok(
            $this->proveedor->contratosPara($ticket->load('bien:id,contrato_vigencia_id'), isset($datos['bien_informatico_id']) ? (int) $datos['bien_informatico_id'] : null),
            'Contratos para escalar.',
        );
    }

    public function escalar(Request $request, Ticket $ticket): JsonResponse
    {
        $this->authorize('atender', $ticket);
        $datos = $request->validate([
            'contrato_vigencia_id' => ['required', 'integer'],
            'diagnostico'          => ['required', 'string', 'min:20', 'max:3000'],
            // Si el ticket todavía no lo tiene: el equipo que atenderá el proveedor.
            'bien_informatico_id'  => ['nullable', 'integer'],
        ], ['contrato_vigencia_id.required' => 'Elija el contrato con el que se escala al proveedor.'], [
            'contrato_vigencia_id' => 'contrato', 'diagnostico' => 'diagnóstico de TIC', 'bien_informatico_id' => 'equipo',
        ]);

        return $this->respuesta($request, $this->proveedor->escalar($ticket, $request->user(), $datos), 'Ticket escalado al proveedor: se avisó al administrador del contrato.');
    }

    public function recibir(Request $request, Ticket $ticket): JsonResponse
    {
        $this->authorize('gestionarProveedor', $ticket);

        return $this->respuesta($request, $this->proveedor->recibir($ticket, $request->user()), 'Ticket recibido: queda con el proveedor.');
    }

    public function devolver(Request $request, Ticket $ticket): JsonResponse
    {
        $this->authorize('gestionarProveedor', $ticket);
        $datos = $request->validate(['motivo' => ['required', 'string', 'min:10', 'max:1000']], [], ['motivo' => 'motivo de la devolución']);

        return $this->respuesta($request, $this->proveedor->devolver($ticket, $request->user(), trim($datos['motivo'])), 'Ticket devuelto a TIC: se avisó al técnico.');
    }

    public function veredicto(Request $request, Ticket $ticket): JsonResponse
    {
        $this->authorize('gestionarProveedor', $ticket);
        $datos = $request->validate([
            'veredicto'            => ['required', Rule::enum(VeredictoProveedor::class)],
            'resolucion_proveedor' => ['required', 'string', 'min:10', 'max:5000'],
            'atendido_en'          => ['required', 'date', 'before_or_equal:today'],
            // Quién atendió por la empresa: firma la constancia.
            'tecnico_proveedor'    => ['required_if:veredicto,atendido,reemplazado', 'nullable', 'string', 'max:150'],
            'informe'              => ['nullable', 'file', 'mimes:pdf', 'max:20480'],
            // Solo con el mantenimiento que deja: cómo queda el equipo.
            'estado_equipo'        => ['nullable', Rule::enum(EstadoBien::class)->only([
                EstadoBien::DISPONIBLE, EstadoBien::EN_USO, EstadoBien::EN_MANTENIMIENTO, EstadoBien::EN_GARANTIA,
            ])],
        ], [
            'veredicto.required'            => 'Elija lo que dijo el proveedor.',
            'tecnico_proveedor.required_if' => 'Indique quién atendió por el proveedor: firma la constancia.',
            'atendido_en.before_or_equal'   => 'La fecha de atención no puede ser posterior a hoy.',
        ], [
            'veredicto' => 'veredicto', 'resolucion_proveedor' => 'resolución del proveedor', 'atendido_en' => 'fecha de atención',
            'tecnico_proveedor' => 'técnico del proveedor', 'informe' => 'informe del proveedor', 'estado_equipo' => 'estado en que queda el equipo',
        ]);
        $resuelve = VeredictoProveedor::from($datos['veredicto'])->resuelve();
        $ticket = $this->proveedor->registrarVeredicto($ticket, $request->user(), collect($datos)->except('informe')->all(), $request->file('informe'));

        return $this->respuesta($request, $ticket, $resuelve
            ? 'Veredicto registrado: el ticket quedó resuelto y el mantenimiento del proveedor, en la ficha del equipo.'
            : 'Veredicto registrado: el ticket vuelve al técnico de TIC.');
    }

    /** El requerimiento de atención técnica para el proveedor, para imprimir y firmar (§4.7). */
    public function requerimiento(Ticket $ticket, EscalamientoProveedor $escalamiento, RequerimientoProveedorService $requerimientos): Response
    {
        $this->authorize('imprimirRequerimiento', [$ticket, $escalamiento]);
        $pdf = $requerimientos->generar($escalamiento);

        return response($pdf['content'], 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . $pdf['filename'] . '"',
        ]);
    }

    /** El informe técnico del proveedor (PDF). */
    public function informe(Ticket $ticket, EscalamientoProveedor $escalamiento): StreamedResponse|JsonResponse
    {
        $this->authorize('verDelProveedor', $ticket);
        $ruta = $this->proveedor->rutaInforme($escalamiento);
        if (! $ruta) {
            return ApiResponse::noEncontrado('El requerimiento no tiene informe del proveedor.');
        }

        return Storage::disk('local')->download($ruta, $escalamiento->informe_nombre ?? "informe-{$escalamiento->numero}.pdf");
    }

    private function respuesta(Request $request, Ticket $ticket, string $mensaje): JsonResponse
    {
        return ApiResponse::ok(TicketResource::para($request, $ticket), $mensaje);
    }
}
