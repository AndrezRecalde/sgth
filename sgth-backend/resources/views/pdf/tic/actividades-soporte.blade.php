@php
  // El informe de actividades de soporte técnico (2026-12-11): la hoja
  // membretada de Comunicación y un encabezado como el del informe de
  // actividades del Portal (pdf/actividades/informe-actividades), con lo que
  // registró el sistema. El detalle va por día, con N.º, tipo y actividad, y
  // lo firman el técnico y el jefe de la Unidad de TIC.
  // Encabezado pedido por TIC el 2026-12-12: PARA, DE y ASUNTO, en ese orden;
  // sin PERÍODO, que ya dice el primer párrafo, y la fecha centrada bajo el
  // título en vez de en una fila.
  $fondoPath = $hojaMembretada ?? '';
  $fondoSrc  = $fondoPath !== '' && file_exists($fondoPath)
    ? 'data:'.(mime_content_type($fondoPath) ?: 'image/jpeg').';base64,'.base64_encode(file_get_contents($fondoPath))
    : null;
  $logoSrc = ! $fondoSrc && ($logo ?? '') !== '' && file_exists($logo)
    ? 'data:'.(mime_content_type($logo) ?: 'image/png').';base64,'.base64_encode(file_get_contents($logo))
    : null;
  $mayus  = fn (?string $t) => mb_strtoupper(trim((string) $t), 'UTF-8');
  $nombre = $mayus(implode(' ', array_filter([
    $servidor->apellido, $servidor->segundo_apellido, $servidor->nombre, $servidor->segundo_nombre,
  ])));
  $cargoServidor = $mayus($cargo ?? 'Servidor');
  $nombreJefe    = $jefe['nombre'] ? $mayus($jefe['nombre']) : null;
  $cargoJefe     = $mayus($jefe['cargo']);
  $enElPeriodo   = str_starts_with($periodo, 'DEL ') ? 'en el período comprendido ' : '';
  $porDia   = collect($reporte['actividades'])->groupBy('fecha');
  // Los indicadores de calidad de sus tickets, con coma decimal.
  $ind     = $reporte['indicadores'];
  $decimal = fn (?float $v) => $v === null ? '—' : number_format($v, 1, ',', '.');
  $diaLargo = fn (string $f) => $mayus(\Carbon\Carbon::parse($f)->locale('es')->translatedFormat('l d \d\e F \d\e Y'));
  $n = 0;
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<title>Informe de actividades de soporte técnico — {{ $nombre }}</title>
<style>
  /* Sin `* { margin: 0 }`: en dompdf también borra el margen de la página. */
  @page { margin: 42mm 20mm 26mm 20mm; }
  body { font-family: Helvetica, Arial, sans-serif; font-size: 10px; color: #222; line-height: 1.45; }

  .fondo { position: fixed; top: -42mm; left: -20mm; width: 210mm; height: 297mm; z-index: -1; }
  .fondo img { width: 210mm; height: 297mm; }
  .cabecera { position: fixed; top: -34mm; left: 0; right: 0; text-align: center; }
  .cabecera img { max-height: 24mm; max-width: 120mm; }
  .pie {
    position: fixed; bottom: -16mm; left: 0; right: 0; text-align: center;
    border-top: 1px solid #8a8a8a; padding-top: 4px; font-size: 8.5px; color: #444;
  }

  .titulo { text-align: center; margin: 0 0 14px; }
  .titulo .inst { font-size: 11px; font-weight: bold; letter-spacing: 0.3px; }
  .titulo .doc { font-size: 13px; font-weight: bold; letter-spacing: 0.5px; margin-top: 3px; }
  .titulo .fecha { font-size: 10px; margin-top: 4px; }

  .memo { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
  .memo td { padding: 3px 0; vertical-align: top; }
  .memo .et { width: 17%; font-weight: bold; }
  .memo .dos { width: 2%; font-weight: bold; }
  .memo .valor { font-weight: bold; }
  .memo .sub { font-size: 8.5px; font-style: italic; font-weight: normal; color: #555; }

  .separador { border: 0; border-top: 1px solid #bbb; margin: 6px 0 12px; }
  p { text-align: justify; margin: 0 0 10px; }
  h3 { font-size: 11px; margin: 14px 0 6px; letter-spacing: 0.3px; }

  /* Los indicadores de calidad: una franja de cifras y, debajo, cómo se mide
     cada una. */
  .cifras { width: 100%; border-collapse: separate; border-spacing: 4px 0; margin: 0 -4px; }
  .cifras td { width: 20%; border: 1px solid #c9c9c9; background: #f6f6f6; text-align: center; padding: 6px 4px 5px; vertical-align: top; }
  .cifras .num { display: block; font-size: 16px; font-weight: bold; color: #222; line-height: 1.1; }
  .cifras .et { display: block; font-size: 7.5px; color: #555; text-transform: uppercase; letter-spacing: 0.3px; margin-top: 2px; }
  .cifras .sub { display: block; font-size: 7.5px; color: #777; margin-top: 1px; }
  .nota { font-size: 8px; color: #666; margin: 4px 0 0; text-align: left; }

  /* El detalle: una banda por día y debajo sus actividades. La banda va en un
     bloque con la primera actividad, que no se parte: nunca queda suelta al
     pie de una hoja. El resto del día sigue en otra tabla, que sí puede pasar
     a la hoja siguiente; si no, quedaba media hoja en blanco. Los anchos van
     en cada celda: dompdf ignora `colgroup`. */
  .detalle { width: 100%; border-collapse: collapse; }
  .bloque-dia { page-break-inside: avoid; }
  .detalle + .detalle td, .bloque-dia + .detalle td { border-top: 0; }
  .detalle th {
    background: #8a8a8a; color: #fff; font-size: 8.5px; padding: 5px 6px;
    text-align: center; border: 1px solid #fff; letter-spacing: 0.3px;
  }
  .detalle td { padding: 5px 6px; border: 1px solid #d4d4d4; vertical-align: top; background: #fff; }
  .detalle .dia td {
    background: #ececec; font-weight: bold; font-size: 8.5px; letter-spacing: 0.3px; color: #333; padding: 4px 6px;
  }
  .detalle .dia .cuenta { font-weight: normal; color: #666; }
  .detalle .num { width: 6%; text-align: center; color: #666; }
  .detalle .tipo { width: 21%; color: #444; font-size: 9px; }
  .detalle th.num, .detalle th.tipo { color: #fff; font-size: 8.5px; }
  .detalle .ref { display: block; font-size: 8px; color: #777; margin-top: 1px; }
  .detalle .extra { display: block; font-size: 8.5px; font-style: italic; color: #666; margin-top: 2px; }
  .vacio { text-align: center; color: #777; padding: 14px; }

  /* Conclusión y firmas en un solo bloque: si no caben, pasan juntas. */
  .cierre { page-break-inside: avoid; }
  .firmas { width: 100%; margin-top: 46px; border-collapse: collapse; }
  .firmas td { width: 50%; text-align: center; vertical-align: top; padding: 0 16px; }
  .firmas .funcion { font-size: 8.5px; color: #555; text-align: left; margin: 0 auto 34px; width: 210px; }
  .firmas .linea { border-top: 1px solid #222; width: 210px; margin: 0 auto 4px; }
  .firmas .cargo { font-size: 8.5px; color: #444; }
  .firmas .ci { font-size: 8px; color: #666; }
</style>
</head>
<body>

@if ($fondoSrc)
  <div class="fondo"><img src="{{ $fondoSrc }}" alt=""></div>
@else
  @if ($logoSrc)
    <div class="cabecera"><img src="{{ $logoSrc }}" alt=""></div>
  @endif
  <div class="pie">
    Dirección: {{ $identidad['direccion'] ?? '' }}@if (! empty($identidad['telefono'])) · Teléfono: {{ $identidad['telefono'] }}@endif
  </div>
@endif

<div class="titulo">
  <div class="inst">{{ $mayus($identidad['nombre_oficial'] ?? '') }}</div>
  <div class="doc">INFORME DE ACTIVIDADES DE SOPORTE TÉCNICO</div>
  <div class="fecha">ESMERALDAS, {{ $mayus(now()->locale('es')->translatedFormat('d \d\e F \d\e Y')) }}</div>
</div>

<table class="memo">
  <tr>
    <td class="et">PARA</td><td class="dos">:</td>
    <td class="valor">
      @if ($nombreJefe)
        {{ $nombreJefe }}<br><span class="sub">{{ $cargoJefe }}</span>
      @else
        {{ $cargoJefe }}
      @endif
    </td>
  </tr>
  <tr>
    <td class="et">DE</td><td class="dos">:</td>
    <td class="valor">{{ $nombre }}<br><span class="sub">{{ $cargoServidor }}</span></td>
  </tr>
  <tr><td class="et">ASUNTO</td><td class="dos">:</td><td class="valor">INFORME DE ACTIVIDADES DE SOPORTE TÉCNICO</td></tr>
</table>

<hr class="separador">

<p>
  Por medio del presente, pongo en su conocimiento las actividades de soporte técnico que realicé
  {{ $enElPeriodo }}<b>{{ $periodo }}</b>@if ($cargo) como {{ $cargo }}@endif
  @if ($unidad) en <b>{{ $mayus($unidad) }}</b>@endif,
  según quedaron registradas en el sistema al atender cada caso: tickets de la mesa de ayuda,
  actividades relevantes encargadas por la jefatura, mantenimientos, préstamos de equipos,
  entregas de consumibles, bajas, constataciones físicas y escalamientos al proveedor.
</p>

<h3>INDICADORES DE CALIDAD</h3>
@if ($ind['resueltos'] > 0)
  <table class="cifras">
    <tr>
      <td><span class="num">{{ $ind['resueltos'] }}</span><span class="et">Tickets resueltos</span></td>
      <td>
        <span class="num">{{ $ind['cumplimiento_sla'] === null ? '—' : $ind['cumplimiento_sla'].' %' }}</span>
        <span class="et">Dentro del plazo</span>
      </td>
      <td>
        <span class="num">{{ $ind['horas_resolucion'] === null ? '—' : $decimal($ind['horas_resolucion']).' h' }}</span>
        <span class="et">Tiempo de resolución</span><span class="sub">promedio, horas hábiles</span>
      </td>
      <td>
        <span class="num">{{ $ind['satisfaccion'] === null ? '—' : $decimal($ind['satisfaccion']).' / 5' }}</span>
        <span class="et">Satisfacción</span>
        <span class="sub">{{ $ind['encuestas'] }} {{ $ind['encuestas'] === 1 ? 'encuesta' : 'encuestas' }}</span>
      </td>
      <td><span class="num">{{ $ind['reabiertos'] }}</span><span class="et">Reabiertos</span></td>
    </tr>
  </table>
  <p class="nota">
    Sobre los tickets que resolvió en el período. «Dentro del plazo» compara la resolución con el plazo
    del SLA de cada ticket; el tiempo de resolución no cuenta la espera de la respuesta del usuario;
    la satisfacción es el promedio de las encuestas respondidas en el período, de 1 a 5;
    «Reabiertos», los que el usuario volvió a abrir.
  </p>
@else
  <p>En el período no resolvió tickets de la mesa de ayuda.</p>
@endif

<h3>DETALLE DE ACTIVIDADES REALIZADAS</h3>
@forelse ($porDia as $fecha => $delDia)
  <div class="bloque-dia">
    <table class="detalle">
      @if ($loop->first)
        <tr><th class="num">N.º</th><th class="tipo">TIPO</th><th>ACTIVIDAD</th></tr>
      @endif
      <tr class="dia">
        <td colspan="3">
          {{ $diaLargo($fecha) }}
          <span class="cuenta">· {{ $delDia->count() }} {{ $delDia->count() === 1 ? 'actividad' : 'actividades' }}</span>
        </td>
      </tr>
      @include('pdf.tic._fila-actividad-soporte', ['a' => $delDia->first(), 'n' => ++$n])
    </table>
  </div>
  @if ($delDia->count() > 1)
    <table class="detalle">
      @foreach ($delDia->slice(1) as $a)
        @include('pdf.tic._fila-actividad-soporte', ['a' => $a, 'n' => ++$n])
      @endforeach
    </table>
  @endif
@empty
  <table class="detalle"><tr><td class="vacio">No hay actividades de soporte registradas en el período.</td></tr></table>
@endforelse

<div class="cierre">
  <h3>CONCLUSIÓN</h3>
  <p>
    Las actividades detalladas corresponden a las funciones de mi puesto y se realizaron
    {{ $enElPeriodo }}<b>{{ $periodo }}</b>. Quedo a su disposición para cualquier aclaración o información
    adicional que considere necesaria.
  </p>

  <p>Atentamente,</p>

  <table class="firmas">
    <tr>
      <td>
        <div class="funcion">Elaborado por:</div>
        <div class="linea"></div>
        <div><b>{{ $nombre }}</b></div>
        <div class="cargo">{{ $cargoServidor }}</div>
        <div class="ci">C.I. {{ $servidor->cedula }}</div>
      </td>
      <td>
        <div class="funcion">Revisado y aprobado por:</div>
        <div class="linea"></div>
        <div><b>{{ $nombreJefe ?? ' ' }}</b></div>
        <div class="cargo">{{ $cargoJefe }}</div>
        @if (! empty($jefe['cedula']))
          <div class="ci">C.I. {{ $jefe['cedula'] }}</div>
        @endif
      </td>
    </tr>
  </table>
</div>

</body>
</html>
