<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Requerimiento de atención técnica {{ $escalamiento->numero }}</title>
    @include('pdf.inventario._estilos')
    <style>
        /* PARA, DE y ASUNTO, como un oficio: sin bordes, el rótulo a la izquierda. */
        .oficio { width: 100%; border-collapse: collapse; margin: 0 0 12px 0; }
        .oficio td { border: none; padding: 2px 0; vertical-align: top; font-size: 10.5px; }
        .oficio .rotulo { width: 16%; font-weight: bold; color: #17593f; letter-spacing: 0.4px; }
        .oficio .cargo { font-size: 9.5px; color: #3d4d46; }
        .oficio tr.ultima td { padding-bottom: 8px; border-bottom: 0.7px solid #cfdad4; }
        .texto { white-space: pre-line; }
        .quien { font-size: 9.5px; color: #3d4d46; margin-top: 3px; }
    </style>
</head>
<body>

{{-- El requerimiento de atención técnica al proveedor (2026-12-19;
     docs/diseno-mantenimientos-y-proveedor-tic.md, §4.7). Lo imprime el
     administrador del contrato, o el jefe de TIC, y lo envía al proveedor por
     el canal oficial. Lleva la fecha de la primera impresión. --}}
@php
    $contrato = $escalamiento->contrato;
    $admin    = $contrato?->administrador;
    $bien     = $ticket->bien;
    $custodio = $bien?->asignacionVigente?->servidor;
    $s        = $ticket->solicitante;
    $nombre   = fn ($p) => $p ? trim("{$p->nombre} {$p->apellido}") : null;
    $fecha    = fn ($f) => $f ? \Carbon\Carbon::parse($f)->locale('es')->isoFormat('DD [de] MMMM [del] YYYY') : '—';
    $cargo    = $admin?->puesto?->cargo?->nombre;
    $tecnico  = $nombre($escalamiento->escaladoPor?->servidor) ?? $escalamiento->escaladoPor?->nombre_completo;
    $vigencia = $contrato?->fecha_inicio || $contrato?->fecha_fin
        ? ($contrato->fecha_inicio ? $fecha($contrato->fecha_inicio) : 'Sin fecha de inicio') . ' al ' . ($contrato->fecha_fin ? $fecha($contrato->fecha_fin) : 'sin fecha de fin')
        : '—';
@endphp

@include('pdf.inventario._membrete')

<table class="cintillo">
    <tr>
        <td style="width: 50%;"><span class="codigo">REQUERIMIENTO N.º {{ $escalamiento->numero }}</span></td>
        <td class="lugar-fecha">Esmeraldas, {{ $fecha($escalamiento->documento_generado_en) }}</td>
    </tr>
</table>

<div class="titulo">
    <div class="supra">Mesa de ayuda de TIC</div>
    <h1>Requerimiento de atención técnica</h1>
</div>

<table class="oficio">
    <tr>
        <td class="rotulo">PARA:</td>
        <td>{{ $contrato?->proveedor ?? '—' }}</td>
    </tr>
    <tr>
        <td class="rotulo">DE:</td>
        <td>
            {{ $nombre($admin) ?? '—' }}<br>
            <span class="cargo">{{ $cargo ? "{$cargo} · " : '' }}Administrador del contrato</span>
        </td>
    </tr>
    <tr class="ultima">
        <td class="rotulo">ASUNTO:</td>
        <td>Requerimiento de atención técnica, contrato {{ $contrato?->proceso }}</td>
    </tr>
</table>

<p class="parrafo">
    Como administrador del contrato {{ $contrato?->tipo_contrato ? $contrato->tipo_contrato->etiqueta() . ' ' : '' }}{{ $contrato?->proceso }},
    solicito la atención técnica del equipo que se detalla, reportado en el ticket {{ $ticket->codigo_ticket }}
    de la mesa de ayuda de TIC.
</p>

<div class="seccion">
    <h2>Contrato</h2>
    <table class="datos">
        <tr>
            <td class="rotulo">Proceso</td>
            <td>{{ $contrato?->proceso ?? '—' }}</td>
            <td class="rotulo">Tipo</td>
            <td>{{ $contrato?->tipo_contrato?->etiqueta() ?? 'Sin tipo' }}</td>
        </tr>
        <tr>
            <td class="rotulo">Objeto</td>
            <td colspan="3">{{ $contrato?->objeto ?: '—' }}</td>
        </tr>
        <tr>
            <td class="rotulo">Vigencia</td>
            <td colspan="3">{{ $vigencia }}</td>
        </tr>
    </table>
</div>

<div class="seccion">
    <h2>Equipo</h2>
    <table class="datos">
        <tr>
            <td class="rotulo">Código institucional</td>
            <td>{{ $bien?->codigo_institucional ?? '—' }}</td>
            <td class="rotulo">Tipo</td>
            <td>{{ $bien?->tipo?->nombre ?? '—' }}</td>
        </tr>
        <tr>
            <td class="rotulo">Marca y modelo</td>
            <td>{{ trim(($bien?->marca?->nombre ?? '') . ' ' . ($bien?->modelo ?? '')) ?: '—' }}</td>
            <td class="rotulo">N.º de serie</td>
            <td>{{ $bien?->numero_serie ?: '—' }}</td>
        </tr>
        <tr>
            <td class="rotulo">Ubicación</td>
            <td>{{ $bien?->ubicacion?->nombre ?? '—' }}</td>
            <td class="rotulo">Custodio</td>
            <td>{{ $nombre($custodio) ?? 'Sin custodio' }}</td>
        </tr>
    </table>
</div>

<div class="seccion">
    <h2>Problema reportado</h2>
    <table class="datos">
        <tr>
            <td>
                <strong>{{ $ticket->asunto }}</strong>
                <div class="texto">{{ trim((string) $ticket->descripcion) ?: ($ticket->problemaFrecuente?->nombre ?? '—') }}</div>
                <div class="quien">Lo reportó {{ $nombre($s) ?? 'el servidor' }}{{ $s?->unidadAdministrativa ? ', ' . $s->unidadAdministrativa->nombre : '' }}, el {{ $fecha($ticket->created_at) }}.</div>
            </td>
        </tr>
    </table>
</div>

<div class="seccion">
    <h2>Diagnóstico de TIC</h2>
    <table class="datos">
        <tr>
            <td>
                <div class="texto">{{ $escalamiento->diagnostico }}</div>
                <div class="quien">{{ $tecnico ?? 'Técnico de TIC' }}, {{ $fecha($escalamiento->escalado_en) }}.</div>
            </td>
        </tr>
    </table>
</div>

<div class="firmas">
    <table>
        <tr>
            <td style="width: 25%;"></td>
            <td style="width: 50%;">
                <div class="firma-rotulo">Administrador del contrato</div>
                <div class="firma-linea"></div>
                <p class="firma-nombre">{{ $nombre($admin) ?? '—' }}</p>
                @if ($cargo)
                    <p class="firma-cargo">{{ $cargo }}</p>
                @endif
                @if ($admin?->cedula)
                    <p class="firma-cargo">C.I. {{ $admin->cedula }}</p>
                @endif
            </td>
            <td style="width: 25%;"></td>
        </tr>
    </table>
</div>

</body>
</html>
