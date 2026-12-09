<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Acción de Personal</title>
@include('pdf._estilos-documento')
    <style>
        /* El pie, las tablas de datos y las firmas son los del estilo de casa
           (`pdf._estilos-documento`). Aquí va solo lo propio del formato del
           Ministerio. La acción llevaba una copia entera de esos estilos, y un
           ajuste a la casa no le llegaba (revisión de los PDF, A1;
           2026-12-08). El membrete, el título y el cintillo de la casa no se
           usan: desde el 2026-12-09 el encabezado es el recuadro del formato. */

        /* ── La primera hoja va apretada ──────────────────────────── */
        /* Un encabezado no se queda al pie de una hoja con su tabla en la
           siguiente. «REGISTRO Y CONTROL» se imprimía al pie de la primera
           página y su única fila caía sola en la segunda (hallazgo N7). Desde
           T7 encabeza la segunda hoja: al pie de la primera, una explicación de
           nueve líneas lo empujaba y el documento salía en tres. La primera
           hoja va apretada —márgenes, rellenos e interlineado— para que con
           la explicación al tope quepan las firmas, sin quitarles espacio. */
        table.datos { margin-bottom: 8px; }
        table.datos td { line-height: 1.3; }
        .bloque-junto { page-break-inside: avoid; }
        .bloque-titulo { padding-bottom: 2px; margin: 0 0 4px 0; }
        .explicacion {
            text-align: justify;
            font-size: 10.5px;
            line-height: 1.4;
            margin-bottom: 8px;
        }
        .respaldo {
            margin-top: 3px;
            font-size: 9.5px;
            color: #3d4d46;
        }

        /* ── Situación actual vs propuesta ────────────────────────── */
        table.situacion {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 6px;
        }
        table.situacion th {
            font-size: 9px;
            font-weight: bold;
            letter-spacing: 1.2px;
            text-transform: uppercase;
            padding: 4px 8px;
            background: #17593f;
            color: #ffffff;
            width: 50%;
        }
        table.situacion th.propuesta { background: #2f7d5c; }
        /* Con clase propia: `table.situacion td` alcanzaba también las celdas
           de la tabla de campos que va dentro. */
        table.situacion td.columna {
            vertical-align: top;
            width: 50%;
            padding: 5px 8px;
            border: 0.7px solid #c6d2cc;
            line-height: 1.3;
        }
        /* Etiqueta y valor en la misma línea, cada uno en su celda. Iban en
           `span` en línea, y la etiqueta, más pequeña y alineada arriba,
           quedaba más alta que su valor; «Partida presupuestaria» ocupaba todo
           su ancho y el número se le pegaba (revisión de los PDF, A4 y B7).
           La letra subió de 7,5 a 9 px y el gris se oscureció: por debajo de
           7 pt, el gris claro se pierde en una fotocopia (A5). */
        table.campos { width: 100%; border-collapse: collapse; }
        table.campos td {
            border: none;
            padding: 0 0 1px 0;
            vertical-align: baseline;
            line-height: 1.3;
        }
        table.campos td.label {
            width: 40%;
            padding-right: 6px;
            font-size: 9px;
            font-weight: bold;
            letter-spacing: 0.3px;
            text-transform: uppercase;
            color: #3d4d46;
        }
        table.campos td.valor { font-size: 10px; }
        table.campos td.fuerte { font-weight: bold; }
        .nota-situacion { font-size: 10px; color: #5b6b63; font-style: italic; }

        /* ── Firmas ───────────────────────────────────────────────── */
        /* Las de la casa, con más espacio para la rúbrica y el sello: la
           acción la firman la autoridad nominadora y Talento Humano. */
        .firma-rotulo { margin-bottom: 36px; }

        .juramento {
            text-align: justify;
            font-size: 11px;
            line-height: 1.7;
            padding: 10px 14px;
            border-left: 2.5px solid #17593f;
            background: #f6faf8;
            margin-bottom: 14px;
        }

        .page-break { page-break-before: always; }

        /* ── Formato del Ministerio (fase 6.1) ─────────────────────── */
        /* Una casilla de marcar: un cuadro con borde y la X dentro. Los
           símbolos de casilla de la fuente no salen iguales en todos los
           visores; un borde, sí. */
        .caja {
            display: inline-block;
            width: 9px;
            height: 9px;
            line-height: 9px;
            border: 0.8px solid #1c2321;
            text-align: center;
            font-size: 8px;
            font-weight: bold;
            margin-right: 4px;
            vertical-align: middle;
        }
        /* El acto de origen con las mismas reglas que la rejilla: sin el
           interlineado corto, el cuadro quedaba más alto que su etiqueta
           (revisión de los PDF, M5). */
        table.acto-origen { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
        table.acto-origen td {
            border: 0.7px solid #c6d2cc;
            padding: 3px 8px;
            font-size: 9.5px;
            line-height: 1.2;
            vertical-align: middle;
        }
        table.acto-origen td.label {
            font-weight: bold;
            font-size: 8.5px;
            text-transform: uppercase;
            color: #3d4d46;
            background: #f2f6f4;
        }
        /* Las 23 casillas, de 8 a 9 px (A5). */
        table.rejilla { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
        table.rejilla td {
            border: 0.7px solid #c6d2cc;
            padding: 2px 6px;
            font-size: 9px;
            line-height: 1.2;
            letter-spacing: 0.2px;
            text-transform: uppercase;
            color: #3d4d46;
            vertical-align: middle;
            width: 25%;
        }
        table.rejilla td.marcada { background: #e6f1ec; color: #17593f; font-weight: bold; }
        .base-legal { font-size: 9.5px; color: #3d4d46; margin-bottom: 3px; }

@include('pdf.expediente.partials.anulada-estilos')
@include('pdf.expediente.partials.vista-previa-estilos')
        /* ── El encabezado y la ficha del servidor (2026-12-09) ────── */
        /* Como el formato que usan otras instituciones (el usuario adjuntó el
           de la Defensoría del Pueblo): un recuadro con el logo y la
           institución a un lado y el documento, su número y su fecha al otro;
           debajo, el acto de origen y la ficha del servidor. El membrete va
           dentro del recuadro, así que la hoja ya no le reserva la franja de
           arriba. */
        @page { margin: 12mm 14mm 20mm 14mm; }
        table.ficha { width: 100%; border-collapse: collapse; table-layout: fixed; }
        table.ficha + table.ficha { margin-top: -1px; }
        table.ficha td { border: 0.8px solid #3d4d46; padding: 4px 8px; font-size: 10px; vertical-align: middle; }

        .ficha-encabezado { table-layout: auto; }
        .ficha-encabezado td.logo { padding: 6px 8px; }
        .ficha-encabezado td.caja-ap { padding: 0; }
        table.logo-interna, table.caja-interna { width: 100%; border-collapse: collapse; }
        table.logo-interna td { border: none; padding: 0; vertical-align: middle; }
        table.logo-interna img { max-height: 15mm; }
        table.logo-interna td.institucion { font-size: 8px; color: #3d4d46; text-transform: uppercase; letter-spacing: 0.3px; padding-left: 6px; }
        table.logo-interna td.institucion strong { display: block; font-size: 9px; color: #17593f; letter-spacing: 0; margin-bottom: 2px; }
        /* Solo las líneas de adentro: las de afuera las pone la celda. */
        table.caja-interna td { border: none; padding: 5px 8px; font-size: 10px; }
        table.caja-interna tr + tr td { border-top: 0.8px solid #3d4d46; }
        table.caja-interna td.v { border-left: 0.8px solid #3d4d46; text-align: center; font-weight: bold; color: #17593f; }
        table.caja-interna td.nombre-ap { text-align: center; font-weight: bold; font-size: 11px; letter-spacing: 0.6px; color: #17593f; padding: 8px; }
        table.caja-interna td.l { font-weight: bold; font-size: 9.5px; }

        /* Los valores arriba y su rótulo debajo; en la segunda franja, al revés. */
        .ficha-servidor td { text-align: center; }
        .ficha-servidor td.valor { font-size: 10.5px; height: 16px; }
        .ficha-servidor td.rotulo { font-weight: bold; font-size: 9.5px; text-transform: uppercase; letter-spacing: 0.4px; background: #f6faf8; }
        .ficha-servidor td.rotulo-sup { font-size: 9px; color: #3d4d46; background: #f6faf8; }

        .ficha-segunda { font-size: 9px; color: #3d4d46; text-align: right; margin: 4px 2px 8px 0; }
        /* La fila del acto de origen va pegada al encabezado y a la ficha. */
        table.ficha.acto-origen { margin-bottom: 0; }

        /* ── Bordes en todo el documento (2026-12-09) ─────────────── */
        /* Cada sección en su recuadro, con el título dentro, en una franja:
           la hoja se lee como un formulario. */
        .bloque-titulo {
            border: 0.8px solid #3d4d46;
            border-bottom: none;
            background: #eef3f0;
            padding: 4px 8px;
            margin: 10px 0 0 0;
        }
        table.datos { margin-bottom: 0; }
        table.datos td { border: 0.8px solid #3d4d46; }
        table.datos + table.datos { margin-top: -1px; }
        .explicacion { border: 0.8px solid #3d4d46; padding: 6px 8px; margin-bottom: 0; }
        table.rejilla { margin-top: -1px; margin-bottom: 0; }
        table.rejilla td { border: 0.8px solid #3d4d46; }
        table.situacion { margin-top: 10px; margin-bottom: 0; }
        table.situacion th, table.situacion td.columna { border: 0.8px solid #3d4d46; }
        .firmas { margin-top: 10px; }
        .firmas table td { border: 0.8px solid #3d4d46; padding: 6px 8px 8px 8px; }
        /* La toma de posesión, un solo recuadro de lado a lado. */
        .firmas-posesion { margin-top: -1px; }
        .firmas-posesion table td { border-left: none; border-right: none; }
        .firmas-posesion table td.izq { border-left: 0.8px solid #3d4d46; }
        .firmas-posesion table td.der { border-right: 0.8px solid #3d4d46; }
        .juramento { border: 0.8px solid #3d4d46; margin-bottom: 0; }
        .juramento + table.datos { margin-top: -1px; }
        /* La notificación en persona todavía sin registrar: dice que el bloque
           se llena a mano al entregarla, dentro de su recuadro. */
        .nota-a-mano {
            font-size: 8.5px;
            font-style: italic;
            color: #6b7c74;
            border-left: 0.8px solid #3d4d46;
            border-right: 0.8px solid #3d4d46;
            margin: 0;
            padding: 3px 8px;
        }
        .ficha-segunda { margin-bottom: 0; }
    </style>
</head>
<body>
@if($vistaPrevia ?? false)
    @include('pdf.expediente.partials.vista-previa-marca')
@endif

@php
    $apellidosServidor = trim(collect([
        $servidor->apellido, $servidor->segundo_apellido,
    ])->filter()->join(' '));
    $nombresServidor = trim(collect([
        $servidor->nombre, $servidor->segundo_nombre,
    ])->filter()->join(' '));

    $fmtFecha = fn ($f) => $f ? \Carbon\Carbon::parse($f)->locale('es')->isoFormat('DD/MM/YYYY') : null;
    $fmtRmu = fn ($v) => $v !== null ? ('$ '.number_format((float) $v, 2)) : null;

    // Un valor ausente se imprime como raya tenue, no como texto normal: en un
    // documento oficial conviene que se vea que el dato no aplica.
    $dato = fn ($v) => filled($v)
        ? e($v)
        : '<span class="vacio">—</span>';

    // El código lo genera el sistema al registrar la acción. 'codigo' es un
    // campo libre que casi nunca se llena, y era el que se imprimía antes.
    $codigoImpreso = $movimiento->codigo_registro ?: $movimiento->codigo;

    $esIngreso = $movimiento->tipo_movimiento === \App\Enums\TipoMovimientoPersonal::INGRESO;

    // El reintegro devuelve al servidor al puesto que conservó durante la
    // ausencia (fase 2.4), y la amonestación escrita no lo mueve (fase 2.5): la
    // situación propuesta es la misma que la actual.
    $esReintegro = $movimiento->tipo_movimiento === \App\Enums\TipoMovimientoPersonal::REINTEGRO;
    // El del ascendido que no superó la prueba sí cambia de puesto: vuelve al
    // que tenía (fase 3.3).
    $reintegroDelAscenso = $esReintegro && $movimiento->esReintegroDelAscenso();
    $esReintegro = $esReintegro && ! $reintegroDelAscenso;
    $esAscenso = $movimiento->tipo_movimiento === \App\Enums\TipoMovimientoPersonal::ASCENSO;
    $mismoPuesto = $esReintegro
        || $movimiento->subtipo_movimiento === \App\Enums\SubtipoMovimientoPersonal::AMONESTACION_ESCRITA
        // El nombramiento definitivo: el mismo puesto, ahora permanente (fase 3.2).
        || $movimiento->tipo_movimiento === \App\Enums\TipoMovimientoPersonal::NOMBRAMIENTO_DEFINITIVO;
    $ausenciaQueCierra = $esReintegro ? $movimiento->movimientoRelacionado : null;

    // La restitución vuelve por sentencia (fase 2.6): dice qué cesación deja
    // sin efecto y con qué causa judicial.
    $esRestitucion = $movimiento->tipo_movimiento === \App\Enums\TipoMovimientoPersonal::RESTITUCION;
    $cesacionSinEfecto = $esRestitucion ? $movimiento->movimientoRelacionado : null;


    // Situación actual: se toman los valores congelados en la acción, no los
    // que el puesto tenga hoy. Un documento reimpreso años después debe seguir
    // mostrando las cifras que tuvo el original.
    $rmuOrigen = $movimiento->remuneracion_origen ?? $movimiento->puestoOrigen->rmu ?? null;
    $partidaOrigen = $movimiento->partidaOrigen->codigo
        ?? $movimiento->puestoOrigen->partidaPresupuestaria->codigo
        ?? null;

    // Propuesta: manda lo fijado en la acción; el puesto destino es el respaldo.
    $puestoPropuesto = $mismoPuesto ? $movimiento->puestoOrigen : $movimiento->puestoDestino;
    $unidadPropuesta = $mismoPuesto ? $movimiento->unidadOrigen : $movimiento->unidadDestino;
    $rmuPropuesta = $mismoPuesto
        ? $rmuOrigen
        : ($movimiento->remuneracion_propuesta ?? $movimiento->puestoDestino->rmu ?? null);
    $partidaPropuesta = $mismoPuesto
        ? $partidaOrigen
        : ($movimiento->partidaPresupuestaria->codigo
            ?? $movimiento->puestoDestino->partidaPresupuestaria->codigo
            ?? null);

    // El grupo y la denominación con que se firmó (fase 7.1b): congelados en
    // la acción, para que una revisión de la clasificación posterior no
    // reescriba el documento. Lo anterior a la fase lee el puesto, como antes.
    $grupoOrigen = $movimiento->grupoOcupacionalOrigen ?? $movimiento->puestoOrigen?->grupoOcupacional;
    $cargoOrigen = $movimiento->cargoOrigen ?? $movimiento->puestoOrigen?->cargo;
    $grupoPropuesto = $mismoPuesto
        ? $grupoOrigen
        : ($movimiento->grupoOcupacionalDestino ?? $puestoPropuesto?->grupoOcupacional);
    $cargoPropuesto = $mismoPuesto
        ? $cargoOrigen
        : ($movimiento->cargoDestino ?? $puestoPropuesto?->cargo);

    // ── El formato del Ministerio (diseño, 6.5; fase 6.1) ──────────
    // Los arma AccionPersonalPdfService; quien renderiza la vista sin él
    // —una prueba— los recibe vacíos.
    $modalidadActual = $modalidadActual ?? null;
    // La vista previa de lo que todavía no se registra (fase 6.2).
    $vistaPrevia = $vistaPrevia ?? false;
    $modalidadPropuesta = $modalidadPropuesta ?? null;
    $reemplazo = $reemplazo ?? null;

    // La fecha de emisión es la de suscripción, no la de vigencia.
    // En la vista previa de un borrador todavía no hay: se fija al suscribir.
    $emision = $movimiento->fechaDeEmision() ?? ($vistaPrevia ? null : $movimiento->fecha_efectiva);
    $casilla = $movimiento->casilla();
    $textoCasilla = $movimiento->textoDeLaCasilla();
    $casillas = \App\Enums\CasillaAccionPersonal::cases();

    // Las temporales dicen «hasta», y en vez de la situación propuesta, el
    // período: la comisión y la licencia no mueven al servidor de su puesto.
    $esTemporal = $movimiento->esAusenciaTemporal();
    $esSubrogacion = $movimiento->tipo_movimiento === \App\Enums\TipoMovimientoPersonal::SUBROGACION;
    $hasta = ($esTemporal || $esSubrogacion) ? $movimiento->fecha_fin : null;
    // El encargo sin fin dura hasta la designación del titular (fase 5.2).
    $encargoSinFin = $esSubrogacion && ! $movimiento->fecha_fin;

    // La unidad de Talento Humano de Estructura, con su nombre tal cual: la
    // pone AccionPersonalPdfService (revisión de los PDF, A2).
    $dependencia ??= \App\Services\Estructura\DependenciaDelDocumento::TALENTO_HUMANO;

    // La toma de posesión la firma el servidor: «Funcionaria» o «Funcionario»
    // según su género. Sin género registrado, la forma de siempre (M4).
    $rotuloFuncionario = $servidor->genero === 'femenino' ? 'Funcionaria' : 'Funcionario';
@endphp

@include('pdf._pie-institucional')

{{-- El encabezado del formato (2026-12-09): el logo y la institución, con la
     unidad de Talento Humano de Estructura, a la izquierda; a la derecha, el
     documento, su número y su fecha de emisión. Hace las veces del membrete de
     la casa. Se arma una vez y se repite al empezar la segunda hoja. --}}
@php ob_start(); @endphp
<table class="ficha ficha-encabezado">
    <tr>
        <td class="logo" style="width: 62%;">
            <table class="logo-interna">
                <tr>
                    <td style="width: 42%;">
                        @if(($logo ?? '') !== '' && file_exists($logo))
                            <img src="{{ $logo }}" alt="">
                        @endif
                    </td>
                    <td class="institucion">
                        <strong>{{ $identidad['nombre_oficial'] ?? '' }}</strong>
                        {{ $dependencia }}
                    </td>
                    @if(($logoSecundario ?? '') !== '' && file_exists($logoSecundario))
                        <td style="width: 18%; text-align: right;">
                            <img src="{{ $logoSecundario }}" alt="">
                        </td>
                    @endif
                </tr>
            </table>
        </td>
        <td class="caja-ap" style="width: 38%;">
            <table class="caja-interna">
                <tr><td class="nombre-ap" colspan="2">ACCIÓN DE PERSONAL</td></tr>
                <tr>
                    <td class="l" style="width: 32%;">N.º</td>
                    <td class="v">{{ $vistaPrevia ? 'VISTA PREVIA' : ($codigoImpreso ?: 'S/N') }}</td>
                </tr>
                <tr>
                    <td class="l">Fecha</td>
                    {{-- La de emisión; un borrador todavía no la tiene. --}}
                    <td class="v">{{ $emision ? $fmtFecha($emision) : ($vistaPrevia ? 'Al suscribir' : '—') }}</td>
                </tr>
            </table>
        </td>
    </tr>
</table>
@php $encabezadoFicha = ob_get_clean(); @endphp
{!! $encabezadoFicha !!}

{{-- El decreto, acuerdo o resolución que la origina, como en el documento de
     hoy: una sola fila con las tres casillas, el número y la fecha. --}}
<table class="ficha acto-origen">
    <tr>
        @foreach(\App\Enums\TipoActoDeOrigen::cases() as $tipoActo)
            <td style="width: 16%;"><span class="caja">{!! $movimiento->acto_origen_tipo === $tipoActo ? 'X' : '&nbsp;' !!}</span>{{ $tipoActo->etiqueta() }}</td>
        @endforeach
        <td class="label" style="width: 8%;">N.º</td>
        <td style="width: 22%;">{!! $dato($movimiento->acto_origen_numero) !!}</td>
        <td class="label" style="width: 8%;">Fecha</td>
        <td>{!! $dato($fmtFecha($movimiento->acto_origen_fecha)) !!}</td>
    </tr>
</table>

@if($vistaPrevia)
    @include('pdf.expediente.partials.vista-previa-sello')
@endif

@if($anulada ?? false)
    <div class="anulada">
        <p class="sello">Acción de personal anulada</p>
        <p class="detalle">
            Este documento quedó sin efecto y no surte ninguna consecuencia
            jurídica ni administrativa.
        </p>
        @if($movimiento->motivo_anulacion)
            <p class="motivo"><strong>Motivo:</strong> {{ $movimiento->motivo_anulacion }}</p>
        @endif
    </div>
@endif

{{-- La ficha del servidor como el formato (2026-12-09): el valor arriba y su
     rótulo debajo; en la segunda franja, el rótulo arriba. Sin el número de
     afiliación al IESS, que el sistema no guarda, ni el comprobante de
     votación (decidido con el usuario). --}}
@php
    // La fecha de la casa, sin cero a la izquierda (revisión de los PDF, M1).
    $fechaEnLetras = fn ($f) => $f ? \Carbon\Carbon::parse($f)->locale('es')->isoFormat('D [de] MMMM [de] YYYY') : null;
@endphp
<table class="ficha ficha-servidor">
    <colgroup>
        @for($i = 0; $i < 6; $i++)<col style="width: 16.66%;">@endfor
    </colgroup>
    <tr>
        <td class="valor" colspan="3">{!! $dato($apellidosServidor ? mb_strtoupper($apellidosServidor) : null) !!}</td>
        <td class="valor" colspan="3">{!! $dato($nombresServidor ? mb_strtoupper($nombresServidor) : null) !!}</td>
    </tr>
    <tr>
        <td class="rotulo" colspan="3">Apellidos</td>
        <td class="rotulo" colspan="3">Nombres</td>
    </tr>
    <tr>
        <td class="rotulo-sup" colspan="3">N.º de cédula de ciudadanía</td>
        <td class="rotulo-sup" colspan="3">Rige a partir de:</td>
    </tr>
    <tr>
        <td class="valor" colspan="3">{!! $dato($servidor->cedula) !!}</td>
        <td class="valor" colspan="3">
            {!! $dato($fechaEnLetras($movimiento->fecha_efectiva)) !!}
            {{-- Las temporales dicen hasta cuándo; el encargo sin fin, hasta la
                 designación del titular (fase 5.2). --}}
            @if($hasta || $encargoSinFin)
                <br>hasta {{ $hasta ? $fechaEnLetras($hasta) : 'la designación del titular' }}
            @endif
        </td>
    </tr>
</table>

<div class="bloque-titulo">Explicación</div>
<div class="explicacion">
    {{-- La base legal que pone la clase, congelada al suscribir (fase 6.1). --}}
    @if($movimiento->baseLegalImpresa())
        <div class="base-legal"><strong>Base legal:</strong> {{ $movimiento->baseLegalImpresa() }}</div>
    @endif
    {{ $movimiento->descripcion }}
    {{-- Fase 2.3: a dónde va y cuánto dura. Hasta aquí la institución iba,
         si iba, en la explicación, y el período solo salía en la suspensión. --}}
    @if($movimiento->institucion_destino && ! $esTemporal)
        <div class="respaldo">
            <strong>Institución de destino:</strong> {{ $movimiento->institucion_destino }}
        </div>
    @endif
    @if($ausenciaQueCierra)
        {{-- Fase 2.4: qué ausencia cierra y hasta cuándo duró. --}}
        @php
            $cierra = ($ausenciaQueCierra->etiquetaAusencia() ?? $ausenciaQueCierra->etiqueta())
                .($ausenciaQueCierra->codigo_registro ? " ({$ausenciaQueCierra->codigo_registro})" : '')
                .($ausenciaQueCierra->fecha_inicio
                    ? ', del '.$fmtFecha($ausenciaQueCierra->fecha_inicio)
                        .($ausenciaQueCierra->fecha_fin ? ' al '.$fmtFecha($ausenciaQueCierra->fecha_fin) : '')
                    : '');
        @endphp
        <div class="respaldo">
            <strong>Termina:</strong> {{ $cierra }}. El último día de la ausencia es el
            {{ $fmtFecha($movimiento->fecha_efectiva?->copy()->subDay()) }}.
        </div>
    @endif
    @if($esRestitucion)
        @if($cesacionSinEfecto)
            <div class="respaldo">
                <strong>Deja sin efecto:</strong>
                {{ $cesacionSinEfecto->causal()?->etiqueta() ?? $cesacionSinEfecto->etiqueta() }}{{ $cesacionSinEfecto->codigo_registro ? " ({$cesacionSinEfecto->codigo_registro})" : '' }}{{ $cesacionSinEfecto->fecha_efectiva ? ', que rigió desde el '.$fmtFecha($cesacionSinEfecto->fecha_efectiva) : '' }}.
            </div>
        @endif
        {{-- Se arma con lo que hay: sin un dato quedaba «causa N.º , ;
             dictada el …» (revisión de los PDF, B5). --}}
        @php
            $sentencia = collect([
                collect([
                    $movimiento->causa_judicial_numero ? 'causa N.º '.$movimiento->causa_judicial_numero : null,
                    $movimiento->unidad_judicial,
                ])->filter()->join(', '),
                collect([
                    $movimiento->fecha_sentencia ? 'dictada el '.$fmtFecha($movimiento->fecha_sentencia) : null,
                    $movimiento->fecha_ejecutoria ? 'ejecutoriada el '.$fmtFecha($movimiento->fecha_ejecutoria) : null,
                ])->filter()->join(' y '),
            ])->filter()->join('; ');
        @endphp
        <div class="respaldo">
            <strong>Sentencia:</strong> {!! $dato($sentencia) !!} (LOSEP Art. 46).
        </div>
        <div class="respaldo">
            <strong>Remuneraciones dejadas de percibir:</strong>
            {!! $dato($fmtRmu($movimiento->remuneraciones_dejadas_de_percibir)) !!}
        </div>
    @endif
    @if($movimiento->para_estudios_o_eventos)
        <div class="respaldo">
            Al terminar la comisión, el servidor debe servir en la institución un tiempo igual
            al de su duración (LOSEP Art. 30).
        </div>
    @endif
    @if($movimiento->supuesto_provisional_propuesto)
        {{-- Fase 3.2: para qué se da el provisional, y el acta del concurso del de prueba. --}}
        <div class="respaldo">
            <strong>Nombramiento provisional:</strong> {{ $movimiento->supuesto_provisional_propuesto->etiqueta() }}
            ({{ $movimiento->supuesto_provisional_propuesto->baseLegal() }}).
        </div>
    @endif
    @if($movimiento->acta_concurso_numero)
        {{-- El acta del concurso, como un respaldo más: en una tabla propia,
             bajo la situación, le quitaba a la primera hoja el renglón que
             necesitaban las firmas del ascenso (hallazgo T7). --}}
        <div class="respaldo">
            <strong>Acta final del concurso:</strong> N.º {{ $movimiento->acta_concurso_numero }}@if($movimiento->acta_concurso_fecha), del {{ $fmtFecha($movimiento->acta_concurso_fecha) }}@endif.
        </div>
    @endif
    @if($esAscenso)
        {{-- Fase 3.3: de prueba por seis meses, con el puesto de antes reservado. --}}
        <div class="respaldo">
            <strong>Ascenso:</strong> nombramiento provisional de prueba por seis meses (LOSEP Arts. 17 b.5 y 68).
            Se le reserva su puesto de {{ $movimiento->puestoOrigen?->cargo?->nombre ?? 'origen' }}: si no supera
            la prueba, vuelve a él con su remuneración anterior.
        </div>
    @endif
    @if($reintegroDelAscenso)
        @php $ascensoNoSuperado = $movimiento->movimientoRelacionado; @endphp
        <div class="respaldo">
            <strong>Vuelve:</strong> no superó el período de prueba del ascenso{{ $ascensoNoSuperado?->codigo_registro ? " ({$ascensoNoSuperado->codigo_registro})" : '' }},
            que rigió desde el {{ $fmtFecha($ascensoNoSuperado?->fecha_efectiva) }}: vuelve a su puesto anterior con
            su remuneración anterior (LOSEP Art. 17 b.5).
        </div>
    @endif
    @if($movimiento->informe_uath_numero)
        {{-- Fase 3.1: el traslado se hace previo informe de la UATH (LOSEP Art. 35).
             En el reintegro del ascendido es el de su evaluación (fase 3.3). --}}
        <div class="respaldo">
            <strong>{{ $reintegroDelAscenso ? 'Informe de la evaluación del período de prueba' : 'Informe técnico de la UATH' }}:</strong>
            {{ $movimiento->informe_uath_numero }}
        </div>
    @endif
    @if($movimiento->resolucion_numero)
        <div class="respaldo">
            <strong>Documento de respaldo:</strong> {{ $movimiento->resolucion_numero }}
        </div>
    @endif
</div>

{{-- Las 23 casillas del formulario, con la de la acción marcada. «Otro»
     lleva el nombre de la acción: una sanción, una cesación sin casilla
     propia. Las demás llevan la causal cuando la casilla no la dice, porque el
     documento ya no tiene título donde se veía (2026-12-09). --}}
<table class="rejilla">
    @foreach(array_chunk($casillas, 4) as $fila)
        <tr>
            @foreach($fila as $i => $c)
                <td class="{{ $c === $casilla ? 'marcada' : '' }}"
                    @if($loop->last && count($fila) < 4) colspan="{{ 5 - count($fila) }}" @endif>
                    <span class="caja">{!! $c === $casilla ? 'X' : '&nbsp;' !!}</span>{{ $c->etiqueta() }}@if($c === $casilla && $textoCasilla): {{ $textoCasilla }}@endif
                </td>
            @endforeach
        </tr>
    @endforeach
</table>

{{-- La situación no se parte: su cabecera se quedaba sola al pie de la hoja
     cuando la primera se desbordaba (hallazgo T7). --}}
<div class="bloque-junto">
<table class="situacion">
    <tr>
        <th>Situación actual</th>
        <th class="propuesta">{{ !empty($descuento) ? 'Efecto en la remuneración' : ($esTemporal ? 'Período' : 'Situación propuesta') }}</th>
    </tr>
    {{-- Cada par en su fila: la etiqueta en una celda y el valor en otra,
         con la misma línea base (revisión de los PDF, A4 y B7). `$fila`
         recibe el valor ya escapado. --}}
    @php
        $fila = fn (string $etiqueta, string $valor, bool $fuerte = false) =>
            '<tr><td class="label">'.e($etiqueta).'</td><td class="valor'.($fuerte ? ' fuerte' : '').'">'.$valor.'</td></tr>';
    @endphp
    <tr>
        <td class="columna">
            @if($esIngreso)
                <div class="nota-situacion">
                    Sin vínculo laboral previo — este es el primer ingreso del servidor.
                </div>
            @elseif($esRestitucion)
                <div class="nota-situacion">
                    Sin vínculo{{ $cesacionSinEfecto?->fecha_efectiva ? ' desde el '.$fmtFecha($cesacionSinEfecto->fecha_efectiva) : '' }}, por la cesación
                    que esta acción deja sin efecto.
                </div>
            @else
                <table class="campos">
                    {!! $fila('Modalidad', $dato($modalidadActual?->etiqueta())) !!}
                    {!! $fila('Dirección', $dato($movimiento->unidadOrigen->nombre ?? null)) !!}
                    {!! $fila('Grupo ocupacional', $dato($grupoOrigen->denominacion_generica ?? null)) !!}
                    {!! $fila('Puesto', $dato($cargoOrigen->nombre ?? null), true) !!}
                    {!! $fila('Grado', $dato($grupoOrigen->grado_codigo ?? null)) !!}
                    {{-- La sede de antes, congelada en el acto como el resto de la
                         columna. Imprimía `lugar_trabajo` —el propuesto—, así que
                         las dos columnas decían lo mismo y el traslado que cambia
                         de sede no podía enseñarlo. El «Esmeraldas» de relleno se
                         retiró: un dato que nadie escribió no se inventa. --}}
                    {!! $fila('Lugar de trabajo', $dato($movimiento->lugar_trabajo_origen)) !!}
                    {!! $fila('R.M.U.', $dato($fmtRmu($rmuOrigen)), true) !!}
                    {!! $fila('Partida presupuestaria', $dato($partidaOrigen)) !!}
                </table>
            @endif
        </td>
        <td class="columna">
        @if(!empty($descuento))
            {{-- Multa o suspensión (2026-10-04): el servidor sigue en su puesto,
                 así que la columna dice lo que Financiero necesita para el rol
                 de pagos. El valor lo calcula Financiero (2026-10-20). --}}
            <table class="campos">
                {!! $fila('Sanción', e($descuento['sancion']), true) !!}
                {!! $fila('Detalle', e($descuento['detalle'])) !!}
                @if($descuento['hasta'])
                    {!! $fila('Período', e('Del '.$fmtFecha($descuento['desde']).' al '.$fmtFecha($descuento['hasta']))) !!}
                @endif
                {!! $fila('R.M.U.', $dato($fmtRmu($descuento['base']))) !!}
            </table>
            <div class="nota-situacion">
                {{ $descuento['hasta'] ? 'La remuneración de los días de suspensión' : 'El porcentaje de la multa sobre la R.M.U.' }}:
                lo calcula y lo aplica Financiero en el rol de pagos.
            </div>
        @elseif($esTemporal)
            {{-- La comisión y la licencia no mueven al servidor: el documento
                 dice cuándo y, en la comisión, a dónde va (diseño, 6.5). --}}
            <table class="campos">
                {!! $fila('Desde', $dato($fmtFecha($movimiento->fecha_inicio ?? $movimiento->fecha_efectiva)), true) !!}
                {!! $fila('Hasta', $dato($fmtFecha($movimiento->fecha_fin)), true) !!}
                @if($movimiento->institucion_destino)
                    {!! $fila('Institución de destino', e($movimiento->institucion_destino)) !!}
                @endif
            </table>
        @else
            <table class="campos">
                {!! $fila('Modalidad', $dato($modalidadPropuesta?->etiqueta())) !!}
                {!! $fila('Dirección', $dato($unidadPropuesta->nombre ?? null)) !!}
                {!! $fila('Grupo ocupacional', $dato($grupoPropuesto->denominacion_generica ?? null)) !!}
                {!! $fila('Puesto', $dato($cargoPropuesto->nombre ?? null), true) !!}
                {!! $fila('Grado', $dato($grupoPropuesto->grado_codigo ?? null)) !!}
                {!! $fila('Lugar de trabajo', $dato($puestoPropuesto ? $movimiento->lugar_trabajo : null)) !!}
                {!! $fila('R.M.U.', $dato($fmtRmu($rmuPropuesta)), true) !!}
                {!! $fila('Partida presupuestaria', $dato($partidaPropuesta)) !!}
            </table>
        @endif
        </td>
    </tr>
</table>
</div>

<div class="firmas">
    <table>
        <tr>
            {{-- Firmantes sellados al suscribir la acción: no se resuelven al
                 imprimir, para que una reimpresión no atribuya la firma a quien
                 ocupe hoy el cargo. --}}
            {{-- Sin nombre, el renglón va vacío: caer al cargo imprimía
                 «Prefecto/a Provincial» en la línea del nombre y lo repetía
                 debajo, como si el cargo fuera la persona (hallazgo N14). --}}
            <td style="width: 50%;">
                <div class="firma-rotulo">{{ $firmaAutoridad['rotulo'] }}</div>
                <div class="firma-linea"></div>
                <p class="firma-nombre">{{ $firmaAutoridad['nombre'] ?: '' }}</p>
                <p class="firma-cargo">{{ $firmaAutoridad['cargo'] }}</p>
                @if(!empty($firmaAutoridad['provisional']))
                    <p class="firma-provisional">{{ $firmaAutoridad['nombre'] ? 'Provisional: se sella al suscribir' : 'Sin firmante: así no se podría suscribir' }}</p>
                @endif
            </td>
            <td style="width: 50%;">
                <div class="firma-rotulo">{{ $firmaTalentoHumano['rotulo'] }}</div>
                <div class="firma-linea"></div>
                <p class="firma-nombre">{{ $firmaTalentoHumano['nombre'] ?: '' }}</p>
                <p class="firma-cargo">{{ $firmaTalentoHumano['cargo'] }}</p>
                @if(!empty($firmaTalentoHumano['provisional']))
                    <p class="firma-provisional">{{ $firmaTalentoHumano['nombre'] ? 'Provisional: se sella al suscribir' : 'Sin firmante: así no se podría suscribir' }}</p>
                @endif
            </td>
        </tr>
    </table>
</div>

{{-- La segunda hoja empieza aquí. Si la primera se desborda, el servicio
     rehace el documento sin el salto, para no dejar una tercera hoja casi
     vacía (`AccionPersonalPdfService::generarContent`; hallazgo T7). --}}
@unless($sinSaltoDeHoja ?? false)
<div class="page-break"></div>
@endunless

{{-- La segunda hoja abre con el mismo encabezado y, debajo, de quién es: se
     identifica suelta. Rehecho sin el salto, el documento sigue en la misma
     hoja y el recuadro no se repite a media página. --}}
@unless($sinSaltoDeHoja ?? false)
    {!! $encabezadoFicha !!}
@endunless
<p class="ficha-segunda"@if($sinSaltoDeHoja ?? false) style="margin-top: 14px;"@endif>{{ trim($apellidosServidor.' '.$nombresServidor) }} · CI {{ $servidor->cedula ?? '—' }}</p>

{{-- Registro y control: el número y la fecha con que se registró. Encabeza
     la segunda hoja: al pie de la primera, con una explicación de nueve
     líneas, la empujaba entera y el salto de hoja mandaba la caución a una
     tercera (hallazgo T7 de la tercera prueba). Van juntos: el título no se
     queda sin su tabla (N7). --}}
<div class="bloque-junto">
    <div class="bloque-titulo">Registro y control</div>
    <table class="datos">
        <tr>
            <td class="label">Registrada con N.º</td>
            <td>{!! $dato($movimiento->codigo_registro) !!}</td>
            <td class="label">Fecha de registro</td>
            <td>{!! $dato($fmtFecha($movimiento->fecha_registro)) !!}</td>
        </tr>
    </table>
</div>

<div class="bloque-titulo">Caución</div>
<table class="datos">
    <tr>
        <td class="label">Caucionado</td>
        <td>{!! $dato($movimiento->caucionado === null ? null : ($movimiento->caucionado ? 'SÍ' : 'NO')) !!}</td>
        <td class="label">Fecha</td>
        <td>{!! $dato($fmtFecha($movimiento->caucion_fecha)) !!}</td>
    </tr>
    <tr>
        <td class="label">Registrada con N.º</td>
        <td colspan="3">{!! $dato($movimiento->caucion_numero) !!}</td>
    </tr>
</table>

{{-- A quién reemplaza: la ausencia que cubre, el titular que subroga o
     quien ocupaba antes el puesto (fase 6.1). Solo cuando hay a quién: en las
     clases que ponen al servidor en un puesto salía también sin datos, con
     cuatro rayas (2026-12-09). --}}
@if($reemplazo)
    <div class="bloque-titulo">Reemplazo</div>
    <table class="datos">
        <tr>
            <td class="label">Reemplaza a</td>
            <td>{!! $dato($reemplazo['a'] ?? null) !!}</td>
            <td class="label">En el puesto de</td>
            <td>{!! $dato($reemplazo['puesto'] ?? null) !!}</td>
        </tr>
        <tr>
            <td class="label">{{ $reemplazo['rotulo_por'] ?? 'Quien cesó por' }}</td>
            <td>{!! $dato($reemplazo['por'] ?? null) !!}</td>
            <td class="label">Acción N.º</td>
            <td>{!! $dato($reemplazo['accion'] ?? null) !!}</td>
        </tr>
    </table>
@endif

{{-- La posesión, solo en el ingreso, el ascenso, el nombramiento definitivo
     y el encargo (diseño, 6.4): el documento la imprimía también en las
     sanciones y las cesaciones. --}}
@if($movimiento->llevaPosesion())
<div class="bloque-titulo">Posesión del cargo</div>
<div class="juramento">
    Yo, <strong>{{ trim($apellidosServidor.' '.$nombresServidor) }}</strong>,
    con cédula de ciudadanía N.º <strong>{{ $servidor->cedula ?? '—' }}</strong>,
    juro lealtad al Estado ecuatoriano.
</div>

{{-- El lugar y la fecha que registró Talento Humano (fase 6.4); sin
     registrar, en blanco para llenarlos a mano. --}}
<table class="datos">
    <tr>
        <td class="label">Lugar</td>
        <td style="height: 22px;">{{ $movimiento->lugar_posesion }}</td>
        <td class="label">Fecha</td>
        <td>{{ $fmtFecha($movimiento->fecha_posesion) }}</td>
    </tr>
</table>

{{-- Una sola firma, centrada: quien toma posesión es el funcionario. La
     validación de Talento Humano ya consta en la primera página, con el
     firmante sellado — repetirla aquí pedía una rúbrica que nadie estampa. --}}
<div class="firmas firmas-posesion">
    <table>
        <tr>
            <td class="izq" style="width: 30%;">&nbsp;</td>
            <td class="centro" style="width: 40%;">
                <div class="firma-rotulo">Toma de posesión</div>
                <div class="firma-linea"></div>
                <p class="firma-nombre">{{ trim($apellidosServidor.' '.$nombresServidor) }}</p>
                <p class="firma-cargo">{{ $rotuloFuncionario }}</p>
            </td>
            <td class="der" style="width: 30%;">&nbsp;</td>
        </tr>
    </table>
</div>
@endif

{{-- La notificación (Reg. 22; diseño, 6.4): por el portal, con el acuse del
     servidor; en persona, el «Recibí» o, si se negó a recibirla, la razón con
     un testigo (fase 6.3a). Sin notificar todavía, en blanco para llenarlo a
     mano. --}}
@php
    $medioNotificacion = $movimiento->notificacion_medio;
    $negada = $movimiento->notificacion_resultado === \App\Enums\ResultadoNotificacion::NEGADA;
    $recibida = $movimiento->notificacion_resultado === \App\Enums\ResultadoNotificacion::RECIBIDA;
@endphp
<div class="bloque-titulo" style="margin-top: 14px;">Notificación</div>
@if($medioNotificacion === \App\Enums\MedioNotificacion::PORTAL)
<table class="datos">
    <tr>
        <td class="label">Medio</td>
        <td>Portal del servidor y correo</td>
        <td class="label">Notificada el</td>
        <td>{!! $dato($fmtFecha($movimiento->fecha_notificacion)) !!}</td>
    </tr>
    <tr>
        <td class="label">Acuse de recibo</td>
        <td colspan="3">{{ $movimiento->acuse_en ? $movimiento->acuse_en->format('d/m/Y H:i') : 'Pendiente' }}</td>
    </tr>
</table>
@else
{{-- Sin notificar todavía, la fecha y el «Recibí» quedan en blanco a
     propósito: la nota lo dice, para que no parezca un dato que falta
     (2026-12-09). --}}
@unless($negada || $recibida)
    <p class="nota-a-mano">Se llena al entregar la acción en persona. Si el servidor se niega a recibirla, se anota la razón y firma un testigo.</p>
@endunless
<table class="datos">
    <tr>
        <td class="label">Recibí</td>
        <td style="height: 26px;">&nbsp;</td>
        <td class="label">Fecha</td>
        <td>{!! $recibida ? e($fmtFecha($movimiento->fecha_notificacion)) : '&nbsp;' !!}</td>
    </tr>
    <tr>
        <td class="label">Nombre</td>
        <td colspan="3" class="mayus">{{ trim($apellidosServidor.' '.$nombresServidor) }}</td>
    </tr>
</table>
<table class="datos">
    <tr>
        <td class="label">Razón de la negativa</td>
        <td colspan="3" style="height: 26px;">{!! $negada ? e($movimiento->notificacion_razon) : '&nbsp;' !!}</td>
    </tr>
    <tr>
        <td class="label">Testigo</td>
        <td>{!! $negada ? e($movimiento->notificacion_testigo_nombre) : '&nbsp;' !!}</td>
        <td class="label">Cédula</td>
        <td>{!! $negada ? e($movimiento->notificacion_testigo_cedula) : '&nbsp;' !!}</td>
    </tr>
    <tr>
        <td class="label">Firma del testigo</td>
        <td colspan="3" style="height: 26px;">&nbsp;</td>
    </tr>
    {{-- Cuándo se intentó y quién lo intentó. Las casillas «Recibí» y «Fecha»
         de arriba quedan en blanco porque nadie firmó, y la negativa no tenía
         fecha propia: el sistema las guardaba las dos y no las imprimía. En
         una negativa, que es el caso que puede acabar discutido, el papel es
         la prueba y no decía cuándo (hallazgo N10). --}}
    <tr>
        <td class="label">Fecha del intento</td>
        <td>{!! $negada ? e($fmtFecha($movimiento->fecha_notificacion)) : '&nbsp;' !!}</td>
        <td class="label">Lo intentó</td>
        <td>{!! $negada ? $dato($movimiento->notificadoPor?->nombre_completo) : '&nbsp;' !!}</td>
    </tr>
</table>
@endif

</body>
</html>
