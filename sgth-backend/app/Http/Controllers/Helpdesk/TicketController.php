<?php

namespace App\Http\Controllers\Helpdesk;

use App\Contracts\Helpdesk\TicketEstadoServiceInterface;
use App\Contracts\Helpdesk\TicketServiceInterface;
use App\Enums\EstadoBien;
use App\Enums\MotivoBaja;
use App\Enums\Permiso;
use App\Enums\PrioridadTicket;
use App\Enums\TipoSoporte;
use App\Http\Controllers\Controller;
use App\Http\Requests\Helpdesk\CrearTicketRequest;
use App\Http\Requests\Helpdesk\RegistrarActividadRequest;
use App\Http\Resources\Helpdesk\TicketResource;
use App\Http\Responses\ApiResponse;
use App\Models\Helpdesk\Ticket;
use App\Services\Helpdesk\Tickets\ConstanciaTicketService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Los tickets de la mesa de ayuda (fase 3.1). El alcance lo pone
 * `TicketPolicy` (y `Ticket::scopeVisiblesPara` en el listado) y el trámite,
 * `TicketEstadoService`: cada paso es una acción con su nombre y no un
 * «cambiar estado» que aceptaba cualquier texto.
 */
final class TicketController extends Controller
{
    public function __construct(
        private readonly TicketServiceInterface $tickets,
        private readonly TicketEstadoServiceInterface $estados,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Ticket::class);
        // El rango por fecha de apertura (2026-12-12): que sean fechas y en orden.
        $request->validate([
            'desde' => ['nullable', 'date'],
            'hasta' => ['nullable', 'date', 'after_or_equal:desde'],
            // La atención a usuarios o las actividades relevantes (2026-12-14).
            'tipo'  => ['nullable', Rule::in(['atencion', Ticket::ACTIVIDAD_RELEVANTE])],
        ], [], ['desde' => 'desde', 'hasta' => 'hasta', 'tipo' => 'tipo']);
        $pagina = $this->tickets->listar($request->user(), $request->query());

        return ApiResponse::paginadoDe($pagina, TicketResource::collection($pagina->getCollection())->resolve($request), 'Tickets.');
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $ticket = $this->tickets->obtener($id);
        $this->authorize('view', $ticket);

        return ApiResponse::ok($this->paraQuienMira($request, $ticket), 'Detalle del ticket.');
    }

    /** La constancia de atención técnica, para imprimir y firmar (2026-12-11). */
    public function constancia(int $id, ConstanciaTicketService $constancias): Response
    {
        $ticket = Ticket::findOrFail($id);
        $this->authorize('imprimirConstancia', $ticket);
        $pdf = $constancias->generar($ticket);

        return response($pdf['content'], 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . $pdf['filename'] . '"',
        ]);
    }

    public function store(CrearTicketRequest $request): JsonResponse
    {
        $this->authorize('create', Ticket::class);
        $ticket = $this->tickets->crear($request->user(), $request->safe()->except('archivo'), $request->file('archivo'));

        return ApiResponse::created(new TicketResource($ticket), "Ticket {$ticket->codigo_ticket} registrado.");
    }

    /** Una actividad relevante que el Jefe de TIC le pidió a quien la registra (2026-12-14). */
    public function registrarActividad(RegistrarActividadRequest $request): JsonResponse
    {
        $ticket = $this->tickets->registrarActividad($request->user(), $request->safe()->except('archivo'), $request->file('archivo'));

        return ApiResponse::created(new TicketResource($ticket), "Actividad relevante {$ticket->codigo_ticket} registrada.");
    }

    /** Los contadores de las pestañas de la bandeja de TIC. */
    public function resumen(Request $request): JsonResponse
    {
        return ApiResponse::ok($this->tickets->resumen($request->user()), 'Tickets por pestaña.');
    }

    /** Las categorías, prioridades, subunidades de TIC y técnicos para los formularios. */
    public function catalogos(Request $request): JsonResponse
    {
        return ApiResponse::ok($this->tickets->catalogos($request->user()), 'Catálogos de la mesa de ayuda.');
    }

    public function asignar(Request $request, Ticket $ticket): JsonResponse
    {
        $this->authorize('asignar', $ticket);
        $datos = $request->validate([
            'tecnico_id'    => ['nullable', 'integer'],
            'unidad_tic_id' => ['nullable', 'integer', Rule::exists('unidades_administrativas', 'id')],
            'prioridad'     => ['nullable', Rule::enum(PrioridadTicket::class)],
        ], [], ['tecnico_id' => 'técnico', 'unidad_tic_id' => 'subunidad de TIC']);

        return $this->respuesta($request, $this->estados->asignar($ticket, $datos), 'Ticket asignado.');
    }

    public function tomar(Request $request, Ticket $ticket): JsonResponse
    {
        $this->authorize('atender', $ticket);

        return $this->respuesta($request, $this->estados->tomar($ticket, $request->user()), 'Ticket en proceso.');
    }

    public function pedirInformacion(Request $request, Ticket $ticket): JsonResponse
    {
        $this->authorize('atender', $ticket);
        $datos = $request->validate(['pregunta' => ['required', 'string', 'min:5', 'max:2000']], [], ['pregunta' => 'pregunta']);

        return $this->respuesta($request, $this->estados->pedirInformacion($ticket, $request->user(), $datos['pregunta']), 'Se pidió información al usuario.');
    }

    public function resolver(Request $request, Ticket $ticket): JsonResponse
    {
        $this->authorize('atender', $ticket);
        $datos = $request->validate([
            'solucion'                => ['required', 'string', 'min:10', 'max:5000'],
            // Qué hizo TIC (2026-12-19): obligatorio y sin valor por defecto. Los
            // de mantenimiento lo dejan en la ficha del equipo. La entrega de
            // consumibles, solo en un pedido de consumibles (lo comprueba el servicio).
            'tipo_soporte'            => ['required', Rule::enum(TipoSoporte::class)],
            // Solo con un mantenimiento: cómo queda el equipo.
            'estado_equipo'           => ['nullable', Rule::enum(EstadoBien::class)->only([
                EstadoBien::DISPONIBLE, EstadoBien::EN_USO, EstadoBien::EN_MANTENIMIENTO, EstadoBien::EN_GARANTIA,
            ])],
            // El de hardware sin equipo: el que se atendió, o por qué no es uno del inventario.
            'bien_informatico_id'     => ['nullable', 'integer'],
            'motivo_sin_equipo'       => ['nullable', 'string', 'min:5', 'max:300'],
            // El equipo que no tiene arreglo (2026-12-16): la baja se propone al
            // resolver, con lo mismo que pide la ficha del equipo.
            'proponer_baja'           => ['nullable', 'boolean'],
            'baja_motivo'             => ['exclude_unless:proponer_baja,true', 'required', Rule::enum(MotivoBaja::class)],
            'baja_diagnostico'        => ['exclude_unless:proponer_baja,true', 'required', 'string', 'min:20', 'max:3000'],
            'baja_recomendacion'      => ['exclude_unless:proponer_baja,true', 'nullable', 'string', 'max:2000'],
        ], ['tipo_soporte.required' => 'Elija el tipo de soporte que dio.'], [
            'solucion' => 'solución', 'tipo_soporte' => 'tipo de soporte', 'estado_equipo' => 'estado en que queda el equipo',
            'bien_informatico_id' => 'equipo', 'motivo_sin_equipo' => 'motivo',
            'baja_motivo' => 'motivo de la baja', 'baja_diagnostico' => 'diagnóstico técnico', 'baja_recomendacion' => 'recomendación',
        ]);
        // Proponer una baja es trabajo de inventario, como desde la ficha.
        abort_if(
            ! empty($datos['proponer_baja'])
                && ! $request->user()->canAny([Permiso::OPERAR_INVENTARIO_TI->value, Permiso::GESTIONAR_INVENTARIO_TI->value]),
            403,
            'Usted no propone bajas de equipos: lo hace quien trabaja el inventario de TIC.',
        );

        $mensaje = ! empty($datos['proponer_baja']) ? 'Ticket resuelto; la baja del equipo queda esperando la aprobación del jefe de TIC.' : 'Ticket resuelto.';

        return $this->respuesta($request, $this->estados->resolver($ticket, $request->user(), $datos), $mensaje);
    }

    public function confirmar(Request $request, Ticket $ticket): JsonResponse
    {
        $this->authorize('responderComoSolicitante', $ticket);
        $datos = $request->validate([
            'calificacion' => ['nullable', 'integer', 'min:1', 'max:5'],
            'comentario'   => ['nullable', 'string', 'max:1000'],
        ], [], ['calificacion' => 'calificación']);

        return $this->respuesta($request, $this->estados->confirmar($ticket, $datos['calificacion'] ?? null, $datos['comentario'] ?? null), 'Gracias: el ticket quedó cerrado.');
    }

    public function reabrir(Request $request, Ticket $ticket): JsonResponse
    {
        $this->authorize('responderComoSolicitante', $ticket);
        $datos = $request->validate(['motivo' => ['required', 'string', 'min:5', 'max:1000']], [], ['motivo' => 'qué sigue fallando']);

        return $this->respuesta($request, $this->estados->reabrir($ticket, $request->user(), $datos['motivo']), 'Ticket reabierto.');
    }

    public function escalar(Request $request, Ticket $ticket): JsonResponse
    {
        $this->authorize('atender', $ticket);
        $datos = $request->validate([
            'nivel'      => ['required', 'integer', 'in:2,3'],
            'motivo'     => ['required', 'string', 'min:5', 'max:1000'],
            'tecnico_id' => ['nullable', 'integer'],
        ], [], ['tecnico_id' => 'técnico']);

        // Quien no reparte escala de vuelta al coordinador, que decide quién
        // sigue (mesa de ayuda centralizada, 2026-11-06).
        if (! empty($datos['tecnico_id']) && ! $request->user()->can(Permiso::ASIGNAR_TICKET->value)) {
            throw ValidationException::withMessages([
                'tecnico_id' => 'El ticket vuelve al coordinador de la mesa de ayuda: él decide quién sigue.',
            ]);
        }

        return $this->respuesta($request, $this->estados->escalar($ticket, (int) $datos['nivel'], $datos['motivo'], $datos['tecnico_id'] ?? null), 'Ticket escalado.');
    }

    public function anular(Request $request, Ticket $ticket): JsonResponse
    {
        $this->authorize('anular', $ticket);
        $datos = $request->validate(['motivo' => ['required', 'string', 'min:5', 'max:500']], [], ['motivo' => 'motivo de la anulación']);

        return $this->respuesta($request, $this->estados->anular($ticket, $request->user(), $datos['motivo']), 'Ticket anulado.');
    }

    public function vincularBien(Request $request, Ticket $ticket): JsonResponse
    {
        $this->authorize('atender', $ticket);
        $datos = $request->validate(['bien_informatico_id' => ['nullable', 'integer']], [], ['bien_informatico_id' => 'equipo']);

        return $this->respuesta($request, $this->estados->vincularBien($ticket, $datos['bien_informatico_id'] ?? null), 'Equipo vinculado al ticket.');
    }

    /** Corregir la categoría de un ticket mal clasificado; el motivo queda en la línea de tiempo. */
    public function cambiarCategoria(Request $request, Ticket $ticket): JsonResponse
    {
        $this->authorize('atender', $ticket);
        $datos = $request->validate([
            'categoria_id' => ['required', 'integer'],
            'motivo'       => ['required', 'string', 'min:5', 'max:500'],
        ], [], ['categoria_id' => 'categoría', 'motivo' => 'motivo']);

        return $this->respuesta($request, $this->estados->cambiarCategoria($ticket, (int) $datos['categoria_id'], trim($datos['motivo'])), 'Categoría cambiada.');
    }

    private function respuesta(Request $request, Ticket $ticket, string $mensaje): JsonResponse
    {
        return ApiResponse::ok($this->paraQuienMira($request, $ticket), $mensaje);
    }

    /** Las notas internas son la conversación entre quienes atienden: el solicitante no las recibe. */
    private function paraQuienMira(Request $request, Ticket $ticket): TicketResource
    {
        if ($ticket->relationLoaded('comentarios') && ! $request->user()->can('verNotasInternas', $ticket)) {
            $ticket->setRelation('comentarios', $ticket->comentarios->where('es_interno', false)->values());
        }

        return new TicketResource($ticket);
    }
}
