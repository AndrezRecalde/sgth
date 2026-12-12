@extends('pdf.tic._base')

{{-- Los indicadores de la mesa de ayuda (2026-12-11) y las cifras por subárea
     de TIC, técnico, categoría y problema, con el resumen gráfico arriba
     (2026-12-12, `_graficos-indicadores`). dompdf no respeta los anchos de un
     colgroup: van en cada celda. --}}
@php
    $t = $reporte['totales'];
    $metas = $reporte['metas'];
    $valor = fn ($v, $sufijo = '') => $v === null ? '—' : number_format((float) $v, is_float($v) ? 1 : 0, ',', '.') . $sufijo;
    // En rojo lo que no llega a su meta; sin datos, no se marca.
    $bajo = fn (string $clave, $v) => $v !== null && isset($metas[$clave]) && $v < $metas[$clave] ? 'num bajo' : 'num';
    // La meta en porcentaje va sin decimales si es entera (90 %); la
    // satisfacción, con uno (4,0 / 5).
    $meta = fn (array $i) => '≥ ' . ($i['unidad'] === '%'
        ? number_format((float) $i['meta'], fmod((float) $i['meta'], 1.0) == 0.0 ? 0 : 1, ',', '.') . ' %'
        : number_format((float) $i['meta'], 1, ',', '.') . ' / 5');
    $calculo = fn (array $i) => match (true) {
        $i['denominador'] === 0 => 'Sin ' . ($i['clave'] === 'eficacia' ? 'casos recibidos' : (str_starts_with($i['clave'], 'satisfaccion') ? 'encuestas' : 'casos resueltos')),
        $i['numerador'] === null => $i['denominador'] . ' ' . ($i['denominador'] === 1 ? 'encuesta' : 'encuestas'),
        default => "{$i['numerador']} de {$i['denominador']}",
    };
    // Por subárea suma el total: cada caso tiene una subárea o va a «Sin
    // subárea». Por técnico no: los que nadie tomó no están en ninguna fila.
    $secciones = [
        ['Por subárea de TIC', 'area', 'Subárea', $reporte['por_area'], ['area' => 'Total', ...$t]],
        ['Por técnico asignado', 'tecnico', 'Técnico', $reporte['por_tecnico'], null],
        ['Por categoría', 'categoria', 'Categoría', $reporte['por_categoria'], null],
        ['Por problema frecuente', 'problema', 'Problema', $reporte['por_problema'], null],
    ];
@endphp

@section('estilos')
    <style>
        table.listado td.bajo { color: #b42318; font-weight: bold; }
        table.listado th.grupo-col { text-align: center; }
        .estado { font-size: 8px; font-weight: bold; text-transform: uppercase; letter-spacing: 0.3px; padding: 1px 5px; }
        .estado.cumple { color: #17593f; background: #e3f1ea; }
        .estado.no-cumple { color: #b42318; background: #fdecea; }
        .estado.sin-datos { color: #5b6b63; background: #eef2f0; }
        .junto { page-break-inside: avoid; }
    </style>
@endsection

@section('contenido')
    <table class="resumen">
        <tr>
            <td><div class="cifra">{{ $t['abiertos'] }}</div><div class="rotulo">Recibidos</div></td>
            <td><div class="cifra">{{ $t['resueltos'] }}</div><div class="rotulo">Resueltos</div></td>
            <td><div class="cifra">{{ $valor($t['cumplimiento_sla'], ' %') }}</div><div class="rotulo">Dentro del plazo</div></td>
            <td><div class="cifra">{{ $valor($t['horas_asignacion'], ' h') }}</div><div class="rotulo">Hasta la asignación</div></td>
            <td><div class="cifra">{{ $valor($t['horas_resolucion'], ' h') }}</div><div class="rotulo">Tiempo de resolución</div></td>
            <td><div class="cifra">{{ $valor($t['satisfaccion'], ' / 5') }}</div><div class="rotulo">Satisfacción</div></td>
        </tr>
    </table>
    <p class="nota">Recibidos: abiertos en el período. Resueltos: resueltos en el período. Hasta la asignación: promedio en horas hábiles desde que se abrió hasta que tuvo técnico. Tiempo de resolución: promedio en horas hábiles, sin contar la espera del usuario.</p>

    @include('pdf.tic._graficos-indicadores')

    <div class="junto">
        <div class="grupo">Indicadores del período</div>
        <table class="listado">
            <thead>
                <tr>
                    <th style="width: 18%;">Indicador</th>
                    <th style="width: 44%;">Fórmula</th>
                    <th class="num" style="width: 10%;">Cálculo</th>
                    <th class="num" style="width: 9%;">Resultado</th>
                    <th class="num" style="width: 9%;">Meta</th>
                    <th style="width: 10%;">Estado</th>
                </tr>
            </thead>
            <tbody>
                @foreach($reporte['indicadores'] as $i)
                    <tr>
                        <td style="width: 18%;"><strong>{{ $i['nombre'] }}</strong></td>
                        <td style="width: 44%;">{{ $i['formula'] }}</td>
                        <td class="num" style="width: 10%;">{{ $calculo($i) }}</td>
                        <td class="{{ $i['cumple'] === false ? 'num bajo' : 'num' }}" style="width: 9%;">{{ $valor($i['valor'], $i['unidad'] === '%' ? ' %' : ' / 5') }}</td>
                        <td class="num" style="width: 9%;">{{ $meta($i) }}</td>
                        <td style="width: 10%;">
                            @if($i['cumple'] === null)
                                <span class="estado sin-datos">Sin datos</span>
                            @elseif($i['cumple'])
                                <span class="estado cumple">Cumple</span>
                            @else
                                <span class="estado no-cumple">No cumple</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <p class="nota">TIC no tiene una matriz oficial de indicadores: las fórmulas y las metas son las acordadas con la Unidad de TIC. Cada caso se cuenta para el técnico asignado y para la subárea que lo atiende. En las tablas siguientes, en rojo lo que no alcanza su meta.</p>
    </div>

    @foreach($secciones as [$seccion, $campo, $columna, $filas, $total])
        {{-- Una tabla corta no se parte: el título no queda solo al pie de la página. --}}
        <div class="{{ count($filas) <= 12 ? 'junto' : '' }}">
            <div class="grupo">{{ $seccion }}</div>
            @if(count($filas) === 0)
                <p class="vacio">Sin tickets en el período.</p>
            @else
                <table class="listado">
                    <thead>
                        <tr>
                            <th rowspan="2" style="width: 20%;">{{ $columna }}</th>
                            <th colspan="{{ $campo === 'tecnico' ? 4 : 3 }}" class="grupo-col">Casos</th>
                            <th colspan="3" class="grupo-col">Indicadores</th>
                            <th colspan="3" class="grupo-col">Satisfacción</th>
                            <th colspan="2" class="grupo-col">Promedio en horas hábiles</th>
                        </tr>
                        <tr>
                            <th class="num">Recibidos</th>
                            <th class="num">Resueltos</th>
                            <th class="num">Reabiertos</th>
                            @if($campo === 'tecnico')<th class="num">En curso hoy</th>@endif
                            <th class="num">Eficacia</th>
                            <th class="num">Eficiencia</th>
                            <th class="num">Efectividad</th>
                            <th class="num">Promedio</th>
                            <th class="num">Notas 4 y 5</th>
                            <th class="num">Encuestas</th>
                            <th class="num">Hasta asignar</th>
                            <th class="num">Resolución</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($total === null ? $filas : [...$filas, $total] as $f)
                            <tr @class(['total' => $total !== null && $loop->last])>
                                <td style="width: 20%;">{{ $f[$campo] }}</td>
                                <td class="num">{{ $f['abiertos'] }}</td>
                                <td class="num">{{ $f['resueltos'] }}</td>
                                <td class="num">{{ $f['reabiertos'] }}</td>
                                @if($campo === 'tecnico')<td class="num">{{ $f['en_curso'] }}</td>@endif
                                <td class="{{ $bajo('eficacia', $f['eficacia']) }}">{{ $valor($f['eficacia'], ' %') }}</td>
                                <td class="{{ $bajo('eficiencia', $f['cumplimiento_sla']) }}">{{ $valor($f['cumplimiento_sla'], ' %') }}</td>
                                <td class="{{ $bajo('efectividad', $f['efectividad']) }}">{{ $valor($f['efectividad'], ' %') }}</td>
                                <td class="{{ $bajo('satisfaccion', $f['satisfaccion']) }}">{{ $valor($f['satisfaccion']) }}</td>
                                <td class="{{ $bajo('satisfaccion_alta', $f['satisfaccion_alta']) }}">{{ $valor($f['satisfaccion_alta'], ' %') }}</td>
                                <td class="num">{{ $f['encuestas'] }}</td>
                                <td class="num">{{ $valor($f['horas_asignacion'], ' h') }}</td>
                                <td class="num">{{ $valor($f['horas_resolucion'], ' h') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    @endforeach
@endsection
