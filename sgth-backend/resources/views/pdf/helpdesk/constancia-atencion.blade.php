<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Constancia de atención técnica {{ $ticket->codigo_ticket }}</title>
    <style>
        /* dompdf no soporta flexbox ni grid: toda la maquetación va con tablas
           y bordes, que es lo que renderiza de forma predecible. */
        @page { margin: 8mm; }

        body {
            font-family: "DejaVu Sans", Arial, sans-serif;
            font-size: 8.6px;
            line-height: 1.4;
            color: #1c2321;
            margin: 0;
            padding: 0;
        }

        /* Un ejemplar. En la hoja compartida cada uno ocupa su media hoja: el
           alto mínimo deja el corte cerca de la mitad aunque el texto sea
           corto (dos ejemplares de 134,4 mm y el corte de 10 mm caben en los
           281 mm útiles). Cuando va un ejemplar por hoja, el segundo empieza
           en otra. */
        .copia { border: 0.8px solid #cfdad4; padding: 4mm 5mm; }
        .media-hoja { min-height: 126mm; }
        .hoja-nueva { page-break-before: always; }

        .cab { width: 100%; border-collapse: collapse; }
        .cab td { vertical-align: middle; padding: 0; }
        .cab .logo { width: 26%; }
        .cab .logo img { max-height: 10mm; max-width: 42mm; }
        .cab .secundario { width: 14%; text-align: right; padding-right: 2mm; }
        .cab .secundario img { max-height: 10mm; max-width: 24mm; }
        .cab .inst { text-align: center; font-size: 6.8px; color: #5b6b63; text-transform: uppercase; letter-spacing: 0.2px; }
        .cab .inst strong { display: block; font-size: 8.2px; color: #17593f; letter-spacing: 0; }
        .cab .ejemplar { width: 24%; text-align: right; }
        .cab .ejemplar span {
            display: inline-block;
            border: 0.8px solid #17593f;
            color: #17593f;
            font-weight: bold;
            font-size: 6.6px;
            letter-spacing: 0.4px;
            padding: 2px 5px;
            text-transform: uppercase;
        }

        .tit { width: 100%; border-collapse: collapse; margin: 3mm 0 2mm; border-top: 0.8px solid #cfdad4; border-bottom: 0.8px solid #cfdad4; }
        .tit td { padding: 2px 0; vertical-align: middle; }
        .tit .doc { font-size: 10px; font-weight: bold; color: #17593f; letter-spacing: 1px; text-transform: uppercase; }
        .tit .der { text-align: right; font-size: 7.2px; color: #3d4d46; }
        .tit .der b { color: #17593f; letter-spacing: 0.4px; }

        .datos { width: 100%; border-collapse: collapse; }
        .datos td { border: 0.6px solid #dfe7e2; padding: 3px 5px; vertical-align: top; }
        .datos .r { width: 17%; background: #f3f6f4; color: #5b6b63; font-size: 6.6px; text-transform: uppercase; letter-spacing: 0.2px; }
        /* Lo que reportó y la solución van completos; si no caben, se achica
           esta letra (ConstanciaTicketService). */
        .datos .texto { font-size: {{ $letraTexto }}; }
        .datos .solucion { background: #fbfcfb; }
        /* Cada renglón del texto va en su fila, para que dompdf pueda pasar a
           la hoja siguiente entre renglones: una celda más alta que la hoja la
           recorta. Las filas de un mismo texto se ven como una sola celda: sin
           borde ni relleno entre ellas. */
        .datos tr.parte td { border-bottom: 0; padding-bottom: 0; }
        .datos tr.sigue td { border-top: 0; padding-top: 0; }

        /* El cierre: el último renglón de la solución, «Atendido por» y las
           firmas, en un bloque que no se parte entre hojas. Su tabla continúa la de
           arriba: sin borde superior, para que no se vea una línea doble. */
        .cierre { page-break-inside: avoid; }
        .datos tr.primera td { border-top: 0; }

        /* Las firmas en recuadro: el rótulo arriba y el espacio para firmar. */
        .firmas { width: 100%; border-collapse: collapse; margin-top: 3mm; page-break-inside: avoid; }
        .firmas td { width: 50%; border: 0.6px solid #dfe7e2; text-align: center; }
        .firmas .r { background: #f3f6f4; color: #5b6b63; font-size: 6.6px; text-transform: uppercase; letter-spacing: 0.2px; padding: 3px 5px; }
        .firmas .espacio { height: 19mm; vertical-align: bottom; padding: 0 6mm 2mm; font-size: 7.4px; }
        .firmas .linea { border-top: 0.8px solid #1c2321; margin: 0 auto 2px; width: 62mm; }
        .firmas .pie-firma { font-size: 6.6px; color: #5b6b63; }

        .corte { height: 5mm; padding-top: 5mm; }
        .corte .linea { border-top: 0.8px dashed #8a9a92; }
        .corte .aviso { text-align: center; color: #8a9a92; font-size: 6.5px; letter-spacing: 0.3px; }
    </style>
</head>
<body>

{{-- La constancia de atención técnica de un ticket (2026-12-11): respaldo
     físico interno de TIC, con la firma del técnico y del servidor atendido.
     Imprimirla no cambia el ticket. Dos ejemplares iguales, uno para TIC y
     otro para el servidor: en una hoja con línea de corte o, si el texto no
     cabe en media hoja, uno por hoja ($hojaCompleta). --}}
@php
    $fecha   = fn ($f) => $f ? $f->locale('es')->isoFormat('DD [de] MMMM [del] YYYY') : '—';
    $momento = fn ($f) => $f ? $f->format('d/m/Y H:i') : '—';
    // Los renglones del texto, uno por fila: se respetan los saltos de línea,
    // pero no más de un renglón en blanco seguido.
    $renglones = function (?string $s, string $siVacio): array {
        $s = preg_replace("/\n{3,}/", "\n\n", str_replace(["\r\n", "\r"], "\n", trim((string) $s)));

        return $s === '' ? [$siVacio] : explode("\n", $s);
    };
    $s    = $ticket->solicitante;
    $bien = $ticket->bien;

    // Las filas de lo que reportó y de la solución. Las de un mismo texto se
    // unen (parte/sigue) para verse como una sola celda.
    $filas = [];
    foreach ([
        ['Lo que reportó', $renglones($ticket->descripcion, $ticket->problemaFrecuente?->nombre ?? '—'), ''],
        ['Solución aplicada', $renglones($ticket->solucion, '—'), 'solucion'],
    ] as [$rotulo, $lineas, $clase]) {
        foreach ($lineas as $k => $linea) {
            $filas[] = [
                'rotulo' => $k === 0 ? $rotulo : '',
                'texto'  => trim($linea) === '' ? null : $linea,
                'fila'   => trim(($k > 0 ? 'sigue ' : '') . ($k < count($lineas) - 1 ? 'parte' : '')),
                'celda'  => trim("texto {$clase}"),
            ];
        }
    }
    // El último renglón de la solución pasa de hoja junto con «Atendido por» y
    // las firmas: las firmas nunca quedan solas en una hoja. Solo ese renglón:
    // aun con los 5.000 caracteres seguidos que admite la solución, el bloque
    // mide menos que una hoja y dompdf no tiene que recortarlo. Nunca está en
    // blanco: el texto viene sin espacios al final.
    $ultima = array_pop($filas);
    $categoria  = collect([
        $ticket->categoria?->nombre,
        $ticket->prioridad ? 'Prioridad ' . mb_strtolower($ticket->prioridad->etiqueta()) : null,
    ])->filter()->implode(' · ') ?: '—';
    $equipo     = $bien
        ? collect([$bien->codigo_institucional, $bien->tipo?->nombre, $bien->marca?->nombre, $bien->modelo, $bien->numero_serie ? 'S/N ' . $bien->numero_serie : null])->filter()->implode(' · ')
        : null;
    $atendioPor = collect([$tecnico['nombre'] ?? null, $ticket->unidadTic?->nombre])->filter()->implode(' · ') ?: '—';
    $servidor   = collect([$atendido['nombre'] ?? null, ! empty($atendido['cedula']) ? 'C.C. ' . $atendido['cedula'] : null])->filter()->implode(' · ') ?: '—';
    $tieneLogo  = ($logo ?? '') !== '' && file_exists($logo);
    $tieneLogo2 = ($logoSecundario ?? '') !== '' && file_exists($logoSecundario);
@endphp

@foreach (['Ejemplar para TIC', 'Ejemplar para el servidor'] as $i => $ejemplar)
    @if ($i > 0 && ! $hojaCompleta)
        <div class="corte">
            <div class="linea"></div>
            <div class="aviso">cortar por aquí</div>
        </div>
    @endif

    <div class="copia {{ $hojaCompleta ? ($i > 0 ? 'hoja-nueva' : '') : 'media-hoja' }}">
        <table class="cab">
            <tr>
                <td class="logo">
                    @if ($tieneLogo)
                        <img src="{{ $logo }}" alt="Logo {{ $identidad['siglas'] ?? '' }}">
                    @endif
                </td>
                <td class="inst">
                    <strong>{{ $identidad['nombre_oficial'] ?? '' }}</strong>
                    Dirección de Tecnologías de la Información y Comunicación
                </td>
                @if ($tieneLogo2)
                    <td class="secundario"><img src="{{ $logoSecundario }}" alt=""></td>
                @endif
                <td class="ejemplar"><span>{{ $ejemplar }}</span></td>
            </tr>
        </table>

        <table class="tit">
            <tr>
                <td><span class="doc">Constancia de atención técnica</span></td>
                <td class="der"><b>SOPORTE N.º {{ $ticket->codigo_ticket }}</b><br>Esmeraldas, {{ $fecha($ticket->resuelto_en) }}</td>
            </tr>
        </table>

        <table class="datos">
            <tr>
                <td class="r">Servidor atendido</td>
                <td>{{ $servidor }}</td>
                <td class="r">Unidad</td>
                <td>{{ $s?->unidadAdministrativa?->nombre ?? '—' }}</td>
            </tr>
            <tr>
                <td class="r">Asunto</td>
                <td>{{ $ticket->asunto }}</td>
                <td class="r">Categoría</td>
                <td>{{ $categoria }}</td>
            </tr>
            @if ($equipo)
                <tr>
                    <td class="r">Equipo</td>
                    <td colspan="3">{{ $equipo }}</td>
                </tr>
            @endif
            <tr>
                <td class="r">Reportado</td>
                <td>{{ $momento($ticket->created_at) }}</td>
                <td class="r">Resuelto</td>
                <td>{{ $momento($ticket->resuelto_en) }}</td>
            </tr>
            @foreach ($filas as $f)
                <tr class="{{ $f['fila'] }}">
                    <td class="r">{{ $f['rotulo'] }}</td>
                    {{-- Un renglón en blanco conserva su alto. --}}
                    <td colspan="3" class="{{ $f['celda'] }}">{!! $f['texto'] === null ? '&nbsp;' : e($f['texto']) !!}</td>
                </tr>
            @endforeach
        </table>

        <div class="cierre">
            <table class="datos">
                <tr class="{{ $ultima['fila'] }} primera">
                    <td class="r">{{ $ultima['rotulo'] }}</td>
                    <td colspan="3" class="{{ $ultima['celda'] }}">{{ $ultima['texto'] }}</td>
                </tr>
                <tr>
                    <td class="r">Atendido por</td>
                    <td colspan="3">{{ $atendioPor }}</td>
                </tr>
            </table>

            <table class="firmas">
                <tr>
                    <td class="r">Atendido por</td>
                    <td class="r">Recibí conforme</td>
                </tr>
                <tr>
                    <td class="espacio">
                        <div class="linea"></div>
                        <b>{{ $tecnico['nombre'] ?? '—' }}</b>
                        @if (! empty($tecnico['cedula']))
                            <br><span class="pie-firma">C.C. {{ $tecnico['cedula'] }}</span>
                        @endif
                    </td>
                    <td class="espacio">
                        <div class="linea"></div>
                        <b>{{ $atendido['nombre'] ?? '—' }}</b>
                        @if (! empty($atendido['cedula']))
                            <br><span class="pie-firma">C.C. {{ $atendido['cedula'] }}</span>
                        @endif
                    </td>
                </tr>
            </table>
        </div>
    </div>
@endforeach

</body>
</html>
