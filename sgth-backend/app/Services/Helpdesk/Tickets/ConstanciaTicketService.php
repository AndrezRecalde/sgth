<?php

namespace App\Services\Helpdesk\Tickets;

use App\Contracts\Comunicacion\IdentidadInstitucionalServiceInterface;
use App\Enums\EstadoTicket;
use App\Exceptions\ReglaNegocioException;
use App\Models\Expediente\Servidor;
use App\Models\Helpdesk\Ticket;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdf;
use Closure;

/**
 * La constancia de atención técnica de un ticket (pedido del 2026-12-11): lo
 * que se atendió, a quién y quién lo atendió, con la firma de los dos. Es un
 * respaldo físico interno que TIC lleva a ciertos soportes: imprimirla no
 * cambia el ticket, ni confirma la solución en el sistema.
 *
 * Se imprime desde que el ticket está resuelto, para que el técnico la lleve y
 * el servidor firme en el sitio.
 *
 * Siempre cabe en una sola hoja A4: dos ejemplares iguales, uno para TIC y
 * otro para el servidor, con una línea para cortarla por la mitad. Si lo que
 * reportó el servidor y la solución no caben en media hoja, se achica su
 * letra; si ni así caben, se recortan al final de una palabra, con la
 * referencia al ticket donde está el texto completo. Primero se recorta lo que
 * reportó y después la solución.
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

    /**
     * Lo que reportó el servidor se recorta hasta este largo antes de tocar la
     * solución, que es lo que la constancia certifica.
     */
    private const MINIMO_REPORTE = 200;

    /**
     * Recortar lo que reportó tiene sentido si ahorra más de lo que ocupa la
     * referencia al ticket que se le agrega (unos 55 caracteres).
     */
    private const AHORRO_MINIMO = 100;

    /** Precisión del recorte, en caracteres: cada prueba dibuja el PDF. */
    private const PRECISION = 30;

    /** Alto en píxeles del logo que se dibuja (ver liviano()). */
    private const ALTO_LOGO = 150;

    public function __construct(private readonly IdentidadInstitucionalServiceInterface $identidad) {}

    /** @return array{content: string, filename: string} */
    public function generar(Ticket $ticket): array
    {
        if (! in_array($ticket->estado, [EstadoTicket::RESUELTO, EstadoTicket::CERRADO], true) || ! $ticket->resuelto_en) {
            throw new ReglaNegocioException('La constancia se imprime cuando el ticket está resuelto: todavía no tiene una solución que firmar.');
        }

        $ticket->loadMissing(self::RELACIONES);
        $tecnico = $ticket->resueltoPor?->servidor;
        // El logo vigente el día que se resolvió, como el acta de préstamo (D3).
        $identidad = $this->identidad->paraDocumento($ticket->resuelto_en);

        $datos = [
            'ticket'         => $ticket,
            'atendido'       => $this->persona($ticket->solicitante),
            'tecnico'        => $this->persona($tecnico) ?? ['nombre' => $ticket->resueltoPor?->nombre_completo, 'cedula' => null],
            'identidad'      => $identidad['identidad'],
            'logo'           => $this->liviano($identidad['logo']),
            'logoSecundario' => $this->liviano($identidad['logoSecundario']),
        ];
        $archivo = "constancia-{$ticket->codigo_ticket}.pdf";
        $reporte = $this->limpio($ticket->descripcion) ?: ($ticket->problemaFrecuente?->nombre ?? '—');
        $solucion = $this->limpio($ticket->solucion) ?: '—';
        $completo = $this->recortar($reporte, PHP_INT_MAX);
        $completa = $this->recortar($solucion, PHP_INT_MAX);

        // 1) Completos, con la letra más grande con la que caben.
        foreach (self::LETRAS as $letra) {
            if ($this->cabe($datos, $letra, $completo, $completa)) {
                return ['content' => $this->vista($datos, $letra, $completo, $completa)->output(), 'filename' => $archivo];
            }
        }

        // 2) Ni con la letra mínima: se recortan, con esa letra. Primero lo que
        //    reportó, sin bajar de MINIMO_REPORTE...
        $letra = self::LETRAS[array_key_last(self::LETRAS)];
        $minimo = min(self::MINIMO_REPORTE, mb_strlen($reporte));
        $recortable = mb_strlen($reporte) - $minimo > self::AHORRO_MINIMO;
        $largo = $recortable
            ? $this->mayorQueCabe($minimo, mb_strlen($reporte), fn (int $n) => $this->cabe($datos, $letra, $this->recortar($reporte, $n), $completa))
            : null;
        if ($largo !== null) {
            $textos = [$this->recortar($reporte, $largo), $completa];
        } else {
            // ...y después la solución.
            $corto = $this->recortar($reporte, $recortable ? $minimo : PHP_INT_MAX);
            $largo = $this->mayorQueCabe(0, mb_strlen($solucion), fn (int $n) => $this->cabe($datos, $letra, $corto, $this->recortar($solucion, $n)));
            $textos = [$corto, $this->recortar($solucion, $largo ?? 0)];
        }

        return ['content' => $this->vista($datos, $letra, ...$textos)->output(), 'filename' => $archivo];
    }

    /**
     * @param  array<string, mixed>  $datos
     * @param  array{texto: string, recortado: bool}  $reporte
     * @param  array{texto: string, recortado: bool}  $solucion
     */
    private function vista(array $datos, string $letra, array $reporte, array $solucion): DomPdf
    {
        return Pdf::loadView('pdf.helpdesk.constancia-atencion', [...$datos, 'letraTexto' => $letra, 'reporte' => $reporte, 'solucion' => $solucion])
            ->setPaper('a4', 'portrait');
    }

    /**
     * Si la constancia cabe en una hoja. Solo la dibuja, sin armar el archivo:
     * con el logo liviano tarda unos 0,07 s, y el recorte prueba varios largos.
     *
     * @param  array<string, mixed>  $datos
     * @param  array{texto: string, recortado: bool}  $reporte
     * @param  array{texto: string, recortado: bool}  $solucion
     */
    private function cabe(array $datos, string $letra, array $reporte, array $solucion): bool
    {
        $dompdf = $this->vista($datos, $letra, $reporte, $solucion)->getDomPDF();
        $dompdf->render();

        return $dompdf->getCanvas()->get_page_count() === 1;
    }

    /**
     * El logo reducido a ALTO_LOGO píxeles de alto, en memoria. dompdf procesa
     * cada píxel de un PNG con transparencia: el logo original (2.199 × 625)
     * tardaba 0,6 s en cada dibujo. Impreso a 10 mm de alto, 150 px dan unos
     * 380 ppp, y el logo sigue siendo más grande que su recuadro (a 96 ppp),
     * así que se dibuja del mismo tamaño. Si no se puede reducir, va el original.
     */
    private function liviano(string $ruta): string
    {
        $imagen = $ruta !== '' && function_exists('imagecreatefromstring') ? @imagecreatefromstring((string) file_get_contents($ruta)) : false;
        if ($imagen === false || imagesy($imagen) <= self::ALTO_LOGO) {
            return $ruta;
        }

        $chica = imagescale($imagen, max(1, (int) round(imagesx($imagen) * self::ALTO_LOGO / imagesy($imagen))), self::ALTO_LOGO);
        if ($chica === false) {
            return $ruta;
        }
        imagealphablending($chica, false);
        imagesavealpha($chica, true);
        ob_start();
        imagepng($chica);

        return 'data:image/png;base64,' . base64_encode((string) ob_get_clean());
    }

    /**
     * El largo mayor, entre $desde y $hasta, con el que la constancia cabe en
     * una hoja; null si ni con $desde. Con $hasta ya se sabe que no cabe. Es
     * una búsqueda binaria: unas ocho pruebas para 5.000 caracteres.
     *
     * @param  Closure(int): bool  $cabe
     */
    private function mayorQueCabe(int $desde, int $hasta, Closure $cabe): ?int
    {
        if ($desde >= $hasta || ! $cabe($desde)) {
            return null;
        }
        while ($hasta - $desde > self::PRECISION) {
            $medio = intdiv($desde + $hasta, 2);
            $cabe($medio) ? $desde = $medio : $hasta = $medio;
        }

        return $desde;
    }

    /**
     * El texto hasta $largo caracteres. Si se corta, es al final de una
     * palabra y con «…»; la vista agrega la referencia al ticket.
     *
     * @return array{texto: string, recortado: bool}
     */
    private function recortar(string $texto, int $largo): array
    {
        if (mb_strlen($texto) <= $largo) {
            return ['texto' => $texto, 'recortado' => false];
        }

        $corte = mb_substr($texto, 0, $largo);
        // Si el corte cae dentro de una palabra, la palabra entera queda fuera.
        if (preg_match('/^\S/u', mb_substr($texto, $largo, 1))) {
            $corte = preg_replace('/\S+$/u', '', $corte);
        }

        return ['texto' => rtrim($corte, " \n\t,;:.") . '…', 'recortado' => true];
    }

    /** Sin espacios en los extremos, con saltos de línea \n y no más de un renglón en blanco seguido. */
    private function limpio(?string $texto): string
    {
        return preg_replace("/\n{3,}/", "\n\n", str_replace(["\r\n", "\r"], "\n", trim((string) $texto)));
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
