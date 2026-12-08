@php
  /*
  | El informe final de la práctica (docs/diseno-pasantias.md, 6.6): la
  | evaluación del tutor, impresa en el estilo de los documentos de Talento
  | Humano, para la firma del tutor y del jefe de la unidad. El formato de la
  | institución educativa va aparte: este no lo reemplaza.
  */
  $fecha = fn ($f) => $f ? \Carbon\Carbon::parse($f)->format('d/m/Y') : '—';
  $dias = collect([1 => 'lunes', 2 => 'martes', 3 => 'miércoles', 4 => 'jueves', 5 => 'viernes', 6 => 'sábado', 7 => 'domingo'])
      ->only($pasantia->dias_jornada ?? [])->implode(', ');
  $faltas = $resumen['faltas_justificadas'] + $resumen['faltas_injustificadas'];
  $mismaPersona = $tutor['id'] !== null && $tutor['id'] === $jefe['id'];
  $sufijoJefe = $jefe['encargo'] ? ' (E)' : ($jefe['subrogado'] ? ' (S)' : '');
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Informe final de la práctica</title>
    @include('pdf._estilos-documento')
    <style>
        table.listado td.nota { text-align: center; width: 18%; font-weight: bold; }
        .resultado { font-weight: bold; color: #17593f; }
        .resultado.no { color: #a3161b; }
        /* Las dos firmas, del mismo ancho y con espacio para firmar a mano. */
        .firmas { margin-top: 8px; }
        .firmas table { table-layout: fixed; }
        .firmas td { width: 50%; }
        .firmas .firma-rotulo { margin-bottom: 40px; }
        .nota { margin-top: 6px; }
        .pendientes { font-style: italic; }
    </style>
</head>
<body>
{{-- El informe es de la unidad donde se hizo la pasantía. Sin ella, de
     Talento Humano, con el nombre de Estructura (revisión de los PDF,
     2026-12-08). --}}
@include('pdf._membrete-institucional', ['dependencia' => $pasantia->unidad?->nombre ?? $dependenciaTalentoHumano ?? \App\Services\Estructura\DependenciaDelDocumento::TALENTO_HUMANO])
@include('pdf._pie-institucional')

<div class="titulo">
    <div class="supra">Informe final</div>
    <h1>De la práctica</h1>
    <div class="subtipo">{{ $pasantia->modalidad->etiqueta() }}</div>
    <div class="regla"></div>
</div>

<table class="cintillo">
    <tr>
        <td></td>
        <td class="lugar-fecha">Fecha: {{ now()->format('d/m/Y') }}</td>
    </tr>
</table>

<div class="bloque-titulo">Estudiante</div>
<table class="datos">
    <tr>
        <td class="label">Nombres</td><td class="mayus fuerte">{{ $pasantia->pasante->nombreCompleto() }}</td>
        <td class="label">{{ $pasantia->pasante->tipo_documento === 'cedula' ? 'Cédula' : 'Pasaporte' }}</td><td>{{ $pasantia->pasante->numero_documento }}</td>
    </tr>
    <tr>
        <td class="label">Institución</td><td colspan="3">{{ $pasantia->institucion?->nombre }}</td>
    </tr>
    <tr>
        <td class="label">Carrera</td><td>{{ $pasantia->carrera }}</td>
        <td class="label">Nivel</td><td>{{ $pasantia->nivel ?? '—' }}</td>
    </tr>
</table>

<div class="bloque-titulo">La práctica</div>
<table class="datos">
    <tr><td class="label">Unidad</td><td colspan="3">{{ $pasantia->unidad?->nombre }}</td></tr>
    <tr>
        <td class="label">Período</td><td>Del {{ $fecha($pasantia->fecha_inicio) }} al {{ $fecha($pasantia->fechaFin()) }}</td>
        <td class="label">Horario</td><td>{{ ucfirst($dias) }}, de {{ substr((string) $pasantia->hora_entrada, 0, 5) }} a {{ substr((string) $pasantia->hora_salida, 0, 5) }}</td>
    </tr>
</table>

<div class="bloque-titulo">Asistencia</div>
<table class="cifras">
    <tr><td>Horas cumplidas{{ $pasantia->horas_requeridas ? ' (de '.$pasantia->horas_requeridas.' que pide la institución)' : '' }}</td><td class="val">{{ rtrim(rtrim(number_format($resumen['horas'], 2, '.', ''), '0'), '.') }}</td></tr>
    <tr><td>Días asistidos de los programados</td><td class="val">{{ $resumen['dias_asistidos'] }} de {{ $resumen['dias_programados'] }}</td></tr>
    <tr><td>Faltas (justificadas)</td><td class="val">{{ $faltas }} ({{ $resumen['faltas_justificadas'] }})</td></tr>
    <tr class="total"><td>Asistencia</td><td class="val">{{ $resumen['porcentaje'] !== null ? $resumen['porcentaje'].' %' : '—' }}</td></tr>
</table>
@if($pendientes)
    <p class="parrafo pendientes">Falta confirmar la asistencia de {{ $pendientes }}: estas cifras no la incluyen.</p>
@endif

<div class="bloque-titulo">Evaluación del tutor</div>
<table class="listado">
    <thead><tr><th>Criterio</th><th class="num">Calificación (1 a 5)</th></tr></thead>
    <tbody>
    @foreach($criterios as $clave => $etiqueta)
        <tr><td>{{ $etiqueta }}</td><td class="nota">{{ $evaluacion->criterios[$clave] ?? '—' }}</td></tr>
    @endforeach
        <tr class="total"><td>Puntaje sobre 100</td><td class="nota">{{ rtrim(rtrim(number_format((float) $evaluacion->puntaje, 1, '.', ''), '0'), '.') }}</td></tr>
    </tbody>
</table>
<p class="parrafo">
    Resultado: <span class="resultado {{ $evaluacion->resultado->value === 'no_favorable' ? 'no' : '' }}">{{ $evaluacion->resultado->etiqueta() }}</span>
</p>
@if($evaluacion->fortalezas)
    <p class="parrafo"><strong>Fortalezas:</strong> {{ $evaluacion->fortalezas }}</p>
@endif
@if($evaluacion->por_mejorar)
    <p class="parrafo"><strong>Aspectos por mejorar:</strong> {{ $evaluacion->por_mejorar }}</p>
@endif

<div class="firmas">
    <table>
        <tr>
            <td>
                <div class="firma-rotulo">{{ $mismaPersona ? 'Tutor y jefe de la unidad' : 'Tutor' }}</div>
                <div class="firma-linea"></div>
                <p class="firma-nombre">{{ $tutor['nombre'] ?? '' }}</p>
                <p class="firma-cargo">{{ $tutor['cargo'] ?? '' }}</p>
            </td>
            @unless($mismaPersona)
                <td>
                    <div class="firma-rotulo">Jefe de la unidad</div>
                    <div class="firma-linea"></div>
                    <p class="firma-nombre">{{ $jefe['nombre'] ?? '' }}</p>
                    <p class="firma-cargo">{{ ($jefe['cargo'] ?? '').$sufijoJefe }}</p>
                </td>
            @endunless
        </tr>
    </table>
</div>

<p class="nota">
    Informe de la unidad receptora sobre la práctica del estudiante. El formato de evaluación de la institución
    educativa, si lo pide, se llena aparte.
</p>
</body>
</html>
