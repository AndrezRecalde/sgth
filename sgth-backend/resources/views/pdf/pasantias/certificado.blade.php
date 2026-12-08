@php
  /*
  | El certificado de culminación o la constancia de horas cumplidas
  | (docs/diseno-pasantias.md, 6.7), compuesto con la foto de la emisión: si
  | después se corrige algo, reimprimirlo da el mismo papel.
  |
  | En tercera persona y sin artículos que dependan del género, de la
  | institución educativa o de la unidad: «estudiante de», «en esta
  | institución». La constancia no dice por qué no es un certificado.
  |
  | Quien certifica es la unidad de Talento Humano de Estructura, con su nombre
  | tal cual y el que tenía al emitir (revisión de los PDF, 2026-12-08). Su
  | artículo es la única excepción: «La Gestión de … certifica», y sin él si el
  | nombre no empieza por una unidad en femenino («Talento Humano certifica»).
  */
  $dependencia ??= \App\Services\Estructura\DependenciaDelDocumento::TALENTO_HUMANO;
  $quienCertifica = preg_match('/^(Dirección|Gestión|Coordinación|Unidad|Jefatura|Subdirección)(\s|$)/u', $dependencia)
    ? 'La '.$dependencia
    : $dependencia;
  $enLetras = fn ($f) => \App\Services\Pasantias\AsistenciaPasantia::fechaEnLetras(\Carbon\Carbon::parse($f));
  $corta = fn ($f) => \Carbon\Carbon::parse($f)->format('d/m/Y');
  $esCertificado = $tipo === \App\Enums\TipoCertificadoPasantia::CERTIFICADO;
  $documento = $datos['tipo_documento'] === 'pasaporte' ? 'pasaporte' : 'cédula de ciudadanía';
  $modalidad = \App\Enums\ModalidadPasantia::from($datos['modalidad']);
  $horas = rtrim(rtrim(number_format((float) $datos['horas'], 2, '.', ''), '0'), '.');
  $carrera = $datos['carrera'].($datos['nivel'] ? ' ('.$datos['nivel'].')' : '');
  // En mayúscula aquí y no por CSS: dompdf mide el texto antes de pasarlo a
  // mayúscula y dejaba un hueco antes de la coma. `mb_` respeta las tildes.
  $nombre = mb_strtoupper($datos['nombre_completo']);
  // Una actividad por línea, como las escribió Talento Humano.
  $actividades = array_values(array_filter(array_map('trim', preg_split('/\R/', (string) ($datos['actividades'] ?? ''))), fn ($l) => $l !== ''));
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>{{ $tipo->titulo() }}</title>
    @include('pdf._estilos-documento')
    <style>
        .cuerpo { font-size: 11px; line-height: 1.75; margin: 4px 0 8px 0; }
        /* Cada actividad en su renglón: justificadas en un solo párrafo, las
           líneas cortas se estiraban de margen a margen. */
        ul.actividades { margin: 0 0 6px 0; padding-left: 16px; }
        ul.actividades li { font-size: 10.5px; line-height: 1.55; margin-bottom: 2px; }
        /* Una sola firma, centrada; el hueco de arriba es para firmar y sellar. */
        .firmas { margin-top: 64px; }
        .firmas td { width: 100%; }
        .firmas .firma-linea { width: 46%; }
        /* El QR con su explicación al lado. */
        .verificacion { width: 100%; border-collapse: collapse; margin-top: 16px; border-top: 0.7px solid #cfdad4; }
        .verificacion td { border: none; padding: 8px 0 0 0; vertical-align: middle; font-size: 8.5px; color: #5b6b63; line-height: 1.5; }
        .verificacion td.qr { width: 27mm; }
        .verificacion img { width: 24mm; height: 24mm; }
        .verificacion .codigo { font-weight: bold; color: #17593f; font-size: 10px; letter-spacing: 0.5px; }
    </style>
</head>
<body>
@include('pdf._membrete-institucional', ['dependencia' => $dependencia])
@include('pdf._pie-institucional')

<div class="titulo">
    <div class="supra">{{ $esCertificado ? 'Certificado' : 'Constancia' }}</div>
    <h1>{{ $esCertificado ? 'De culminación' : 'De horas cumplidas' }}</h1>
    <div class="subtipo">{{ $modalidad->etiqueta() }}</div>
    <div class="regla"></div>
</div>

<table class="cintillo">
    <tr>
        <td><span class="codigo">{{ $emision->codigo }}</span></td>
        <td class="lugar-fecha">Esmeraldas, {{ $enLetras($emision->emitido_en) }}</td>
    </tr>
</table>

<p class="parrafo cuerpo">
    {{ $quienCertifica }} {{ $esCertificado ? 'certifica' : 'hace constar' }} que
    {{-- La coma va dentro: al justificar, dompdf estiraba el borde entre la
         negrita y el texto y la dejaba separada del nombre. --}}
    <strong>{{ $nombre }},</strong> con {{ $documento }} N.º&nbsp;{{ $datos['numero_documento'] }},
    @if($esCertificado)
        culminó su {{ $modalidad->enTexto() }} en esta institución, del {{ $enLetras($datos['desde']) }}
        al {{ $enLetras($datos['hasta']) }}, con un total de {{ $horas }} horas cumplidas.
    @else
        realizó su {{ $modalidad->enTexto() }} en esta institución del {{ $enLetras($datos['desde']) }}
        al {{ $enLetras($datos['hasta']) }} y cumplió un total de {{ $horas }} horas.
    @endif
</p>

<div class="bloque-titulo">La práctica</div>
<table class="datos">
    <tr><td class="label">Institución educativa</td><td>{{ $datos['institucion'] ?? '—' }}</td></tr>
    <tr><td class="label">Carrera</td><td>{{ $carrera }}</td></tr>
    <tr><td class="label">Unidad</td><td>{{ $datos['unidad'] ?? '—' }}</td></tr>
    <tr><td class="label">Período</td><td>Del {{ $corta($datos['desde']) }} al {{ $corta($datos['hasta']) }}</td></tr>
    <tr><td class="label">Horario</td><td>{{ $horario }}</td></tr>
    <tr><td class="label">Horas cumplidas</td><td class="fuerte">{{ $horas }}</td></tr>
</table>

@if($actividades)
    <div class="bloque-titulo">Actividades ejecutadas</div>
    @if(count($actividades) === 1)
        <p class="parrafo">{{ $actividades[0] }}</p>
    @else
        <ul class="actividades">
            @foreach($actividades as $actividad)
                <li>{{ $actividad }}</li>
            @endforeach
        </ul>
    @endif
@endif

<p class="parrafo">
    Se extiende {{ $esCertificado ? 'el presente certificado' : 'la presente constancia' }} a pedido de la parte
    interesada, para los fines que estime pertinentes.
</p>

<div class="firmas">
    <table>
        <tr>
            <td>
                <div class="firma-linea"></div>
                <p class="firma-nombre">{{ $emision->firmante_nombre ?? '' }}</p>
                <p class="firma-cargo">{{ $emision->firmante_cargo ?? '' }}</p>
            </td>
        </tr>
    </table>
</div>

<table class="verificacion">
    <tr>
        @if($qrSrc)
            <td class="qr"><img src="{{ $qrSrc }}" alt="QR {{ $emision->codigo }}"></td>
        @endif
        <td>
            Para comprobar que este documento es auténtico, escanee el código QR o ingrese en:<br>
            {{ $emision->urlVerificacion() }}<br>
            Código de verificación: <span class="codigo">{{ $emision->codigo }}</span>
        </td>
    </tr>
</table>
</body>
</html>
