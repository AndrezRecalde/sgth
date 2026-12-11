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
 *
 * Lleva dos ejemplares iguales, uno para TIC y otro para el servidor, en una
 * sola hoja A4 con una línea para cortarla por la mitad. Lo que reportó el
 * servidor y la solución van completos: si no caben en media hoja, se achica
 * su letra; si ni así caben, sale un ejemplar por hoja. En una constancia que
 * se firma no se recorta nada.
 */
final class ConstanciaTicketService
{
    private const RELACIONES = [
        'categoria:id,nombre', 'problemaFrecuente:id,nombre', 'unidadTic:id,nombre', 'bien.tipo:id,nombre', 'bien.marca:id,nombre',
        'solicitante.unidadAdministrativa:id,nombre', 'resueltoPor.servidor',
    ];

    /**
     * La letra de lo que reportó el servidor y de la solución: la normal del
     * documento y dos pasos más chicos, hasta la mínima que se lee bien impresa.
     */
    private const LETRAS = ['8.6px', '8px', '7.4px'];

    public function __construct(private readonly IdentidadInstitucionalServiceInterface $identidad) {}

    /** @return array{content: string, filename: string} */
    public function generar(Ticket $ticket): array
    {
        if (! in_array($ticket->estado, [EstadoTicket::RESUELTO, EstadoTicket::CERRADO], true) || ! $ticket->resuelto_en) {
            throw new ReglaNegocioException('La constancia se imprime cuando el ticket está resuelto: todavía no tiene una solución que firmar.');
        }

        $ticket->loadMissing(self::RELACIONES);
        $tecnico = $ticket->resueltoPor?->servidor;

        $datos = [
            'ticket'   => $ticket,
            'atendido' => $this->persona($ticket->solicitante),
            'tecnico'  => $this->persona($tecnico) ?? ['nombre' => $ticket->resueltoPor?->nombre_completo, 'cedula' => null],
            // El logo vigente el día que se resolvió, como el acta de préstamo (D3).
            ...$this->identidad->paraDocumento($ticket->resuelto_en),
        ];
        $archivo = "constancia-{$ticket->codigo_ticket}.pdf";

        // Los dos ejemplares en una hoja, con la letra más grande con la que caben.
        foreach (self::LETRAS as $letra) {
            [$contenido, $paginas] = $this->dibujar($datos, $letra, hojaCompleta: false);
            if ($paginas === 1) {
                return ['content' => $contenido, 'filename' => $archivo];
            }
        }

        // Ni con la letra mínima: un ejemplar por hoja, con la letra normal.
        [$contenido] = $this->dibujar($datos, self::LETRAS[0], hojaCompleta: true);

        return ['content' => $contenido, 'filename' => $archivo];
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array{0: string, 1: int} el PDF y cuántas páginas tiene
     */
    private function dibujar(array $datos, string $letra, bool $hojaCompleta): array
    {
        $pdf = Pdf::loadView('pdf.helpdesk.constancia-atencion', [...$datos, 'letraTexto' => $letra, 'hojaCompleta' => $hojaCompleta])
            ->setPaper('a4', 'portrait');
        $contenido = $pdf->output();

        return [$contenido, $pdf->getDomPDF()->getCanvas()->get_page_count()];
    }

    /** @return array{nombre: string, cedula: ?string}|null */
    private function persona(?Servidor $s): ?array
    {
        if (! $s) {
            return null;
        }

        return ['nombre' => trim("{$s->nombre} {$s->apellido}"), 'cedula' => $s->cedula];
    }
}
