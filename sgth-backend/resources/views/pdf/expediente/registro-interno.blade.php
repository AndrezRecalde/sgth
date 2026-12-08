<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Hoja de registro interno</title>
@include('pdf._estilos-documento')
    <style>
        /* El membrete, el pie, el título, el cintillo, las tablas y la firma
           son los del estilo de casa (`pdf._estilos-documento`). La hoja
           llevaba su propia copia, y un ajuste a la casa no le llegaba
           (revisión de los PDF, A1; 2026-12-08). */
        .titulo .acto { font-size: 11px; color: #3d4d46; margin-top: 1px; }
        table.datos td, table.datos th { padding: 5px 8px; }
        table.datos td.label { width: 26%; }
        table.datos th {
            border: 0.7px solid #c6d2cc;
            font-size: 8.5px;
            letter-spacing: 0.5px;
            text-transform: uppercase;
            color: #3d4d46;
            background: #f2f6f4;
            text-align: left;
            vertical-align: middle;
        }
        .rubro-base { font-size: 8.5px; color: #5b6b63; }
        .explicacion { text-align: justify; font-size: 10.5px; margin-bottom: 4px; }
        .nota { margin: 6px 0 0 0; }
        .firmas { margin-top: 30px; }
        /* El espacio para la rúbrica y el sello, el mismo de la acción. */
        .firma-rotulo { margin-bottom: 36px; }

@include('pdf.expediente.partials.anulada-estilos')
@include('pdf.expediente.partials.vista-previa-estilos')
    </style>
</head>
<body>
@if($vistaPrevia ?? false)
    @include('pdf.expediente.partials.vista-previa-marca')
@endif
@php
    // La de una terminación con algo que pagar (fase 4.5) y la del reintegro
    // por despido ineficaz (fase 4.5b); las demás no la traen.
    // La vista previa de lo que todavía no se registra (fase 6.2).
    $vistaPrevia ??= false;
    $corresponde ??= null;
    // La unidad de Talento Humano de Estructura, con su nombre tal cual: la
    // pone AccionPersonalPdfService (revisión de los PDF, A2).
    $dependencia ??= \App\Services\Estructura\DependenciaDelDocumento::TALENTO_HUMANO;

    $reintegro = $movimiento->esReintegroPorDespidoIneficaz();
    $terminacion = $reintegro ? $movimiento->movimientoRelacionado : null;
    $fmtFecha = fn ($f) => $f ? \Carbon\Carbon::parse($f)->format('d/m/Y') : null;
    $dinero = fn ($v) => $v !== null ? '$ '.number_format((float) $v, 2) : null;
    // Un valor ausente es una raya tenue, como en la acción: se ve que el dato
    // no está (revisión de los PDF, B2).
    $dato = fn ($v) => filled($v) ? e($v) : '<span class="vacio">—</span>';

    $nombre = trim(($servidor?->apellido ?? '').' '.($servidor?->segundo_apellido ?? '').' '.($servidor?->nombre ?? '').' '.($servidor?->segundo_nombre ?? ''));
    $causal = $movimiento->causal();
    $baseLegal = $causal?->esDelCodigoDelTrabajo()
        ? $causal->baseLegal()
        : $movimiento->clase?->baseLegalEnElCodigoDelTrabajo();
    $esIngreso = (bool) $movimiento->tipo_movimiento?->creaVinculo();
    $cambia = $movimiento->cambiaElContratoDeTrabajo();

    // Lo que no cambia sigue igual: en el cambio, lo vacío es «sin cambio».
    $propuesta = [
        'unidad'       => $movimiento->unidadDestino?->nombre,
        'puesto'       => $movimiento->puestoDestino?->cargo?->nombre,
        'remuneracion' => $movimiento->remuneracion_propuesta,
        'lugar'        => filled($movimiento->lugar_trabajo) ? $movimiento->lugar_trabajo : null,
    ];
    // Una terminación no deja situación propuesta: cierra el vínculo, y la
    // casilla va con la raya. Lo mismo un ingreso que no trae el dato.
    $sinCambio = $movimiento->cierraElVinculo() ? null : 'Sin cambio';
    $propuesto = fn (?string $valor) => $dato($valor ?? ($cambia || ! $esIngreso ? $sinCambio : null));

    // La orden judicial se arma con lo que hay, como la sentencia de la
    // restitución en la acción (revisión de los PDF, B5).
    $causaJudicial = collect([
        $movimiento->causa_judicial_numero ? 'Causa N.º '.$movimiento->causa_judicial_numero : null,
        $movimiento->unidad_judicial,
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
        <p class="sello">Registro anulado</p>
        <div class="detalle">
            Este acto quedó sin efecto{{ $movimiento->motivo_anulacion ? ': '.$movimiento->motivo_anulacion : '.' }}
        </div>
    </div>
@endif

<div class="titulo">
    <div class="supra">Código del Trabajo</div>
    <h1>Hoja de registro interno</h1>
    <div class="acto">{{ $movimiento->etiqueta() }}{{ $causal ? ' — '.$causal->etiqueta() : '' }}</div>
    <div class="regla"></div>
</div>

<div class="bloque-titulo">Trabajador</div>
<table class="datos">
    {{-- Decía «Nombres y apellidos» y el valor empieza por los apellidos (B3). --}}
    <tr><td class="label">Apellidos y nombres</td><td class="mayus">{!! $dato($nombre) !!}</td></tr>
    <tr><td class="label">Cédula</td><td>{!! $dato($servidor?->cedula) !!}</td></tr>
</table>

<div class="bloque-titulo">Situación actual y propuesta</div>
<table class="datos">
    <tr>
        <th style="width: 26%;"></th>
        <th>Actual</th>
        <th>Propuesta</th>
    </tr>
    <tr>
        <td class="label">Unidad</td>
        {{-- El reintegrado sí tuvo vínculo: lo cortó la terminación que el juez deja sin efecto (hallazgo T12). --}}
        <td>{!! $terminacion
            ? e('Sin vínculo'.($terminacion->fecha_efectiva ? ' desde el '.$fmtFecha($terminacion->fecha_efectiva) : ''))
            : ($esIngreso ? 'Sin vínculo previo' : $dato($movimiento->unidadOrigen?->nombre)) !!}</td>
        <td>{!! $propuesto($propuesta['unidad']) !!}</td>
    </tr>
    <tr>
        <td class="label">Puesto</td>
        <td>{!! $dato($esIngreso ? null : $movimiento->puestoOrigen?->cargo?->nombre) !!}</td>
        <td>{!! $propuesto($propuesta['puesto']) !!}</td>
    </tr>
    <tr>
        <td class="label">Remuneración</td>
        <td>{!! $dato($esIngreso ? null : $dinero($movimiento->remuneracion_origen)) !!}</td>
        <td>{!! $propuesto($dinero($propuesta['remuneracion'])) !!}</td>
    </tr>
    <tr>
        <td class="label">Lugar de trabajo</td>
        <td>{!! $dato($esIngreso ? null : $movimiento->lugar_trabajo_origen) !!}</td>
        <td>{!! $propuesto($propuesta['lugar']) !!}</td>
    </tr>
</table>

<div class="bloque-titulo">Acto</div>
<table class="datos">
    <tr><td class="label">Rige desde</td><td>{!! $dato($fmtFecha($movimiento->fecha_efectiva)) !!}</td></tr>
    @if($movimiento->fecha_inicio)
        <tr><td class="label">Período</td><td>del {{ $fmtFecha($movimiento->fecha_inicio) }} al {!! $dato($fmtFecha($movimiento->fecha_fin)) !!}</td></tr>
    @endif
    @if($esIngreso && $movimiento->numero_contrato)
        <tr><td class="label">Contrato de trabajo</td><td>N.º {{ $movimiento->numero_contrato }}</td></tr>
    @endif
    @if($movimiento->resolucion_numero)
        {{-- El incremento en lote no tiene adenda: su documento es el acuerdo
             de la tabla sectorial o la cláusula del contrato colectivo (fase 4.6). --}}
        <tr><td class="label">{{ $cambia && ! $movimiento->lote_id ? 'Adenda' : 'Documento de origen' }}</td><td>N.º {{ $movimiento->resolucion_numero }}</td></tr>
    @endif
    @if($reintegro)
        <tr>
            <td class="label">Deja sin efecto</td>
            <td>{!! $dato($terminacion?->causal()?->etiqueta() ?? $terminacion?->etiqueta()) !!}{{ $terminacion?->codigo_registro ? ' ('.$terminacion->codigo_registro.')' : '' }}{{ $terminacion?->fecha_efectiva ? ', del '.$fmtFecha($terminacion->fecha_efectiva) : '' }}</td>
        </tr>
        <tr>
            <td class="label">Orden judicial</td>
            <td>{{ $causaJudicial !== '' ? $causaJudicial.': ' : '' }}{{ $movimiento->ordenJudicial() }}</td>
        </tr>
    @endif
    @if($movimiento->fecha_presentacion_renuncia)
        <tr><td class="label">Renuncia presentada</td><td>El {{ $fmtFecha($movimiento->fecha_presentacion_renuncia) }}</td></tr>
    @endif
    @if($movimiento->fecha_consentimiento)
        <tr><td class="label">Consentimiento del trabajador</td><td>Por escrito, del {{ $fmtFecha($movimiento->fecha_consentimiento) }}</td></tr>
    @endif
    @if($descuento)
        {{-- El valor lo calcula Financiero: el SGTH es informativo (2026-10-20). --}}
        <tr><td class="label">Efecto en la remuneración</td><td>{{ $descuento['detalle'] }}{{ $descuento['base'] !== null ? ' ('.$dinero($descuento['base']).')' : '' }}; el valor lo calcula Financiero</td></tr>
    @endif
    @if($baseLegal)
        <tr><td class="label">Base legal</td><td>{{ $baseLegal }}</td></tr>
    @endif
</table>

@if($corresponde)
    {{-- Sin montos: la liquidación la calcula Financiero (2026-10-20). --}}
    <div class="bloque-titulo">{{ $corresponde['tipo'] === 'reintegro' ? 'Lo que corresponde al reintegro' : 'Lo que corresponde a la terminación' }}</div>
    <table class="datos">
        <tr>
            <th>Rubro</th>
            <th>Detalle</th>
        </tr>
        @foreach($corresponde['rubros'] as $rubro)
            <tr>
                <td>{{ $rubro['concepto'] }}<br><span class="rubro-base">{{ $rubro['base_legal'] }}</span></td>
                <td>{{ $rubro['detalle'] }}</td>
            </tr>
        @endforeach
    </table>
    <div class="nota">
        @if($corresponde['tipo'] === 'reintegro')
            Con una remuneración de {{ $dinero($corresponde['remuneracion']) ?? '—' }}
            @if($corresponde['dias_fuera'])
                y {{ $corresponde['dias_fuera'] }} días fuera, del {{ $fmtFecha($corresponde['desde']) }} al {{ $fmtFecha($corresponde['hasta']) }}.
            @else
                y sin días fuera.
            @endif
        @else
            {{-- Los años con punto decimal, como el resto del sistema
                 (decidido el 2026-11-16; revisión de los PDF, B4). --}}
            Con una remuneración de {{ $dinero($corresponde['remuneracion']) ?? '—' }} y servicio desde el
            {{ $fmtFecha($corresponde['desde']) }}{{ $corresponde['anios_servicio'] !== null ? ': '.number_format($corresponde['anios_servicio'], 2, '.', ',').' años' : '' }}.
        @endif
        {{ $corresponde['nota'] }}
    </div>
@endif

<div class="bloque-titulo">Explicación</div>
<div class="explicacion">{{ $movimiento->descripcion }}</div>

<div class="nota">
    A los obreros los rige el Código del Trabajo, no la Ley Orgánica de Servicio Público: no se les emite acción de
    personal. Su contrato y sus adendas los firman el empleador y el trabajador; esta hoja deja constancia del acto en
    el expediente.
</div>

{{-- Una sola firma, centrada en una columna como la toma de posesión de la
     acción (revisión de los PDF, M6). --}}
<div class="firmas">
    <table>
        <tr>
            <td style="width: 30%;">&nbsp;</td>
            <td style="width: 40%;">
                <div class="firma-rotulo">{{ $firmaTalentoHumano['rotulo'] }}</div>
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
