@php
  /*
  | Un rol de pago descargado desde «Mis roles de pago» del Portal
  | (docs/analisis-rol-de-pago-olympo.md), en el estilo de los demás documentos
  | institucionales: verde institucional, membrete y pie con la dirección y el
  | teléfono.
  |
  | Lleva lo mismo que la pantalla y que el PDF de Olympo: los datos del
  | servidor en ese mes, las líneas que imprime Olympo y lo que se paga. El SGTH
  | no calcula nada: los valores son los del rol que la Dirección Financiera
  | cerró en el sistema financiero, y los totales son la suma de esas líneas.
  |
  | Sin firmas. El de Olympo trae «Recibí conforme» porque se entrega en mano;
  | esta copia la descarga el propio servidor, así que no hay nada que acusar.
  | La nota del final dice de dónde salen los datos y cuándo se descargó.
  |
  | Recibe `$rol` (App\Services\Nomina\Olympo\RolDePago) y lo de
  | IdentidadInstitucionalService::paraDocumento().
  */
  $r = $rol->resumen;

  $fecha = fn (?string $f) => $f ? \Illuminate\Support\Carbon::parse($f)->format('d/m/Y') : '—';

  // Coma de miles y punto decimal, como en la pantalla y en Olympo.
  $dinero = fn (?string $v) => $v === null ? '' : '$ '.number_format((float) $v, 2, '.', ',');

  $mes = \Illuminate\Support\Carbon::parse($r->periodoDesde)->locale('es')->isoFormat('MMMM [de] YYYY');
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<title>Rol de pago de {{ $mes }}</title>
@include('pdf._estilos-documento')
<style>
  /* Lo propio de esta hoja; el resto es el estilo de casa. */
  .cintillo .impreso { font-size: 8px; color: #6b7c74; margin-top: 1px; }
  table.listado td.num { width: 22%; }
  table.listado th.num { width: 22%; text-align: right; }
  /* Lo que se paga cierra la hoja en verde, separado de los totales. */
  table.cifras { margin-top: 8px; }
</style>
</head>
<body>
{{-- La unidad financiera de Estructura, tal cual: la pone
     MisRolesDePagoController (revisión de los PDF, 2026-12-08). --}}
@include('pdf._membrete-institucional', ['dependencia' => $dependencia ?? \App\Services\Estructura\DependenciaDelDocumento::FINANCIERA])
@include('pdf._pie-institucional')

<div class="titulo">
  <div class="supra">Rol de pago</div>
  <h1>{{ $mes }}</h1>
  <div class="regla"></div>
</div>

<table class="cintillo">
  <tr>
    <td><span class="codigo">{{ $r->tipo }}</span></td>
    <td class="lugar-fecha">
      Del {{ $fecha($r->periodoDesde) }} al {{ $fecha($r->periodoHasta) }}
      <div class="impreso">Descargado el {{ now()->format('d/m/Y') }} a las {{ now()->format('H:i') }}</div>
    </td>
  </tr>
</table>

{{-- ══ SERVIDOR ══ --}}
{{-- La unidad y el cargo son los del rol, los de ese mes, no los de hoy. --}}
<div class="bloque-titulo">Servidor</div>
<table class="datos">
  <tr>
    <td class="label">Apellidos y nombres</td>
    <td class="mayus fuerte" colspan="3">{{ $rol->servidor }}</td>
  </tr>
  <tr>
    <td class="label">Identificación</td>
    <td style="width: 29%;">{{ $rol->identificacion ?? '—' }}</td>
    <td class="label">Fecha de ingreso</td>
    <td>{{ $fecha($rol->fechaIngreso) }}</td>
  </tr>
  <tr>
    <td class="label">Cargo</td>
    <td colspan="3">{{ $rol->cargo ?? '—' }}</td>
  </tr>
  <tr>
    <td class="label">Unidad</td>
    <td colspan="3">{{ $rol->departamento ?? '—' }}</td>
  </tr>
  <tr>
    <td class="label">Correo</td>
    <td colspan="3">{{ $rol->correo ?? '—' }}</td>
  </tr>
</table>

{{-- ══ LÍNEAS ══ --}}
<div class="bloque-titulo">Ingresos y descuentos</div>
<table class="listado">
  <thead>
    <tr>
      <th>Concepto</th>
      <th class="num">Ingresos</th>
      <th class="num">Descuentos</th>
    </tr>
  </thead>
  <tbody>
    @forelse($rol->lineas as $linea)
      <tr>
        <td>{{ $linea->concepto }}</td>
        <td class="num">{{ $dinero($linea->ingreso) }}</td>
        <td class="num">{{ $dinero($linea->descuento) }}</td>
      </tr>
    @empty
      <tr><td colspan="3" class="vacio">Este rol no tiene ingresos ni descuentos.</td></tr>
    @endforelse
    <tr class="total">
      <td>Totales</td>
      <td class="num">{{ $dinero($r->totalIngresos) }}</td>
      <td class="num">{{ $dinero($r->totalDescuentos) }}</td>
    </tr>
  </tbody>
</table>

<table class="cifras">
  <tr class="cierre">
    <td>A pagar</td>
    <td class="val">{{ $dinero($r->aPagar) }}</td>
  </tr>
</table>

@if($rol->observacion)
  <div class="bloque-titulo">Observación</div>
  <table class="datos">
    <tr><td style="text-align: justify;">{{ $rol->observacion }}</td></tr>
  </table>
@endif

<div class="nota">
  Rol de pago cerrado por la Dirección Financiera en el sistema financiero institucional.
  Copia descargada por el servidor desde el Portal del SGTH.
</div>
</body>
</html>
