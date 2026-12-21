@extends('pdf.tic._base')

@php
    $t = $reporte['totales'];
    $decimal = fn ($v) => $v === null ? '—' : number_format((float) $v, 1, ',', '.');
    $entero = fn ($v) => $v === null ? '—' : (string) $v;
    $fecha = fn ($iso) => $iso ? \Carbon\Carbon::parse($iso)->setTimezone(config('app.timezone'))->format('d/m/Y') : '—';
    $varios = count($reporte['contratos']) > 1 || $reporte['contrato_id'] === null;
    $dias = fn (array $f, string $campo) => $f[$campo] === null ? '—' : $f[$campo] . ($f['en_curso'] ? ' *' : '');
@endphp

@section('contenido')
    <table class="resumen">
        <tr>
            <td><div class="cifra">{{ $t['requerimientos'] }}</div><div class="rotulo">Requerimientos</div></td>
            <td><div class="cifra">{{ $t['resueltos'] }}</div><div class="rotulo">Resueltos por el proveedor</div></td>
            <td><div class="cifra">{{ $t['no_cubiertos'] }}</div><div class="rotulo">No cubiertos</div></td>
            <td><div class="cifra">{{ $t['sin_arreglo'] }}</div><div class="rotulo">Sin arreglo</div></td>
            <td><div class="cifra">{{ $t['devueltos'] }}</div><div class="rotulo">Devueltos a TIC</div></td>
            <td><div class="cifra">{{ $t['en_curso'] }}</div><div class="rotulo">En curso</div></td>
            <td><div class="cifra">{{ $decimal($t['dias_promedio']) }}</div><div class="rotulo">Días promedio</div></td>
            <td><div class="cifra">{{ $decimal($t['dias_habiles_promedio']) }}</div><div class="rotulo">Días hábiles promedio</div></td>
        </tr>
    </table>

    @if($varios)
        <div class="grupo">Por contrato</div>
        @if(count($reporte['contratos']) === 0)
            <p class="vacio">Ningún contrato tuvo requerimientos en el período.</p>
        @else
            <table class="listado">
                <thead>
                    <tr>
                        <th>Contrato</th>
                        <th>Proveedor</th>
                        <th>Administrador</th>
                        <th class="num">Requerimientos</th>
                        <th class="num">Resueltos</th>
                        <th class="num">No cubiertos</th>
                        <th class="num">Sin arreglo</th>
                        <th class="num">Devueltos</th>
                        <th class="num">En curso</th>
                        <th class="num">Días prom. / máx.</th>
                        <th class="num">Hábiles prom. / máx.</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($reporte['contratos'] as $c)
                        <tr>
                            <td>{{ $c['proceso'] }}@if($c['tipo'])<br><span style="color: #5b6b63;">{{ $c['tipo'] }}</span>@endif</td>
                            <td>{{ $c['proveedor'] ?? '—' }}</td>
                            <td>{{ $c['administrador'] ?? '—' }}</td>
                            <td class="num">{{ $c['requerimientos'] }}</td>
                            <td class="num">{{ $c['resueltos'] }}</td>
                            <td class="num">{{ $c['no_cubiertos'] }}</td>
                            <td class="num">{{ $c['sin_arreglo'] }}</td>
                            <td class="num">{{ $c['devueltos'] }}</td>
                            <td class="num">{{ $c['en_curso'] }}</td>
                            <td class="num">{{ $decimal($c['dias_promedio']) }} / {{ $entero($c['dias_maximo']) }}</td>
                            <td class="num">{{ $decimal($c['dias_habiles_promedio']) }} / {{ $entero($c['dias_habiles_maximo']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    @else
        @foreach($reporte['contratos'] as $c)
            <p class="nota">
                {{ $c['tipo'] ?? 'Contrato' }} · vigencia {{ $fecha($c['fecha_inicio']) }} al {{ $fecha($c['fecha_fin']) }}
                @if($t['dias_maximo'] !== null) · el que más tardó: {{ $t['dias_maximo'] }} {{ $t['dias_maximo'] === 1 ? 'día' : 'días' }} ({{ $t['dias_habiles_maximo'] }} {{ $t['dias_habiles_maximo'] === 1 ? 'hábil' : 'hábiles' }})@endif
            </p>
        @endforeach
    @endif

    <div class="grupo">Requerimientos</div>
    @if(count($reporte['requerimientos']) === 0)
        <p class="vacio">No se escaló ningún ticket al proveedor en el período.</p>
    @else
        <table class="listado">
            <thead>
                <tr>
                    <th style="width: 9%;">Requerimiento</th>
                    @if($varios)<th style="width: 11%;">Contrato</th>@endif
                    <th style="width: 10%;">Ticket</th>
                    <th>Equipo</th>
                    <th class="num" style="width: 7%;">Escalado</th>
                    <th class="num" style="width: 7%;">Recibido</th>
                    <th class="num" style="width: 8%;">Requerimiento</th>
                    <th class="num" style="width: 7%;">Atendido</th>
                    <th style="width: 11%;">Situación</th>
                    <th class="num" style="width: 5%;">Días</th>
                    <th class="num" style="width: 6%;">Hábiles</th>
                </tr>
            </thead>
            <tbody>
                @foreach($reporte['requerimientos'] as $f)
                    <tr>
                        <td>{{ $f['numero'] }}</td>
                        @if($varios)<td>{{ $f['contrato'] }}</td>@endif
                        <td>{{ $f['folio'] }}</td>
                        <td>{{ $f['equipo'] ?? '—' }}</td>
                        <td class="num">{{ $fecha($f['escalado_en']) }}</td>
                        <td class="num">{{ $fecha($f['recibido_en']) }}</td>
                        <td class="num">{{ $fecha($f['requerimiento_en']) }}</td>
                        <td class="num">{{ $fecha($f['atendido_en']) }}</td>
                        <td>{{ $f['situacion_etiqueta'] }}</td>
                        <td class="num">{{ $dias($f, 'dias') }}</td>
                        <td class="num">{{ $dias($f, 'dias_habiles') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <p class="nota">
        Los días van desde la fecha del requerimiento al proveedor —o desde que el administrador lo recibió, si no se imprimió—
        hasta la fecha en que el proveedor atendió. Los hábiles no cuentan fines de semana ni feriados institucionales.
        * Sigue con el proveedor: los días van hasta hoy y no entran en el promedio.
    </p>
@endsection
