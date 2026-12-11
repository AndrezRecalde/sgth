<?php

namespace App\Services\Helpdesk\Tickets;

use App\Contracts\Comunicacion\IdentidadInstitucionalServiceInterface;
use App\Enums\EstadoTicket;
use App\Exceptions\ReglaNegocioException;
use App\Models\Expediente\Servidor;
use App\Models\Helpdesk\Ticket;
use Barryvdh\DomPDF\Facade\Pdf;

/**
 * La constancia de atención técnica de un ticket (pedido del 2026-12-11): lo
 * que se atendió, a quién y quién lo atendió, con la firma de los dos. Es un
 * respaldo físico interno que TIC lleva a ciertos soportes: imprimirla no
 * cambia el ticket, ni confirma la solución en el sistema.
 *
 * Se imprime desde que el ticket está resuelto, para que el técnico la lleve y
 * el servidor firme en el sitio.
 */
final class ConstanciaTicketService
{
    private const RELACIONES = [
        'categoria:id,nombre', 'problemaFrecuente:id,nombre', 'unidadTic:id,nombre', 'bien.tipo:id,nombre', 'bien.marca:id,nombre',
        'solicitante.unidadAdministrativa:id,nombre', 'solicitante.puesto.cargo', 'solicitante.contratoVigente.puesto.cargo',
        'resueltoPor.servidor.puesto.cargo', 'resueltoPor.servidor.contratoVigente.puesto.cargo',
    ];

    public function __construct(private readonly IdentidadInstitucionalServiceInterface $identidad) {}

    /** @return array{content: string, filename: string} */
    public function generar(Ticket $ticket): array
    {
        if (! in_array($ticket->estado, [EstadoTicket::RESUELTO, EstadoTicket::CERRADO], true) || ! $ticket->resuelto_en) {
            throw new ReglaNegocioException('La constancia se imprime cuando el ticket está resuelto: todavía no tiene una solución que firmar.');
        }

        $ticket->loadMissing(self::RELACIONES);
        $tecnico = $ticket->resueltoPor?->servidor;

        $pdf = Pdf::loadView('pdf.helpdesk.constancia-atencion', [
            'ticket'           => $ticket,
            'atendido'         => $this->persona($ticket->solicitante),
            'tecnico'          => $this->persona($tecnico) ?? ['nombre' => $ticket->resueltoPor?->nombre_completo, 'cedula' => null, 'cargo' => null],
            // El logo vigente el día que se resolvió, como el acta de préstamo (D3).
            ...$this->identidad->paraDocumento($ticket->resuelto_en),
        ])->setPaper('a4', 'portrait');

        return ['content' => $pdf->output(), 'filename' => "constancia-{$ticket->codigo_ticket}.pdf"];
    }

    /** @return array{nombre: string, cedula: ?string, cargo: ?string}|null */
    private function persona(?Servidor $s): ?array
    {
        if (! $s) {
            return null;
        }

        return [
            'nombre' => trim("{$s->nombre} {$s->apellido}"),
            'cedula' => $s->cedula,
            'cargo'  => $s->contratoVigente?->puesto?->cargo?->nombre ?? $s->puesto?->cargo?->nombre,
        ];
    }
}
