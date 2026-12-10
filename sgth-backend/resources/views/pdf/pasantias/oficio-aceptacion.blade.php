@php
  /*
  | El borrador del oficio de aceptación (docs/diseno-pasantias.md, anexo B;
  | DU6). El oficio de verdad se numera, se fecha y se firma en Quipux: este
  | papel sirve para revisarlo antes, y lo dice arriba.
  */
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Borrador del oficio de aceptación</title>
    @include('pdf._estilos-documento')
    <style>
        .oficio-linea { font-size: 10.5px; margin: 0; }
        .oficio-bloque { margin: 0 0 12px 0; }
        .oficio-condicion { text-align: justify; font-size: 10.5px; line-height: 1.55; margin: 0 0 3px 18px; }
        .oficio-firma { margin-top: 44px; }
    </style>
</head>
<body>
@include('pdf._membrete-institucional', ['dependencia' => $dependencia])
@include('pdf._pie-institucional')

<div class="aviso">
    <strong>Borrador.</strong> El oficio se numera, se fecha y se firma en Quipux. Este papel sirve para revisar el
    texto: no reemplaza al oficio.
</div>

<table class="cintillo" style="margin-top: 10px;">
    <tr>
        <td>Oficio Nro. {{ \App\Services\Pasantias\ConvenioOficioPasantia::BLANCO }}</td>
        <td class="lugar-fecha">Esmeraldas, {{ $fecha }}</td>
    </tr>
</table>

<p class="parrafo oficio-bloque"><strong>Asunto:</strong> {{ $oficio['asunto'] }}</p>

<div class="oficio-bloque">
    <p class="oficio-linea">{{ $oficio['destinatario']['nombre'] }}</p>
    <p class="oficio-linea">{{ $oficio['destinatario']['cargo'] }}</p>
    <p class="oficio-linea"><strong>{{ $oficio['destinatario']['institucion'] }}</strong></p>
    <p class="oficio-linea">En su despacho</p>
</div>

<p class="parrafo">{{ $oficio['saludo'] }}</p>
@foreach($oficio['parrafos'] as $parrafo)
    <p class="parrafo">{{ $parrafo }}</p>
@endforeach
@foreach($oficio['condiciones'] as $condicion)
    <p class="oficio-condicion">– {{ $condicion }}</p>
@endforeach
<p class="parrafo" style="margin-top: 6px;">{{ $oficio['cierre'] }}</p>
<p class="parrafo">{{ $oficio['despedida'] }}</p>
<p class="parrafo">Atentamente,</p>

<div class="oficio-firma">
    <p class="firma-nombre" style="text-align: left;">{{ $oficio['firmante']['nombre'] ?? \App\Services\Pasantias\ConvenioOficioPasantia::BLANCO }}</p>
    <p class="firma-cargo">{{ $oficio['firmante']['cargo'] }}</p>
</div>
</body>
</html>
