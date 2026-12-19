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

        /* Un ejemplar: cada uno ocupa su media hoja. El alto mínimo deja el
           corte cerca de la mitad aunque el texto sea corto (dos ejemplares de
           134,4 mm y el corte de 10 mm caben en los 281 mm útiles). */
        .copia { border: 0.8px solid #cfdad4; padding: 4mm 5mm; min-height: 126mm; }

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
        /* Lo que reportó y la solución, con sus saltos de línea. Si no caben,
           ConstanciaTicketService achica esta letra y, si ni así, los recorta. */
        .datos .texto { white-space: pre-line; font-size: {{ $letraTexto }}; }
        .datos .solucion { background: #fbfcfb; }
        .datos .recorte { color: #5b6b63; font-style: italic; }

        /* Las firmas en recuadro: el rótulo arriba y el espacio para firmar. */
        .firmas { width: 100%; border-collapse: collapse; margin-top: 3mm; }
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
     Imprimirla no cambia el ticket. Siempre una hoja con dos ejemplares
     iguales, uno para TIC y otro para el servidor, y la línea para cortarla.
     $reporte y $solucion llegan de ConstanciaTicketService, ya recortados si
     hizo falta: ['texto' => ..., 'recortado' => bool]. --}}
@php
    $fecha   = fn ($f) => $f ? $f->locale('es')->isoFormat('DD [de] MMMM [del] YYYY') : '—';
    $momento = fn ($f) => $f ? $f->format('d/m/Y H:i') : '—';
    // Un texto recortado dice dónde está completo. Va pegado al texto: con
    // pre-line, un salto de línea en la plantilla se vería en el PDF.
    $referencia = fn (array $t) => $t['recortado']
        ? ' <span class="recorte">(texto completo en el ticket ' . e($ticket->codigo_ticket) . ' del SGTH)</span>'
        : '';
    $s    = $ticket->solicitante;
    $bien = $ticket->bien;

    $categoria  = collect([
        $ticket->categoria?->nombre,
        $ticket->prioridad ? 'Prioridad ' . mb_strtolower($ticket->prioridad->etiqueta()) : null,
    ])->filter()->implode(' · ') ?: '—';
    $equipo     = $bien
        ? collect([$bien->codigo_institucional, $bien->tipo?->nombre, $bien->marca?->nombre, $bien->modelo, $bien->numero_serie ? 'S/N ' . $bien->numero_serie : null])->filter()->implode(' · ')
        : null;
    $atendioPor = collect([$tecnico['nombre'] ?? null, $ticket->unidadTic?->nombre])->filter()->implode(' · ') ?: '—';
    $servidor   = collect([$atendido['nombre'] ?? null, ! empty($atendido['cedula']) ? 'C.I. ' . $atendido['cedula'] : null])->filter()->implode(' · ') ?: '—';
    // Los logos llegan ya comprobados (y reducidos, en memoria) del servicio.
    $tieneLogo  = ($logo ?? '') !== '';
    $tieneLogo2 = ($logoSecundario ?? '') !== '';
@endphp

@foreach (['Ejemplar para TIC', 'Ejemplar para el servidor'] as $i => $ejemplar)
    @if ($i > 0)
        <div class="corte">
            <div class="linea"></div>
            <div class="aviso">cortar por aquí</div>
        </div>
    @endif

    <div class="copia">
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
            <tr>
                <td class="r">Lo que reportó</td>
                <td colspan="3" class="texto">{{ $reporte['texto'] }}{!! $referencia($reporte) !!}</td>
            </tr>
            <tr>
                <td class="r">Solución aplicada</td>
                <td colspan="3" class="texto solucion">{{ $solucion['texto'] }}{!! $referencia($solucion) !!}</td>
            </tr>
            {{-- El tipo de soporte (2026-12-19), en la misma fila: la constancia cabe en media hoja. --}}
            <tr>
                <td class="r">Atendido por</td>
                <td>{{ $atendioPor }}</td>
                <td class="r">Tipo de soporte</td>
                <td>{{ $ticket->tipo_soporte?->etiqueta() ?? '—' }}</td>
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
                        <br><span class="pie-firma">C.I. {{ $tecnico['cedula'] }}</span>
                    @endif
                </td>
                <td class="espacio">
                    <div class="linea"></div>
                    <b>{{ $atendido['nombre'] ?? '—' }}</b>
                    @if (! empty($atendido['cedula']))
                        <br><span class="pie-firma">C.I. {{ $atendido['cedula'] }}</span>
                    @endif
                </td>
            </tr>
        </table>
    </div>
@endforeach

</body>
</html>
