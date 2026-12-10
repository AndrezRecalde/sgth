@php
  /*
  | El convenio individual (docs/diseno-pasantias.md, anexo A), aprobado sin
  | cambios por la Procuraduría Síndica el 10 de diciembre de 2026. Se imprime
  | en dos ejemplares y lo firman quien dirige Talento Humano, el estudiante y,
  | si es menor de edad, su representante. Las cláusulas llegan armadas desde
  | ConvenioOficioPasantia: aquí solo se componen.
  */
  $columnas = count($convenio['firmas']);
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Convenio individual</title>
    @include('pdf._estilos-documento')
    <style>
        .convenio-titulo {
            text-align: center;
            font-weight: bold;
            text-transform: uppercase;
            font-size: 11.5px;
            line-height: 1.5;
            letter-spacing: 0.3px;
            color: #17593f;
            margin: 0 12px 14px 12px;
        }
        .clausula-texto { text-align: justify; font-size: 10.5px; line-height: 1.6; margin: 0 0 7px 0; }
        .clausula-texto .rotulo { font-weight: bold; text-transform: uppercase; }
        .clausula-item { text-align: justify; font-size: 10.5px; line-height: 1.6; margin: 0 0 4px 18px; }
        .clausula-item.ultimo { margin-bottom: 7px; }
        /* Espacio para firmar a mano, y las columnas del mismo ancho. */
        .firmas { margin-top: 26px; }
        .firmas table { table-layout: fixed; }
        .firmas .firma-rotulo { margin-bottom: 48px; }
    </style>
</head>
<body>
@include('pdf._membrete-institucional', ['dependencia' => $dependencia])
@include('pdf._pie-institucional')

<div class="convenio-titulo">{{ $convenio['titulo'] }}</div>

@foreach($convenio['clausulas'] as $clausula)
    <p class="clausula-texto"><span class="rotulo">{{ $clausula['titulo'] }}</span>@if($clausula['texto'] !== null) {{ $clausula['texto'] }}@endif</p>
    @foreach($clausula['items'] as $item)
        <p class="clausula-item {{ $loop->last && ! $clausula['cierre'] ? 'ultimo' : '' }}">{{ $item }}</p>
    @endforeach
    @if($clausula['cierre'])
        <p class="clausula-texto">{{ $clausula['cierre'] }}</p>
    @endif
@endforeach

<div class="firmas">
    <table>
        <tr>
            @foreach($convenio['firmas'] as $firma)
                <td style="width: {{ round(100 / $columnas, 2) }}%;">
                    <div class="firma-rotulo">{{ $firma['rotulo'] }}</div>
                    <div class="firma-linea"></div>
                    <p class="firma-nombre">{{ $firma['nombre'] }}</p>
                    <p class="firma-cargo">{{ $firma['detalle'] }}</p>
                </td>
            @endforeach
        </tr>
    </table>
</div>
</body>
</html>
