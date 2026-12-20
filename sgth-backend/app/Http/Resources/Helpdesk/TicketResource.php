<?php

namespace App\Http\Resources\Helpdesk;

use App\Models\Helpdesk\Ticket;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Un ticket: quién lo abrió, qué pasa, quién lo atiende y su trámite. Las
 * notas internas y lo del proveedor solo llegan si quien mira puede leerlas
 * (`para`, antes de armar el recurso).
 *
 * @mixin \App\Models\Helpdesk\Ticket
 */
class TicketResource extends JsonResource
{
    /**
     * El ticket para quien lo pide. Las notas internas son la conversación
     * entre quienes atienden; el diagnóstico de TIC, el administrador del
     * contrato y la resolución del proveedor, también (§4.5): el solicitante
     * ve la etapa, sin nombres.
     */
    public static function para(Request $request, Ticket $ticket): self
    {
        $user = $request->user();
        if ($ticket->relationLoaded('comentarios') && ! $user->can('verNotasInternas', $ticket)) {
            $ticket->setRelation('comentarios', $ticket->comentarios->where('es_interno', false)->values());
        }
        if ($ticket->relationLoaded('escalamientos') && ! $user->can('verDelProveedor', $ticket)) {
            $ticket->unsetRelation('escalamientos');
        }

        return new self($ticket);
    }

    public function toArray(Request $request): array
    {
        $persona = fn (string $relacion) => $this->whenLoaded($relacion, fn () => $this->{$relacion}?->nombre_completo);

        return [
            'id'                  => $this->id,
            'folio'               => $this->codigo_ticket,
            'estado'              => $this->estado->value,
            'estado_etiqueta'     => $this->estado->etiqueta(),
            'prioridad'           => $this->prioridad->value,
            'prioridad_etiqueta'  => $this->prioridad->etiqueta(),
            'canal'               => $this->canal->value,
            'tipo_ticket'         => $this->tipo_ticket,
            // Lo que el Jefe de TIC le pidió al técnico (2026-12-14): cuándo, y su referencia.
            'es_actividad_relevante' => $this->esActividadRelevante(),
            'pedido'              => $this->esActividadRelevante() ? [
                'referencia'     => $this->referencia_pedido,
                'fecha'          => $this->pedido_en?->toDateString(),
            ] : null,
            // Qué hizo TIC (2026-12-19): lo elige el técnico al resolver. Null
            // en los abiertos y en los resueltos antes de existir: «Sin clasificar».
            'tipo_soporte'        => $this->tipo_soporte?->value,
            'tipo_soporte_etiqueta' => $this->tipo_soporte?->etiqueta(),
            'nivel'               => $this->nivel,
            'asunto'              => $this->asunto,
            'descripcion'         => $this->descripcion,
            'solucion'            => $this->solucion,
            'reabierto_veces'     => $this->reabierto_veces,
            'motivo_anulacion'    => $this->motivo_anulacion,
            'created_at'          => $this->created_at,
            'resuelto_en'         => $this->resuelto_en,
            'fecha_cierre'        => $this->fecha_cierre,
            'anulado_en'          => $this->anulado_en,
            // El SLA (fase 3.2), en horas hábiles.
            'sla'                 => [
                'estado'               => $this->estadoSla(),
                'respuesta_horas'      => $this->sla_respuesta_horas,
                'resolucion_horas'     => $this->sla_resolucion_horas,
                'vence_respuesta_en'   => $this->vence_respuesta_en,
                'primera_respuesta_en' => $this->primera_respuesta_en,
                'vence_en'             => $this->fecha_vencimiento_sla,
                'pausado_desde'        => $this->pausado_desde,
                'vencido_en'           => $this->sla_vencido_en,
            ],
            'solicitante_id'      => $this->solicitante_id,
            'tecnico_id'          => $this->tecnico_id,
            'categoria'           => $this->whenLoaded('categoria', fn () => $this->categoria ? [
                'id' => $this->categoria->id, 'nombre' => $this->categoria->nombre, 'es_hardware' => $this->categoria->es_hardware,
                // El de consumibles genera la solicitud a bodega (5.4c).
                'es_consumibles' => (bool) $this->categoria->es_consumibles,
                // La pista del tipo de soporte al resolver (2026-12-19).
                'tipo_soporte_sugerido' => $this->categoria->tipo_soporte_sugerido?->value,
            ] : null),
            'solicitante'         => $this->whenLoaded('solicitante', fn () => $this->solicitante ? [
                'id' => $this->solicitante->id, 'cedula' => $this->solicitante->cedula,
                'nombre' => trim("{$this->solicitante->apellido} {$this->solicitante->nombre}"),
                'unidad' => $this->solicitante->unidadAdministrativa?->acronimo ?? $this->solicitante->unidadAdministrativa?->nombre,
            ] : null),
            'unidad_tic'          => $this->whenLoaded('unidadTic', fn () => $this->unidadTic ? ['id' => $this->unidadTic->id, 'nombre' => $this->unidadTic->nombre] : null),
            'tecnico'             => $this->whenLoaded('tecnico', fn () => $this->tecnico ? ['id' => $this->tecnico->id, 'nombre' => $this->tecnico->nombre_completo] : null),
            // Resuelto sin un equipo del inventario: por qué (2026-11-05).
            'motivo_sin_equipo'   => $this->motivo_sin_equipo,
            // En la bandeja, junto al estado (§4.1): «Subasta Inversa Electrónica · SIE-GADPE-018-2021».
            'contrato_proveedor'  => $this->whenLoaded('escalamientoAbierto', fn () => $this->escalamientoAbierto?->contrato ? [
                'proceso'                => $this->escalamientoAbierto->contrato->proceso,
                'tipo_contrato_etiqueta' => $this->escalamientoAbierto->contrato->tipo_contrato?->etiqueta(),
            ] : null),
            // En la ficha (§4.5): cada vez que fue al proveedor, del último al
            // primero, y si quien mira lo gestiona.
            'proveedor'           => $this->whenLoaded('escalamientos', fn () => [
                'puede_gestionar' => (bool) $request->user()?->can('gestionarProveedor', $this->resource),
                // La constancia también la imprime el administrador del contrato
                // (§4.7), que la pantalla no distingue por sus permisos.
                'puede_imprimir_constancia' => (bool) $request->user()?->can('imprimirConstancia', $this->resource),
                // Cada uno sabe de qué ticket es sin otra consulta (su requerimiento lo pregunta).
                'escalamientos'   => EscalamientoProveedorResource::collection($this->escalamientos->each->setRelation('ticket', $this->resource))->resolve($request),
            ]),
            'bien'                => $this->whenLoaded('bien', fn () => $this->bien ? [
                'id' => $this->bien->id, 'codigo_institucional' => $this->bien->codigo_institucional,
                'tipo' => $this->bien->tipo?->nombre, 'marca' => $this->bien->marca?->nombre, 'modelo' => $this->bien->modelo,
            ] : null),
            'registrado_por'      => $persona('registradoPor'),
            'resuelto_por'        => $persona('resueltoPor'),
            'anulado_por'         => $persona('anuladoPor'),
            'comentarios'         => ComentarioTicketResource::collection($this->whenLoaded('comentarios')),
            'historial'           => $this->whenLoaded('historial', fn () => $this->historial->map(fn ($h) => [
                'estado_anterior' => $h->estado_anterior?->value,
                'estado_nuevo'    => $h->estado_nuevo->value,
                'etiqueta'        => $h->estado_nuevo->etiqueta(),
                'usuario'         => $h->usuario?->nombre_completo,
                'detalle'         => $h->detalle,
                'fecha'           => $h->created_at,
            ])->values()),
            'encuesta'            => $this->whenLoaded('encuesta', fn () => $this->encuesta ? [
                'calificacion' => $this->encuesta->calificacion, 'comentarios' => $this->encuesta->comentarios,
            ] : null),
        ];
    }
}
