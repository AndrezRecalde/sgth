<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Constancia de acto de autoridad electa</title>
@include('pdf._estilos-documento')
    <style>
        /* El membrete, el pie, el título, el cintillo, las tablas y la firma
           son los del estilo de casa (`pdf._estilos-documento`). La constancia
           llevaba su propia copia, y un ajuste a la casa no le llegaba
           (revisión de los PDF, A1; 2026-12-08). */
        .titulo .acto { font-size: 11px; color: #3d4d46; margin-top: 1px; }
        table.datos td { padding: 5px 8px; }
        table.datos td.label { width: 26%; }
        .explicacion { text-align: justify; font-size: 10.5px; margin-bottom: 4px; }
        .nota { margin: 10px 0 0 0; }
        .firma-certificacion { text-align: center; font-size: 10px; width: 78%; margin: 26px auto 0 auto; }
        /* El espacio para la rúbrica y el sello, el mismo de la acción. */
        .firma-espacio { height: 36px; }

@include('pdf.expediente.partials.anulada-estilos')
@include('pdf.expediente.partials.vista-previa-estilos')
    </style>
</head>
<body>
@if($vistaPrevia ?? false)
    @include('pdf.expediente.partials.vista-previa-marca')
@endif
@php
    // La vista previa de lo que todavía no se registra (fase 6.2).
    $vistaPrevia ??= false;
    // La unidad de Talento Humano de Estructura, con su nombre tal cual: la
    // pone AccionPersonalPdfService (revisión de los PDF, A2).
    $dependencia ??= \App\Services\Estructura\DependenciaDelDocumento::TALENTO_HUMANO;

    $fmtFecha = fn ($f) => $f ? \Carbon\Carbon::parse($f)->format('d/m/Y') : null;
    // Un valor ausente es una raya tenue, como en la acción: se ve que el dato
    // no está (revisión de los PDF, B2).
    $dato = fn ($v) => filled($v) ? e($v) : '<span class="vacio">—</span>';

    $nombre = trim(($servidor?->apellido ?? '').' '.($servidor?->segundo_apellido ?? '').' '.($servidor?->nombre ?? '').' '.($servidor?->segundo_nombre ?? ''));
    // La dignidad es la del catálogo, con su «/a»: se escribe con el género de
    // la autoridad; sin género, como está (revisión de los PDF, M3).
    $dignidad = \App\Support\CargoSegunGenero::escribir(
        $movimiento->puestoOrigen?->cargo?->nombre ?? $movimiento->puestoDestino?->cargo?->nombre,
        $servidor?->genero,
    );
    $causal = $movimiento->causal();

    // El origen se arma con lo que hay: sin el número quedaba «N.º , del —»
    // (revisión de los PDF, B5).
    $conNumeroYFecha = fn (?string $numero, $fecha) => collect([
        $numero ? 'N.º '.$numero : null,
        $fecha ? 'del '.$fmtFecha($fecha) : null,
    ])->filter()->join(', ');
@endphp

@include('pdf._membrete-institucional', ['dependencia' => $dependencia])

{{-- El pie de la casa, con la dirección y el teléfono. Llevaba el número del
     documento, que ya está en el cintillo (revisión de los PDF, A3). --}}
@include('pdf._pie-institucional')

{{-- El orden de la acción: el número y la fecha, los sellos y el título
     (revisión de los PDF, B1). --}}
<table class="cintillo">
    <tr>
        <td><span class="codigo">{{ $vistaPrevia ? 'VISTA PREVIA' : 'N.º '.$movimiento->codigo_registro }}</span></td>
        <td class="lugar-fecha">Esmeraldas, {{ $vistaPrevia && ! $movimiento->fecha_registro ? 'la fecha se fija al registrar' : ($movimiento->fecha_registro ? \Carbon\Carbon::parse($movimiento->fecha_registro)->locale('es')->isoFormat('D [de] MMMM [de] YYYY') : '—') }}</td>
    </tr>
</table>

@if($vistaPrevia)
    @include('pdf.expediente.partials.vista-previa-sello')
@endif

@if($anulada)
    <div class="anulada">
        <p class="sello">Acto anulado</p>
        <div class="detalle">
            Este acto quedó sin efecto{{ $movimiento->motivo_anulacion ? ': '.$movimiento->motivo_anulacion : '.' }}
        </div>
    </div>
@endif

<div class="titulo">
    <div class="supra">Constancia</div>
    <h1>Acto de autoridad electa</h1>
    <div class="acto">{{ $movimiento->etiqueta() }}{{ $causal ? ' — '.$causal->etiqueta() : '' }}</div>
    <div class="regla"></div>
</div>

<div class="bloque-titulo">Autoridad</div>
<table class="datos">
    {{-- Decía «Nombres y apellidos» y el valor empieza por los apellidos (B3). --}}
    <tr><td class="label">Apellidos y nombres</td><td class="mayus">{!! $dato($nombre) !!}</td></tr>
    <tr><td class="label">Cédula</td><td>{!! $dato($servidor?->cedula) !!}</td></tr>
    <tr><td class="label">Dignidad</td><td>{!! $dato($dignidad) !!}</td></tr>
</table>

<div class="bloque-titulo">Acto</div>
<table class="datos">
    <tr><td class="label">Rige desde</td><td>{!! $dato($fmtFecha($movimiento->fecha_efectiva)) !!}</td></tr>
    @if($movimiento->fecha_inicio)
        <tr><td class="label">Período</td><td>del {{ $fmtFecha($movimiento->fecha_inicio) }} al {!! $dato($fmtFecha($movimiento->fecha_fin)) !!}</td></tr>
    @endif
    @if($movimiento->tipo_movimiento === \App\Enums\TipoMovimientoPersonal::INICIO_PERIODO)
        <tr><td class="label">Fin del período</td><td>{!! $dato($fmtFecha($movimiento->fecha_fin_propuesta)) !!}</td></tr>
        @if($movimiento->subtipoEfectivo() === \App\Enums\SubtipoMovimientoPersonal::DESIGNACION_DEL_CONSEJO)
            {{-- Designado por el Consejo, de una terna del Prefecto (2026-10-20). --}}
            {{-- En bloque: un `@php(...)` en línea en una vista con bloques
                 `@php … @endphp` lo toma Blade como el inicio de un bloque. --}}
            @php
                $resolucion = $conNumeroYFecha($movimiento->acto_origen_numero, $movimiento->acto_origen_fecha);
            @endphp
            <tr><td class="label">Designación</td><td>Resolución del Consejo Provincial{{ $resolucion !== '' ? ' '.$resolucion : '' }} (COOTAD, Art. 47 literal n)</td></tr>
        @else
            <tr><td class="label">Credencial del CNE</td><td>{!! $dato($conNumeroYFecha($movimiento->credencial_cne_numero, $movimiento->credencial_cne_fecha)) !!}</td></tr>
        @endif
        @if($movimiento->acta_posesion_numero)
            <tr><td class="label">Acta de posesión</td><td>N.º {{ $movimiento->acta_posesion_numero }}</td></tr>
        @endif
    @endif
    @if($movimiento->con_remuneracion !== null)
        <tr><td class="label">Remuneración</td><td>{{ $movimiento->con_remuneracion ? 'Con remuneración' : 'Sin remuneración' }}</td></tr>
    @endif
    @if($movimiento->prorroga_causa)
        <tr><td class="label">Prórroga</td><td>{{ $movimiento->prorroga_causa->etiqueta() }} (COOTAD Art. 47 s)</td></tr>
    @endif
    @if($movimiento->resolucion_numero)
        <tr><td class="label">Documento de origen</td><td>{{ $movimiento->resolucion_numero }}</td></tr>
    @endif
    {{-- La del COOTAD y la Constitución, nunca la de la LOSEP (fase 4.1c).
         Vacía solo en un acto registrado antes de que esta pestaña existiera. --}}
    @if($movimiento->baseLegalImpresa())
        <tr><td class="label">Base legal</td><td>{{ $movimiento->baseLegalImpresa() }}</td></tr>
    @endif
</table>

<div class="bloque-titulo">Explicación</div>
<div class="explicacion">{{ $movimiento->descripcion }}</div>

<div class="nota">
    A las autoridades de elección popular no se les emite acción de personal: este acto nace de su documento de
    origen. Talento Humano deja constancia de su registro en el expediente.
</div>

{{--
    Una sola firma, y dice qué significa (observación O5 de Talento Humano).

    El pie se había copiado de la acción de personal: el rótulo «Recursos
    Humanos» sobre la línea, que en aquel documento es el bloque de quien
    autoriza. El cuerpo certificaba un registro y el pie parecía autorizar el
    acto, cuando a una autoridad electa nadie de aquí la nombra. Quitar la
    firma no servía: la constancia le sirve de prueba de su período ante el
    IESS o un banco, y una hoja que nadie firma no se puede verificar.

    La firma va centrada en una columna, como la toma de posesión de la acción
    (revisión de los PDF, M6).
--}}
@php
    $conOrigen = $movimiento->resolucion_numero
        || $movimiento->credencial_cne_numero
        || $movimiento->acto_origen_numero;
@endphp
<p class="firma-certificacion">
    Certifico que el presente acto consta registrado en el expediente de la autoridad{{ $conOrigen ? ', con el documento de origen que se indica' : '' }}.
</p>
<div class="firmas">
    <table>
        <tr>
            <td style="width: 30%;">&nbsp;</td>
            <td style="width: 40%;">
                <div class="firma-espacio"></div>
                <div class="firma-linea"></div>
                <p class="firma-nombre">{{ $firmaTalentoHumano['nombre'] ?? '' }}</p>
                <p class="firma-cargo">{{ $firmaTalentoHumano['cargo'] }}</p>
                @if(!empty($firmaTalentoHumano['provisional']))
                    <p class="firma-provisional">{{ $firmaTalentoHumano['nombre'] ? 'Provisional: se sella al suscribir' : 'Sin firmante: así no se podría suscribir' }}</p>
                @endif
            </td>
            <td style="width: 30%;">&nbsp;</td>
        </tr>
    </table>
</div>
</body>
</html>
