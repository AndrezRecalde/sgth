<?php

namespace App\Services\Helpdesk\Tickets;

use App\Mail\Helpdesk\TicketAvisoMail;
use App\Models\Helpdesk\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Los correos del trámite de un ticket (fase 3.5). Al técnico, a su correo
 * de usuario; al solicitante, al institucional o, si no tiene, al personal;
 * al administrador del contrato, al correo de su cuenta (§4.3).
 * Van por la cola (`AvisoEnCola`): el paso no espera al servidor de correo.
 * Un correo que no sale no deshace el paso: el ticket ya está registrado y se
 * ve en el sistema.
 */
final class AvisoTicketService
{
    /** Devuelve si quedó en la cola; si sale o no, lo dice el registro. */
    public function enviar(Ticket $ticket, string $aviso): bool
    {
        $ticket->loadMissing('solicitante.usuario', 'tecnico.servidor');
        $correo = new TicketAvisoMail($ticket, $aviso);

        $direccion = $correo->paraTic()
            ? $ticket->tecnico?->email
            : ($ticket->solicitante?->usuario?->email ?: $ticket->solicitante?->correo_personal);

        return $this->encolar($direccion, $correo);
    }

    /** El ticket escalado a su contrato: necesita atención del proveedor. */
    public function alAdministrador(Ticket $ticket, User $administrador): bool
    {
        return $this->encolar($administrador->email, new TicketAvisoMail($ticket, 'proveedor'));
    }

    private function encolar(?string $direccion, TicketAvisoMail $correo): bool
    {
        if (! $direccion) {
            return false;
        }

        try {
            Mail::to($direccion)->queue($correo);

            return true;
        } catch (\Throwable $e) {
            Log::warning('No salió el aviso del ticket', ['ticket' => $correo->ticket->codigo_ticket, 'aviso' => $correo->aviso, 'motivo' => $e->getMessage()]);

            return false;
        }
    }
}
