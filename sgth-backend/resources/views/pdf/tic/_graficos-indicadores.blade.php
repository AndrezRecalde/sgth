{{-- El resumen gráfico de los indicadores de la mesa de ayuda (2026-12-12):
     los mismos cuatro gráficos de la pantalla. dompdf no ejecuta JavaScript,
     así que son barras horizontales hechas con tablas y bloques de ancho en
     porcentaje; en el Pareto, el acumulado va en una columna, no en una línea.
     Cada barra lleva su cifra y cada indicador «Cumple» o «No cumple»: impreso
     en blanco y negro se sigue leyendo. Los colores son los de la pantalla. --}}
@php
    $metas = $reporte['metas'];
    $num = fn ($v, $dec = 0) => number_format((float) $v, $dec, ',', '.');
    $ancho = fn ($v, $max) => $v === null || $max <= 0 ? 0 : round(max(0, min(100, $v / $max * 100)), 1);
    $color = [
        'cumple' => '#059669', 'no_cumple' => '#E03131', 'barra' => '#2563EB',
        'dentro' => '#2563EB', 'fuera' => '#D97706', 'sin_plazo' => '#94A3B8', 'en_curso' => '#7C3AED',
        'resto' => '#94A3B8',
    ];

    // 1. Cada indicador frente a su meta.
    $indicadores = collect($reporte['indicadores'])->map(fn ($i) => [
        'nombre' => $i['nombre'],
        'valor'  => $i['valor'],
        'max'    => $i['unidad'] === '%' ? 100 : 5,
        'meta'   => $i['meta'],
        'texto'  => $i['valor'] === null ? '—' : ($i['unidad'] === '%' ? $num($i['valor']) . ' %' : $num($i['valor'], 1) . ' / 5'),
        'meta_t' => $i['meta'] === null ? 'sin meta' : ($i['unidad'] === '%' ? $num($i['meta']) . ' %' : $num($i['meta'], 1)),
        'cumple' => $i['cumple'],
    ]);

    // 2. Los casos de cada técnico: resueltos en el período (dentro del plazo,
    // fuera de él o sin plazo) y los que tiene en curso hoy.
    $partes = [
        'dentro' => 'Dentro del plazo', 'fuera' => 'Fuera del plazo', 'sin_plazo' => 'Sin plazo', 'en_curso' => 'En curso hoy',
    ];
    $tecnicos = collect($reporte['por_tecnico'])
        ->map(function ($f) {
            $valores = [
                'dentro'    => (int) $f['en_plazo'],
                'fuera'     => max(0, (int) $f['con_plazo'] - (int) $f['en_plazo']),
                'sin_plazo' => max(0, (int) $f['resueltos'] - (int) $f['con_plazo']),
                'en_curso'  => (int) ($f['en_curso'] ?? 0),
            ];

            return ['nombre' => $f['tecnico'], 'valores' => $valores, 'total' => array_sum($valores)];
        })
        ->filter(fn ($t) => $t['total'] > 0)
        ->sortByDesc('total')->values();
    $mayorCarga = max(1, (int) $tecnicos->max('total'));
    // En la leyenda, solo las partes que aparecen.
    $partesUsadas = array_filter($partes, fn ($clave) => $tecnicos->sum(fn ($t) => $t['valores'][$clave]) > 0, ARRAY_FILTER_USE_KEY);

    // 3. Por subárea, una columna por indicador; solo las que tuvieron casos.
    $columnas = [
        ['Eficacia', 'eficacia', 'eficacia'],
        ['Eficiencia', 'cumplimiento_sla', 'eficiencia'],
        ['Efectividad', 'efectividad', 'efectividad'],
    ];
    $areas = collect($reporte['por_area'])->filter(fn ($f) => $f['abiertos'] > 0 || $f['resueltos'] > 0)->values();

    // 4. Pareto de los casos recibidos por problema, de mayor a menor. En
    // azul, los que juntos llegan al 80 %: los que más conviene resolver.
    $recibidos = max(1, collect($reporte['por_problema'])->sum('abiertos'));
    $acumulado = 0;
    $problemas = collect($reporte['por_problema'])
        ->filter(fn ($f) => $f['abiertos'] > 0)
        ->sortByDesc('abiertos')->values()
        ->map(function ($f) use (&$acumulado, $recibidos) {
            $antes = $acumulado;
            $parte = $f['abiertos'] / $recibidos * 100;
            $acumulado += $parte;

            return ['nombre' => $f['problema'], 'parte' => $parte, 'acumulado' => $acumulado, 'principal' => $antes < 80];
        });
    $mayorParte = max(1, (float) $problemas->max('parte'));
@endphp

<style>
    .graficos { width: 100%; border-collapse: separate; border-spacing: 6px 6px; margin: 0 -6px 4px -6px; }
    .graficos td.panel { width: 50%; border: 0.7px solid #cfdad4; padding: 7px 9px 6px; vertical-align: top; }
    .panel .tit { font-size: 9.5px; font-weight: bold; color: #17593f; margin-bottom: 1px; }
    .panel .sub { font-size: 7.5px; color: #5b6b63; margin-bottom: 5px; }
    .panel .sin-datos { font-size: 8px; color: #5b6b63; font-style: italic; padding: 6px 0; }
    .barras { width: 100%; border-collapse: collapse; }
    .barras td { font-size: 8px; padding: 2px 0; vertical-align: middle; }
    .barras .barras td { padding: 0; }
    .barras td.et { padding-right: 6px; color: #222; }
    .barras td.val { text-align: right; padding-left: 6px; white-space: nowrap; font-weight: bold; color: #222; }
    .barras td.est { text-align: left; padding-left: 6px; white-space: nowrap; font-size: 7.5px; }
    .barras td.col { font-size: 8px; font-weight: bold; color: #333; padding-left: 4px; }
    .barras td.col span { font-weight: normal; color: #5b6b63; }
    .pista { position: relative; height: 9px; background: #eef2f0; }
    .relleno { position: absolute; left: 0; top: 0; height: 9px; }
    .marca { position: absolute; top: -2px; height: 13px; border-left: 1.3px dashed #333; }
    .ok { color: #17593f; }
    .mal { color: #b42318; }
    .segs { width: 100%; border-collapse: collapse; }
    .segs td { height: 10px; padding: 0; font-size: 7px; color: #fff; text-align: center; border-right: 1.5px solid #fff; }
    .ley { font-size: 7.5px; color: #5b6b63; margin-bottom: 4px; }
    .cuadro { display: inline-block; width: 7px; height: 7px; margin: 0 2px 0 8px; }
    .ley .cuadro.primero { margin-left: 0; }
</style>

@if($reporte['totales']['abiertos'] > 0 || $reporte['totales']['resueltos'] > 0)
    <div class="grupo">Resumen gráfico</div>
    <table class="graficos">
        <tr>
            <td class="panel">
                <div class="tit">1. Indicadores frente a su meta</div>
                <div class="sub">La línea punteada es la meta de cada indicador.</div>
                <table class="barras">
                    @foreach($indicadores as $i)
                        <tr>
                            <td class="et" style="width: 30%;">{{ $i['nombre'] }}</td>
                            <td style="width: 44%;">
                                <div class="pista">
                                    @if($i['valor'] !== null)
                                        <div class="relleno" style="width: {{ $ancho($i['valor'], $i['max']) }}%; background: {{ $i['cumple'] === false ? $color['no_cumple'] : $color['cumple'] }};"></div>
                                    @endif
                                    @if($i['meta'] !== null)
                                        <div class="marca" style="left: {{ $ancho($i['meta'], $i['max']) }}%;"></div>
                                    @endif
                                </div>
                            </td>
                            <td class="val" style="width: 11%;">{{ $i['texto'] }}</td>
                            <td class="est {{ $i['cumple'] === false ? 'mal' : 'ok' }}" style="width: 15%;">
                                {{ $i['cumple'] === null ? 'Sin datos' : ($i['cumple'] ? '✓ Cumple' : '✗ No cumple') }} · {{ $i['meta_t'] }}
                            </td>
                        </tr>
                    @endforeach
                </table>
            </td>

            <td class="panel">
                <div class="tit">2. Casos por técnico asignado</div>
                @if($tecnicos->isEmpty())
                    <div class="sin-datos">Ningún técnico tuvo casos en el período.</div>
                @else
                    <div class="ley">
                        @foreach($partesUsadas as $clave => $nombre)
                            <span class="cuadro {{ $loop->first ? 'primero' : '' }}" style="background: {{ $color[$clave] }};"></span>{{ $nombre }}
                        @endforeach
                    </div>
                    <table class="barras">
                        @foreach($tecnicos as $t)
                            <tr>
                                <td class="et" style="width: 26%;">{{ $t['nombre'] }}</td>
                                <td style="width: 64%;">
                                    <table class="segs">
                                        <tr>
                                            @foreach($t['valores'] as $clave => $n)
                                                @if($n > 0)
                                                    <td style="width: {{ round($n / $mayorCarga * 100, 1) }}%; background: {{ $color[$clave] }};">{{ $n / $mayorCarga >= 0.06 ? $n : '' }}</td>
                                                @endif
                                            @endforeach
                                            @if($t['total'] < $mayorCarga)
                                                <td style="width: {{ round(($mayorCarga - $t['total']) / $mayorCarga * 100, 1) }}%; border-right: 0;"></td>
                                            @endif
                                        </tr>
                                    </table>
                                </td>
                                <td class="val" style="width: 10%;">{{ $t['total'] }}</td>
                            </tr>
                        @endforeach
                    </table>
                @endif
            </td>
        </tr>
        <tr>
            <td class="panel">
                <div class="tit">3. Indicadores por subárea de TIC</div>
                <div class="sub">En rojo, la subárea que no llega a la meta (línea punteada).</div>
                @if($areas->isEmpty())
                    <div class="sin-datos">Ninguna subárea tuvo casos en el período.</div>
                @else
                    <table class="barras">
                        <tr>
                            <td style="width: 25%;"></td>
                            @foreach($columnas as [$nombre, , $clave])
                                <td class="col" style="width: 25%;">{{ $nombre }} <span>· meta {{ $num($metas[$clave]) }} %</span></td>
                            @endforeach
                        </tr>
                        @foreach($areas as $a)
                            <tr>
                                <td class="et" style="width: 25%; white-space: nowrap;">{{ $a['area'] }}</td>
                                @foreach($columnas as [, $campo, $clave])
                                    @php
                                        $bajoMeta = $a[$campo] !== null && $a[$campo] < $metas[$clave];
                                    @endphp
                                    <td style="width: 25%; padding-left: 4px;">
                                        <table class="barras">
                                            <tr>
                                                <td style="width: 70%;">
                                                    <div class="pista">
                                                        @if($a[$campo] !== null)
                                                            <div class="relleno" style="width: {{ $ancho($a[$campo], 100) }}%; background: {{ $bajoMeta ? $color['no_cumple'] : $color['barra'] }};"></div>
                                                        @endif
                                                        <div class="marca" style="left: {{ $ancho($metas[$clave], 100) }}%;"></div>
                                                    </div>
                                                </td>
                                                <td class="val {{ $bajoMeta ? 'mal' : '' }}" style="width: 30%;">{{ $a[$campo] === null ? '—' : $num($a[$campo]) . ' %' }}</td>
                                            </tr>
                                        </table>
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </table>
                @endif
            </td>

            <td class="panel">
                <div class="tit">4. Problemas frecuentes (Pareto)</div>
                <div class="sub">Casos recibidos, de mayor a menor. En azul, los que juntos llegan al 80 %: los que más conviene resolver.</div>
                @if($problemas->isEmpty())
                    <div class="sin-datos">Sin casos recibidos en el período.</div>
                @else
                    <table class="barras">
                        @foreach($problemas as $p)
                            <tr>
                                <td class="et" style="width: 40%; white-space: nowrap;">{{ \Illuminate\Support\Str::limit($p['nombre'], 42, '…') }}</td>
                                <td style="width: 34%;">
                                    <div class="pista" style="background: transparent;">
                                        <div class="relleno" style="width: {{ $ancho($p['parte'], $mayorParte) }}%; background: {{ $p['principal'] ? $color['barra'] : $color['resto'] }};"></div>
                                    </div>
                                </td>
                                <td class="val" style="width: 12%;">{{ $num($p['parte']) }} %</td>
                                <td class="est" style="width: 14%; color: #5b6b63;">acum. {{ $num(min(100, $p['acumulado'])) }} %</td>
                            </tr>
                        @endforeach
                    </table>
                @endif
            </td>
        </tr>
    </table>
@endif
