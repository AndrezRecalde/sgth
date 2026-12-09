@php
  /*
  | La cédula o la papeleta que un servidor entregó en fotos desde el Portal,
  | tal como entra al expediente al validarla
  | (docs/diseno-actualizacion-documentos-identidad.md, regla 11).
  |
  | Sin membrete: es la copia de un documento de la persona, no un documento
  | del GAD. Arriba, de quién es; abajo, cuándo se entregó y se validó.
  |
  | Sin el selector `*` en el CSS: dompdf deja la página sin margen.
  |
  | Recibe $titulo, $nombre, $cedula, $nota y $caras (lista de
  | ['etiqueta' => ?string, 'src' => data URI, 'ancho_cm', 'alto_cm']), que
  | arma PdfDeDocumentoIdentidad.
  */
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<title>{{ $titulo }} — {{ $cedula }}</title>
<style>
  @page { margin: 1.8cm 2cm; }
  body { margin: 0; font-family: "DejaVu Sans", Arial, sans-serif; font-size: 9pt; color: #1f2a24; }
  h1 { margin: 0 0 2pt 0; font-size: 13pt; }
  .quien { margin-bottom: 12pt; font-size: 10pt; }
  .cara { margin-bottom: 10pt; text-align: center; }
  .cara .etiqueta { margin-bottom: 3pt; font-size: 7.5pt; color: #5b6b63; letter-spacing: 0.5pt; }
  .cara img { border: 0.5pt solid #c9d3ce; }
  .nota { margin-top: 6pt; padding-top: 5pt; border-top: 0.5pt solid #c9d3ce; font-size: 8pt; color: #5b6b63; }
</style>
</head>
<body>
<h1>{{ $titulo }}</h1>
<div class="quien">{{ $nombre }} · C.I. {{ $cedula }}</div>

@foreach ($caras as $cara)
  <div class="cara">
    @if ($cara['etiqueta'])
      <div class="etiqueta">{{ mb_strtoupper($cara['etiqueta']) }}</div>
    @endif
    <img src="{{ $cara['src'] }}" style="width: {{ $cara['ancho_cm'] }}cm; height: {{ $cara['alto_cm'] }}cm;" alt="">
  </div>
@endforeach

<div class="nota">{{ $nota }}</div>
</body>
</html>
