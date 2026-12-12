<?php

use App\Enums\EstadoTicket;
use App\Enums\RegimenLaboral;
use App\Models\Expediente\Servidor;
use App\Models\Helpdesk\EncuestaSatisfaccion;
use App\Models\Helpdesk\Sla;
use App\Models\Helpdesk\TecnicoDtic;
use App\Models\Helpdesk\Ticket;
use App\Models\User;
use App\Services\Tic\Reportes\ReporteTicketsService;
use Carbon\Carbon;
use Database\Seeders\RolPermisoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Maatwebsite\Excel\Facades\Excel;

/*
| Los indicadores de la mesa de ayuda (pedido del 2026-12-11), dentro del
| reporte «Mesa de ayuda»: eficacia, eficiencia del desempeño, efectividad y
| satisfacción, con su meta, para el período, por subárea de TIC y por técnico
| asignado. Los tickets se arman a mano para que cada cifra se pueda contar:
|
|   #  subárea         técnico  abierto  resuelto  plazo     otro
|   1  Soporte         Ana      03/11    03/11     en plazo  encuesta 5
|   2  Soporte         Ana      04/11    06/11     vencido   encuesta 3
|   3  Soporte         Ana      05/11    06/11     en plazo  reabierto, encuesta 4
|   4  Soporte         Bruno    10/11    —                   en curso
|   5  Infraestructura Bruno    02/11    02/11     en plazo
|   6  Infraestructura —        09/11    —                   anulado
|   7  Infraestructura Bruno    28/10    03/11     en plazo  lo resolvió Ana
|   8  —               —        06/11    —                   abierto
|
| El reloj queda fijo el miércoles 11/11/2026 a las 09:00 y el rango es del 1
| al 11 de noviembre.
*/

uses(Tests\TestCase::class, RefreshDatabase::class);

function ticketDeIndicadores(array $atributos): Ticket
{
    static $n = 0;
    $n++;

    return Ticket::create([
        'codigo_ticket'  => "TIC-IND-{$n}",
        'sla_id'         => Sla::firstOrCreate(['prioridad' => 'media'], ['tiempo_resolucion_horas' => 18, 'tiempo_respuesta_horas' => 4])->id,
        'solicitante_id' => test()->solicitante->id,
        'tipo_ticket'    => 'incidente',
        'asunto'         => "Ticket {$n}",
        'descripcion'    => 'Prueba de indicadores',
        ...$atributos,
    ]);
}

function reporteDeIndicadores(User $quien, array $parametros = []): \Illuminate\Testing\TestResponse
{
    return test()->actingAs($quien, 'sanctum')->get('/api/v1/tic/reportes/tickets?' . http_build_query([
        'desde' => '2026-11-01', 'hasta' => '2026-11-11', ...$parametros,
    ]), ['Accept' => 'application/json']);
}

beforeEach(function () {
    Mail::fake();
    Servidor::unguard();
    Sla::unguard();
    Ticket::unguard();
    $this->seed(RolPermisoSeeder::class);
    $this->travelTo(Carbon::parse('2026-11-11 09:00'));

    // La unidad de TIC y sus subáreas, como en la estructura orgánica (D6).
    $tic = unidadDePrueba(['codigo' => config('helpdesk.unidad_tic_codigo'), 'nombre' => 'Dirección de TIC']);
    $this->soporte = unidadDePrueba(['nombre' => 'Soporte Técnico', 'unidad_padre_id' => $tic->id, 'nivel' => 2]);
    $this->infra = unidadDePrueba(['nombre' => 'Infraestructura y Redes', 'unidad_padre_id' => $tic->id, 'nivel' => 2]);
    unidadDePrueba(['nombre' => 'Desarrollo de Software', 'unidad_padre_id' => $tic->id, 'nivel' => 2]);

    $persona = function (string $cedula, string $nombre, string $apellido, string $rol) {
        $s = Servidor::create(['cedula' => $cedula, 'nombre' => $nombre, 'apellido' => $apellido, 'regimen_laboral' => RegimenLaboral::LOSEP, 'estado' => true]);
        $u = User::factory()->create(['primer_login' => false, 'activo' => true, 'servidor_id' => $s->id]);
        $u->assignRole($rol);

        return [$s, $u];
    };
    [$this->solicitante, $this->usuarioSolicitante] = $persona('0807070701', 'Paola', 'Benavides', 'servidor');
    [, $this->ana] = $persona('0807070702', 'Ana', 'Quiñónez', 'tecnico-dtic');
    [, $this->bruno] = $persona('0807070703', 'Bruno', 'Cortez', 'tecnico-dtic');
    [, $this->jefe] = $persona('0807070704', 'Julia', 'Mina', 'jefe-tic');
    [, $this->coordinador] = $persona('0807070705', 'Carlos', 'Vera', 'coordinador-mesa-ayuda');
    TecnicoDtic::create(['user_id' => $this->ana->id, 'nivel' => 1]);
    TecnicoDtic::create(['user_id' => $this->bruno->id, 'nivel' => 1]);

    $resuelto = fn (int $dia, int $hora = 11) => Carbon::create(2026, 11, $dia, $hora);
    $caso = fn (array $a) => ticketDeIndicadores([
        'estado' => EstadoTicket::CERRADO->value, 'fecha_vencimiento_sla' => $resuelto(30), ...$a,
    ]);
    $encuesta = fn (Ticket $t, int $nota) => EncuestaSatisfaccion::create(['ticket_id' => $t->id, 'calificacion' => $nota, 'fecha_respuesta' => now()]);

    $encuesta($caso(['unidad_tic_id' => $this->soporte->id, 'tecnico_id' => $this->ana->id, 'resuelto_por' => $this->ana->id,
        'created_at' => $resuelto(3, 9), 'resuelto_en' => $resuelto(3), 'fecha_vencimiento_sla' => $resuelto(3, 17)]), 5);
    $encuesta($caso(['unidad_tic_id' => $this->soporte->id, 'tecnico_id' => $this->ana->id, 'resuelto_por' => $this->ana->id,
        'created_at' => $resuelto(4, 9), 'resuelto_en' => $resuelto(6, 10), 'fecha_vencimiento_sla' => $resuelto(5, 9)]), 3);
    $encuesta($caso(['unidad_tic_id' => $this->soporte->id, 'tecnico_id' => $this->ana->id, 'resuelto_por' => $this->ana->id,
        'created_at' => $resuelto(5, 9), 'resuelto_en' => $resuelto(6), 'fecha_vencimiento_sla' => $resuelto(9), 'reabierto_veces' => 1]), 4);
    ticketDeIndicadores(['unidad_tic_id' => $this->soporte->id, 'tecnico_id' => $this->bruno->id, 'estado' => EstadoTicket::EN_PROCESO->value,
        'created_at' => $resuelto(10, 9), 'fecha_vencimiento_sla' => $resuelto(12)]);
    $caso(['unidad_tic_id' => $this->infra->id, 'tecnico_id' => $this->bruno->id, 'resuelto_por' => $this->bruno->id,
        'created_at' => $resuelto(2, 9), 'resuelto_en' => $resuelto(2), 'fecha_vencimiento_sla' => $resuelto(2, 17)]);
    ticketDeIndicadores(['unidad_tic_id' => $this->infra->id, 'estado' => EstadoTicket::ANULADO->value, 'created_at' => $resuelto(9, 9)]);
    $caso(['unidad_tic_id' => $this->infra->id, 'tecnico_id' => $this->bruno->id, 'resuelto_por' => $this->ana->id,
        'created_at' => Carbon::create(2026, 10, 28, 9), 'resuelto_en' => $resuelto(3), 'fecha_vencimiento_sla' => $resuelto(4)]);
    ticketDeIndicadores(['estado' => EstadoTicket::ABIERTO->value, 'created_at' => $resuelto(6, 9)]);
});

test('los indicadores del período, con su cuenta, su meta y si la cumplen', function () {
    $r = app(ReporteTicketsService::class)->generar(Carbon::parse('2026-11-01')->startOfDay(), Carbon::parse('2026-11-11')->endOfDay());
    $i = collect($r['indicadores'])->keyBy('clave');

    expect($i->keys()->all())->toBe(['eficacia', 'eficiencia', 'efectividad', 'satisfaccion', 'satisfaccion_alta'])
        // Recibidos sin el anulado: 6; de ellos, resueltos al cierre: 1, 2, 3 y 5.
        // El 7 se resolvió en el rango, pero llegó antes: no entra.
        ->and($i['eficacia'])->toMatchArray(['numerador' => 4, 'denominador' => 6, 'valor' => 67, 'meta' => 90.0, 'cumple' => false])
        // Resueltos en el rango: 1, 2, 3, 5 y 7; vencido, el 2.
        ->and($i['eficiencia'])->toMatchArray(['nombre' => 'Eficiencia del desempeño', 'numerador' => 4, 'denominador' => 5, 'valor' => 80, 'cumple' => false])
        // El 3 se reabrió.
        ->and($i['efectividad'])->toMatchArray(['numerador' => 4, 'denominador' => 5, 'valor' => 80, 'cumple' => false])
        ->and($i['satisfaccion'])->toMatchArray(['numerador' => null, 'denominador' => 3, 'valor' => 4.0, 'unidad' => '/ 5', 'cumple' => true])
        ->and($i['satisfaccion_alta'])->toMatchArray(['numerador' => 2, 'denominador' => 3, 'valor' => 67, 'cumple' => false])
        // «Recibidos» sigue contando el anulado, como el tablero.
        ->and($r['totales'])->toMatchArray(['abiertos' => 7, 'recibidos_validos' => 6, 'resueltos' => 5, 'reabiertos' => 1, 'en_plazo' => 4, 'con_plazo' => 5]);

    // Las metas salen de la configuración: con 80 % de meta, la eficiencia cumple.
    config(['helpdesk.metas.eficiencia' => 80]);
    $otra = collect(app(ReporteTicketsService::class)->generar(Carbon::parse('2026-11-01')->startOfDay(), Carbon::parse('2026-11-11')->endOfDay())['indicadores'])->keyBy('clave');
    expect($otra['eficiencia'])->toMatchArray(['meta' => 80.0, 'cumple' => true]);
});

test('por subárea de TIC, con las que no tuvieron casos y los que no tienen subárea', function () {
    $r = app(ReporteTicketsService::class)->generar(Carbon::parse('2026-11-01')->startOfDay(), Carbon::parse('2026-11-11')->endOfDay());
    $areas = collect($r['por_area'])->keyBy('area');

    expect($areas->keys()->all())->toBe(['Desarrollo de Software', 'Infraestructura y Redes', 'Soporte Técnico', 'Sin subárea'])
        ->and($areas['Soporte Técnico'])->toMatchArray([
            'abiertos' => 4, 'resueltos' => 3, 'eficacia' => 75, 'cumplimiento_sla' => 67, 'efectividad' => 67,
            'reabiertos' => 1, 'satisfaccion' => 4.0, 'satisfaccion_alta' => 67, 'encuestas' => 3,
        ])
        // El anulado cuenta como recibido, pero no para la eficacia.
        ->and($areas['Infraestructura y Redes'])->toMatchArray([
            'abiertos' => 2, 'recibidos_validos' => 1, 'eficacia' => 100, 'resueltos' => 2, 'cumplimiento_sla' => 100, 'efectividad' => 100, 'satisfaccion_alta' => null,
        ])
        ->and($areas['Desarrollo de Software'])->toMatchArray(['abiertos' => 0, 'eficacia' => null, 'cumplimiento_sla' => null, 'efectividad' => null])
        ->and($areas['Sin subárea'])->toMatchArray(['abiertos' => 1, 'eficacia' => 0])
        // Cada caso está en una sola subárea: suman el total.
        ->and($areas->sum('abiertos'))->toBe($r['totales']['abiertos'])
        ->and($areas->sum('resueltos'))->toBe($r['totales']['resueltos']);
});

test('por técnico cuenta el asignado, no quien lo resolvió', function () {
    $r = app(ReporteTicketsService::class)->generar(Carbon::parse('2026-11-01')->startOfDay(), Carbon::parse('2026-11-11')->endOfDay());
    $tecnicos = collect($r['por_tecnico'])->keyBy('tecnico');

    expect($tecnicos['Ana Quiñónez'])->toMatchArray([
        'abiertos' => 3, 'resueltos' => 3, 'eficacia' => 100, 'cumplimiento_sla' => 67, 'efectividad' => 67, 'satisfaccion' => 4.0, 'en_curso' => 0,
    ])
        // El 7 lo cerró Ana, pero estaba asignado a Bruno: es de Bruno.
        ->and($tecnicos['Bruno Cortez'])->toMatchArray([
            'abiertos' => 2, 'resueltos' => 2, 'eficacia' => 50, 'cumplimiento_sla' => 100, 'efectividad' => 100, 'en_curso' => 1,
        ]);
});

test('el reporte lo ven el jefe de TIC y el coordinador; el técnico y el servidor, no', function () {
    reporteDeIndicadores($this->usuarioSolicitante)->assertForbidden();
    reporteDeIndicadores($this->ana)->assertForbidden();
    reporteDeIndicadores($this->ana, ['formato' => 'pdf'])->assertForbidden();
    reporteDeIndicadores($this->coordinador)->assertOk()->assertJsonPath('datos.indicadores.0.clave', 'eficacia');

    $datos = reporteDeIndicadores($this->jefe)->assertOk()->json('datos');
    expect($datos['metas'])->toEqual(['eficacia' => 90, 'eficiencia' => 85, 'efectividad' => 95, 'satisfaccion' => 4, 'satisfaccion_alta' => 80])
        ->and(collect($datos['por_area'])->pluck('area')->all())->toContain('Soporte Técnico');
});

test('el PDF abre con el resumen gráfico: indicadores, técnicos, subáreas y Pareto', function () {
    $reporte = app(ReporteTicketsService::class)->generar(Carbon::parse('2026-11-01')->startOfDay(), Carbon::parse('2026-11-11')->endOfDay());
    $html = view('pdf.tic.tickets', ['reporte' => $reporte, 'titulo' => 'Indicadores de la mesa de ayuda', 'subtitulo' => '', 'logo' => ''])->render();
    $texto = preg_replace('/\s+/', ' ', strip_tags($html));

    expect($html)->toContain('Resumen gráfico')
        // 1. La eficacia (67 %) no llega a 90: barra roja y la meta punteada en el 90 %.
        ->and($html)->toMatch('#Eficacia</td>\s*<td style="width: 44%;">\s*<div class="pista">\s*<div class="relleno" style="width: 67%; background: \#E03131;"></div>\s*<div class="marca" style="left: 90%;"></div>#')
        ->and($texto)->toContain('✗ No cumple · 90 %')
        ->and($texto)->toContain('✓ Cumple · 4,0')
        // 2. Ana: 2 dentro del plazo y 1 fuera; Bruno: 2 dentro y 1 en curso hoy.
        // Sin casos sin plazo, la leyenda no lo nombra.
        ->and($texto)->toContain('Dentro del plazo Fuera del plazo En curso hoy')
        ->and($texto)->not->toContain('Sin plazo')
        ->and($html)->toMatch('#Ana Quiñónez</td>.*?background: \#2563EB;">2</td>\s*<td [^>]*background: \#D97706;">1</td>#s')
        ->and($html)->toMatch('#Bruno Cortez</td>.*?background: \#2563EB;">2</td>\s*<td [^>]*background: \#7C3AED;">1</td>#s')
        // 3. Solo las subáreas con casos: Desarrollo de Software no tuvo ninguno.
        ->and($texto)->toContain('Eficacia · meta 90 %')
        ->and(substr_count($html, '<td class="et" style="width: 25%; white-space: nowrap;">'))->toBe(3)
        ->and($html)->not->toContain('white-space: nowrap;">Desarrollo de Software</td>')
        // 4. Pareto: los 7 recibidos, todos sin problema frecuente.
        ->and($texto)->toContain('Otro problema (formulario libre)')
        ->and($texto)->toContain('100 % acum. 100 %');

    // Sin tickets en el rango no hay nada que dibujar.
    $vacio = app(ReporteTicketsService::class)->generar(Carbon::parse('2026-09-01')->startOfDay(), Carbon::parse('2026-09-30')->endOfDay());
    expect(view('pdf.tic.tickets', ['reporte' => $vacio, 'titulo' => 'x', 'subtitulo' => '', 'logo' => ''])->render())
        ->not->toContain('Resumen gráfico');
});

test('el PDF y el Excel llevan los indicadores y la subárea', function () {
    $pdf = reporteDeIndicadores($this->jefe, ['formato' => 'pdf'])->assertOk();
    expect($pdf->headers->get('content-type'))->toBe('application/pdf');

    $html = view('pdf.tic.tickets', [
        'reporte'   => app(ReporteTicketsService::class)->generar(Carbon::parse('2026-11-01')->startOfDay(), Carbon::parse('2026-11-11')->endOfDay()),
        'titulo'    => 'Indicadores de la mesa de ayuda', 'subtitulo' => '', 'logo' => '',
    ])->render();
    expect($html)->toContain('<h1>Indicadores de la mesa de ayuda</h1>')
        ->toContain('Eficiencia del desempeño')
        ->toContain('4 de 6')
        ->toContain('≥ 90 %')
        ->toContain('≥ 4,0 / 5')
        ->toContain('No cumple')
        ->toContain('Por subárea de TIC')
        ->toContain('Sin subárea');

    Excel::fake();
    reporteDeIndicadores($this->jefe, ['formato' => 'excel'])->assertOk();
    Excel::assertDownloaded('mesa-de-ayuda-2026-11-01-a-2026-11-11.xlsx', function ($libro) {
        $hojas = $libro->sheets();
        $indicadores = $hojas[0]->array();
        $areas = $hojas[1]->array();

        return collect($hojas)->map->title()->all() === ['Indicadores', 'Por subárea', 'Por técnico', 'Por categoría', 'Por problema']
            && $indicadores[0] === ['Eficacia', ReporteTicketsService::INDICADORES['eficacia']['formula'], 4, 6, 67, 90.0, 'No cumple']
            && end($areas)[0] === 'Total' && end($areas)[1] === 7;
    });
});
