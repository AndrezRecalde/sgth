<?php

namespace App\Services\Helpdesk\Tickets;

use App\Enums\EstadoTicket;
use App\Exceptions\ReglaNegocioException;
use App\Models\Helpdesk\Ticket;
use App\Services\Helpdesk\Sla\SlaTicket;
use Illuminate\Support\Facades\DB;

/**
 * El paso de un ticket de un estado a otro, que comparten el trámite de TIC
 * (`TicketEstadoService`) y el del proveedor (`EscalamientoProveedorService`):
 * bloquea el ticket, comprueba que la transición exista, aplica el cambio, lo
 * anota con quién, cuándo y por qué, y avisa por correo después de confirmar.
 */
final class TransicionTicket
{
    /** De qué estado se puede pasar a cuáles. */
    public const TRANSICIONES = [
        'abierto'           => ['asignado', 'en_proceso', 'anulado'],
        'asignado'          => ['asignado', 'en_proceso', 'abierto', 'por_proveedor', 'anulado'],
        'en_proceso'        => ['pendiente_usuario', 'resuelto', 'asignado', 'abierto', 'por_proveedor', 'anulado'],
        'pendiente_usuario' => ['en_proceso', 'resuelto', 'anulado'],
        // Con el proveedor (§4.9): lo recibe el administrador o lo devuelve; el
        // veredicto lo resuelve o lo devuelve al técnico.
        'por_proveedor'     => ['con_proveedor', 'asignado', 'anulado'],
        'con_proveedor'     => ['resuelto', 'asignado', 'anulado'],
        'resuelto'          => ['cerrado', 'asignado', 'abierto'],
        'cerrado'           => [],
        'anulado'           => [],
    ];

    public function __construct(
        private readonly TicketCarga $carga,
        private readonly SlaTicket $sla,
        private readonly AvisoTicketService $avisos,
    ) {}

    /**
     * `$cambio` devuelve el detalle del historial. Un ticket con el proveedor
     * sale de ahí solo por el trámite del proveedor (`$delProveedor`) o
     * anulado: ni reasignarlo ni escalarlo de nivel se salta al administrador
     * del contrato.
     */
    public function pasar(Ticket $ticket, EstadoTicket $destino, callable $cambio, ?string $aviso = null, bool $delProveedor = false): Ticket
    {
        DB::transaction(function () use ($ticket, $destino, $cambio, $delProveedor) {
            $t = Ticket::lockForUpdate()->findOrFail($ticket->id);
            $anterior = $t->estado;

            if (($anterior->conElProveedor() || $destino->conElProveedor()) && ! $delProveedor && $destino !== EstadoTicket::ANULADO) {
                throw new ReglaNegocioException(
                    "El ticket {$t->codigo_ticket} está con el proveedor: lo recibe, lo devuelve o lo cierra el administrador del contrato."
                );
            }
            if (! in_array($destino->value, self::TRANSICIONES[$anterior->value], true)) {
                throw new ReglaNegocioException(
                    "El ticket {$t->codigo_ticket} está " . mb_strtolower($anterior->etiqueta()) . ': no puede pasar a ' . mb_strtolower($destino->etiqueta()) . '.'
                );
            }

            $detalle = $cambio($t);
            // La primera vez que tiene dueño: asignado, o tomado por quien
            // reparte. Reasignar no la cambia (2026-11-06).
            if ($t->tecnico_id && ! $t->asignado_en) {
                $t->forceFill(['asignado_en' => now()]);
            }
            // Esperando al usuario o con el proveedor, el reloj del SLA se
            // detiene (4.3, §4.8). Del proveedor a TIC, vuelve a correr.
            if ($anterior->pausaElSla() && ! $destino->pausaElSla()) {
                $this->sla->reanudar($t);
            } elseif ($destino->pausaElSla() && ! $anterior->pausaElSla()) {
                $this->sla->pausar($t);
            }
            $t->update(['estado' => $destino]);
            $this->carga->anotar($t, $anterior, $detalle);
        });

        $resultado = $this->carga->cargar($ticket->id);
        // Después de confirmar: un correo no sale de un cambio que se deshizo.
        if ($aviso) {
            $this->avisos->enviar($resultado, $aviso);
        }

        return $resultado;
    }
}
