<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Constancia de atención técnica {{ $ticket->codigo_ticket }}</title>
    @include('pdf.inventario._estilos')
    <style>
        /* El texto que contó el servidor y la solución, con sus saltos de línea. */
        .texto { white-space: pre-line; }
        /* Las firmas en un solo bloque, que no queda solo en otra hoja, y las
           dos líneas a la misma altura aunque una lleve más renglones. */
        .firmas { page-break-inside: avoid; }
        .firmas td { vertical-align: top; }
    </style>
</head>
<body>

{{-- La constancia de atención técnica de un ticket (2026-12-11): respaldo físico interno de TIC, con la firma del técnico y del servidor atendido. Imprimirla no cambia el ticket. --}}
@php
    $fecha   = fn ($f) => $f ? $f->locale('es')->isoFormat('DD [de] MMMM [del] YYYY') : '—';
    $momento = fn ($f) => $f ? $f->locale('es')->isoFormat('DD [de] MMMM [del] YYYY, HH:mm') : '—';
    $s       = $ticket->solicitante;
    $bien    = $ticket->bien;
@endphp

@include('pdf.inventario._membrete')

<table class="cintillo">
    <tr>
        <td style="width: 50%;"><span class="codigo">SOPORTE N.º {{ $ticket->codigo_ticket }}</span></td>
        <td class="lugar-fecha">Esmeraldas, {{ $fecha($ticket->resuelto_en) }}</td>
    </tr>
</table>

<div class="titulo">
    <div class="supra">Mesa de ayuda de TIC</div>
    <h1>Constancia de Atención Técnica</h1>
</div>

<p class="parrafo">
    La Dirección de Tecnologías de la Información y Comunicación del Gobierno Autónomo Descentralizado
    Provincial de Esmeraldas deja constancia de la atención técnica brindada al servidor que se detalla,
    con el incidente reportado y la solución aplicada.
</p>

<div class="seccion">
    <h2>Servidor atendido</h2>
    <table class="datos">
        <tr>
            <td class="rotulo">Nombres y apellidos</td>
            <td>{{ $atendido['nombre'] ?? '—' }}</td>
            <td class="rotulo">Cédula</td>
            <td>{{ $atendido['cedula'] ?? '—' }}</td>
        </tr>
        <tr>
            <td class="rotulo">Unidad</td>
            <td colspan="3">{{ $s?->unidadAdministrativa?->nombre ?? '—' }}</td>
        </tr>
        @if (! empty($atendido['cargo']))
            <tr>
                <td class="rotulo">Cargo</td>
                <td colspan="3">{{ $atendido['cargo'] }}</td>
            </tr>
        @endif
    </table>
</div>

<div class="seccion">
    <h2>Incidente</h2>
    <table class="datos">
        <tr>
            <td class="rotulo">Asunto</td>
            <td colspan="3">{{ $ticket->asunto }}</td>
        </tr>
        <tr>
            <td class="rotulo">Categoría</td>
            <td>{{ $ticket->categoria?->nombre ?? '—' }}</td>
            <td class="rotulo">Prioridad</td>
            <td>{{ $ticket->prioridad?->etiqueta() ?? '—' }}</td>
        </tr>
        @if ($ticket->problemaFrecuente)
            <tr>
                <td class="rotulo">Problema</td>
                <td colspan="3">{{ $ticket->problemaFrecuente->nombre }}</td>
            </tr>
        @endif
        <tr>
            <td class="rotulo">Lo que reportó</td>
            <td colspan="3" class="texto">{{ $ticket->descripcion }}</td>
        </tr>
        @if ($bien)
            <tr>
                <td class="rotulo">Equipo</td>
                <td colspan="3">
                    {{ $bien->codigo_institucional }} ·
                    {{ collect([$bien->tipo?->nombre, $bien->marca?->nombre, $bien->modelo, $bien->numero_serie ? 'S/N ' . $bien->numero_serie : null])->filter()->implode(' · ') }}
                </td>
            </tr>
        @endif
        <tr>
            <td class="rotulo">Reportado</td>
            <td>{{ $momento($ticket->created_at) }}</td>
            <td class="rotulo">Resuelto</td>
            <td>{{ $momento($ticket->resuelto_en) }}</td>
        </tr>
    </table>
</div>

<div class="seccion">
    <h2>Solución aplicada</h2>
    <table class="datos">
        <tr>
            <td class="texto">{{ $ticket->solucion }}</td>
        </tr>
    </table>
</div>

<div class="seccion">
    <h2>Atendido por</h2>
    <table class="datos">
        <tr>
            <td class="rotulo">Técnico</td>
            <td>{{ $tecnico['nombre'] ?? '—' }}</td>
            <td class="rotulo">Área de TIC</td>
            <td>{{ $ticket->unidadTic?->nombre ?? '—' }}</td>
        </tr>
    </table>
</div>

<div class="firmas">
    <table>
        <tr>
            <td style="width: 50%;">
                <div class="firma-rotulo">Atendido por</div>
                <div class="firma-linea"></div>
                <p class="firma-nombre">{{ $tecnico['nombre'] ?? '—' }}</p>
                <p class="firma-cargo">{{ $tecnico['cargo'] ?? 'Dirección de Tecnologías de la Información y Comunicación' }}</p>
                @if (! empty($tecnico['cedula']))
                    <p class="firma-cargo">C.C. {{ $tecnico['cedula'] }}</p>
                @endif
            </td>
            <td style="width: 50%;">
                <div class="firma-rotulo">Recibí conforme</div>
                <div class="firma-linea"></div>
                <p class="firma-nombre">{{ $atendido['nombre'] ?? '—' }}</p>
                @if (! empty($atendido['cargo']))
                    <p class="firma-cargo">{{ $atendido['cargo'] }}</p>
                @endif
                <p class="firma-cargo">C.C. {{ $atendido['cedula'] ?? '—' }}</p>
            </td>
        </tr>
    </table>
</div>

</body>
</html>
