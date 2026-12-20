<?php

namespace App\Mail\Helpdesk;

use App\Mail\Concerns\AvisoEnCola;
use App\Models\Helpdesk\Ticket;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Los avisos de la mesa de ayuda (docs/diseno-subsistema-tic.md, 6; fase 3.5):
 * al técnico cuando le asignan, le escalan o le reabren un ticket; al
 * solicitante cuando TIC le pregunta algo o le resuelve el ticket. Las
 * alertas del SLA van aparte, en `TicketSlaMail`.
 *
 * Con el proveedor (docs/diseno-mantenimientos-y-proveedor-tic.md, §4.3): al
 * administrador del contrato cuando le escalan un ticket, y al técnico cuando
 * vuelve sin que el proveedor lo resolviera.
 */
class TicketAvisoMail extends Mailable implements ShouldQueue
{
    use AvisoEnCola, Queueable, SerializesModels;

    public const AVISOS = [
        'asignado'  => 'Le asignaron un ticket',
        'reabierto' => 'Reabrieron un ticket suyo',
        'pendiente' => 'TIC necesita su respuesta',
        'resuelto'  => 'Su ticket está resuelto',
        'proveedor' => 'Un ticket necesita atención del proveedor',
        'volvio_proveedor' => 'Un ticket volvió del proveedor',
    ];

    public function __construct(public readonly Ticket $ticket, public readonly string $aviso)
    {
        $this->afterCommit();
    }

    protected function contextoDelAviso(): array
    {
        return ['ticket' => $this->ticket->codigo_ticket, 'aviso' => $this->aviso];
    }

    /** A quien atiende en TIC (el técnico, o el administrador del contrato), o al solicitante. */
    public function paraTic(): bool
    {
        return in_array($this->aviso, ['asignado', 'reabierto', 'proveedor', 'volvio_proveedor'], true);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: self::AVISOS[$this->aviso] . ": {$this->ticket->codigo_ticket} — Mesa de ayuda de TIC");
    }

    public function content(): Content
    {
        $t = $this->ticket;
        $s = $t->solicitante;
        $base = rtrim((string) config('app.frontend_url'), '/');
        $ultimaPregunta = $this->aviso === 'pendiente'
            ? $t->comentarios()->where('es_interno', false)->latest('id')->value('comentario')
            : null;
        // El último escalamiento: el que se avisa, o el que acaba de volver.
        $escalamiento = in_array($this->aviso, ['proveedor', 'volvio_proveedor'], true)
            ? $t->escalamientos()->with('contrato')->first()
            : null;
        $contrato = $escalamiento?->contrato;
        $bien = $escalamiento ? $t->bien()->with('tipo:id,nombre', 'marca:id,nombre')->first() : null;

        return new Content(
            markdown: 'mail.helpdesk.aviso',
            with: [
                'aviso'       => $this->aviso,
                'titulo'      => self::AVISOS[$this->aviso],
                'folio'       => $t->codigo_ticket,
                'asunto'      => $t->asunto,
                'solicitante' => $s ? trim("{$s->nombre} {$s->apellido}") : '',
                'tecnico'     => $t->tecnico?->nombre_completo,
                'prioridad'   => $t->prioridad->etiqueta(),
                'vence'       => $t->fecha_vencimiento_sla?->format('d/m/Y H:i'),
                'solucion'    => $t->solucion,
                'pregunta'    => $ultimaPregunta,
                'requerimiento' => $escalamiento?->numero,
                'contrato'    => $contrato ? collect([$contrato->tipo_contrato?->etiqueta(), $contrato->proceso])->filter()->implode(' · ') : null,
                'proveedor'   => $contrato?->proveedor,
                'equipo'      => $bien ? collect([$bien->codigo_institucional, $bien->tipo?->nombre, $bien->marca?->nombre, $bien->modelo])->filter()->implode(' · ') : null,
                'diagnostico' => $escalamiento?->diagnostico,
                'motivo'      => $escalamiento?->motivo_devolucion
                    ?? ($escalamiento?->veredicto ? "{$escalamiento->veredicto->etiqueta()}: {$escalamiento->resolucion_proveedor}" : null),
                'url'         => $this->paraTic() ? "{$base}/tic/tickets/{$t->id}" : "{$base}/portal/mis-tickets/{$t->id}",
            ],
        );
    }
}
