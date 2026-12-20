<?php

use App\Enums\RegimenLaboral;
use App\Models\Asistencia\FeriadoInstitucional;
use App\Models\Expediente\Servidor;
use App\Models\Helpdesk\EscalamientoProveedor;
use App\Models\Helpdesk\Ticket;
use App\Models\InventarioTi\BienInformatico;
use App\Models\InventarioTi\ContratoVigencia;
use App\Models\InventarioTi\Marca;
use App\Models\InventarioTi\TipoBien;
use App\Models\User;
use App\Services\Helpdesk\Sla\CalendarioHabil;
use Database\Seeders\RolPermisoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Maatwebsite\Excel\Facades\Excel;

/*
| El reporte por contrato (PR E, docs/diseno-mantenimientos-y-proveedor-tic.md,
| I2): los requerimientos al proveedor de cada contrato en un período, cuántos
| resolvió, cuántos no cubrió y cuántos días tardó. Los días van desde el
| requerimiento, o la recepción si no se imprimió (D16), en calendario y en
| hábiles (D17). La mesa entera ve todos los contratos; el administrador, los
| suyos (D18). El reloj queda fijo el miércoles 2026-10-14; el viernes 9 es
| feriado.
*/

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    Servidor::unguard();
    BienInformatico::unguard();
    $this->seed(RolPermisoSeeder::class);
    $this->travelTo(Carbon::parse('2026-10-14 09:00'));
    FeriadoInstitucional::create(['mes' => 10, 'dia' => 9, 'descripcion' => 'Independencia de Guayaquil', 'es_nacional' => true, 'es_movil' => false]);

    $servidor = fn (string $cedula, string $apellido, string $nombre) => Servidor::create([
        'cedula' => $cedula, 'nombre' => $nombre, 'apellido' => $apellido, 'regimen_laboral' => RegimenLaboral::LOSEP, 'estado' => true,
    ]);
    $usuario = function (?Servidor $s, string $rol) {
        $u = User::factory()->create(['primer_login' => false, 'activo' => true, 'servidor_id' => $s?->id]);
        $u->assignRole($rol);

        return $u;
    };

    $this->paola = $servidor('0808080801', 'Benavides', 'Paola');
    $this->usuarioPaola = $usuario($this->paola, 'servidor');
    $this->jefe = $usuario($servidor('0808080802', 'Cortez', 'Rosa'), 'jefe-tic');
    $this->carlos = $servidor('0808080803', 'Quiñónez', 'Carlos');
    $this->administrador = $usuario($this->carlos, 'tecnico-dtic');
    $this->otroTecnico = $usuario($servidor('0808080804', 'Mina', 'Luis'), 'tecnico-dtic');
    $this->marta = $servidor('0808080805', 'Valencia', 'Marta');

    $contrato = fn (string $proceso, Servidor $admin, string $tipo = 'subasta_inversa_electronica') => ContratoVigencia::create([
        'proceso' => $proceso, 'tipo_contrato' => $tipo, 'proveedor' => 'Compusur S.A.', 'objeto' => 'Vigencia tecnológica',
        'administrador_id' => $admin->id, 'fecha_inicio' => '2026-01-01', 'fecha_fin' => '2026-12-31',
    ]);
    $this->vigencia = $contrato('SIE-GADPE-018-2026', $this->carlos);
    $this->servicio = $contrato('RE-GADPE-004-2026', $this->marta, 'regimen_especial');
    $this->equipo = BienInformatico::create([
        'codigo_qr' => '1774-QR', 'codigo_institucional' => '001774',
        'tipo_bien_id' => TipoBien::create(['nombre' => 'Computador'])->id, 'marca_id' => Marca::create(['nombre' => 'DELL'])->id,
        'modelo' => 'OPTIPLEX 7480', 'estado_operativo' => 'en_uso', 'condicion_fisica' => 'bueno', 'contrato_vigencia_id' => $this->vigencia->id,
    ]);
});

function ticketDelReporteDeContratos(string $estado): Ticket
{
    // Contados en la base, que vuelve a cero en cada prueba: un `static` seguiría.
    $n = Ticket::withTrashed()->count() + 1;

    return Ticket::create([
        'codigo_ticket' => sprintf('TIC-2026-%05d', 900 + $n), 'solicitante_id' => test()->paola->id, 'tipo_ticket' => 'atencion',
        'estado' => $estado, 'asunto' => "Ticket {$n} del reporte", 'descripcion' => 'Para el reporte por contrato.', 'nivel' => 3,
        'bien_informatico_id' => test()->equipo->id,
    ]);
}

function requerimientoDelReporte(ContratoVigencia $contrato, array $datos = [], string $estadoTicket = 'resuelto'): EscalamientoProveedor
{
    $n = EscalamientoProveedor::count() + 1;

    return EscalamientoProveedor::create(array_merge([
        'ticket_id' => ticketDelReporteDeContratos($estadoTicket)->id, 'contrato_vigencia_id' => $contrato->id,
        'numero' => sprintf('RP-2026-%04d', $n), 'diagnostico' => 'Diagnóstico de TIC para el reporte.',
        'escalado_por' => test()->jefe->id, 'escalado_en' => '2026-10-05 10:00',
    ], $datos));
}

/** Lo que registra el administrador cuando responde el proveedor. */
function respuestaDelProveedor(string $veredicto, string $recibido, string $atendido, ?string $requerimiento = null): array
{
    return [
        'recibido_por' => test()->administrador->id, 'recibido_en' => $recibido, 'documento_generado_en' => $requerimiento,
        'veredicto' => $veredicto, 'resolucion_proveedor' => 'Lo que hizo el proveedor.', 'atendido_en' => $atendido,
        'veredicto_por' => test()->administrador->id, 'veredicto_en' => "{$atendido} 16:00", 'tecnico_proveedor' => 'Jorge Preciado',
    ];
}

function reporteDeContratos(User $quien, array $parametros = []): \Illuminate\Testing\TestResponse
{
    $parametros = array_merge(['desde' => '2026-10-01', 'hasta' => '2026-10-14'], $parametros);

    return test()->actingAs($quien, 'sanctum')->get('/api/v1/tic/reportes/contratos?' . http_build_query($parametros), ['Accept' => 'application/json']);
}

/** Los requerimientos de un período de octubre, en los dos contratos. */
function requerimientosDeOctubre(): void
{
    $vigencia = test()->vigencia;
    // Requerimiento el martes 6, atendido el lunes 12: 6 días; hábiles, el 7, el 8 y el 12 (el 9 es feriado).
    requerimientoDelReporte($vigencia, respuestaDelProveedor('atendido', '2026-10-05 15:00', '2026-10-12', '2026-10-06 08:30'));
    // Sin requerimiento impreso: desde la recepción del jueves 8 hasta el lunes 12.
    requerimientoDelReporte($vigencia, ['escalado_en' => '2026-10-07 10:00', ...respuestaDelProveedor('no_cubierto', '2026-10-08 11:00', '2026-10-12')]);
    // Impreso después de que el proveedor atendió: no fue el que se le envió; cuenta la recepción.
    requerimientoDelReporte($vigencia, respuestaDelProveedor('reemplazado', '2026-10-06 09:00', '2026-10-07', '2026-10-13 10:00'));
    // Sigue con el proveedor desde el lunes 12: dos días hasta hoy, que no entran en el promedio.
    requerimientoDelReporte($vigencia, [
        'escalado_en' => '2026-10-12 08:00', 'recibido_por' => test()->administrador->id, 'recibido_en' => '2026-10-12 09:00',
        'documento_generado_en' => '2026-10-12 09:30',
    ], 'con_proveedor');
    requerimientoDelReporte($vigencia, [
        'escalado_en' => '2026-10-08 10:00', 'devuelto_por' => test()->administrador->id, 'devuelto_en' => '2026-10-08 12:00',
        'motivo_devolucion' => 'El equipo no es de este contrato.',
    ], 'asignado');
    requerimientoDelReporte($vigencia, ['escalado_en' => '2026-10-13 10:00'], 'por_proveedor');
    requerimientoDelReporte($vigencia, ['escalado_en' => '2026-10-02 10:00'], 'anulado');
    // Fuera del período.
    requerimientoDelReporte($vigencia, ['escalado_en' => '2026-09-20 10:00', ...respuestaDelProveedor('atendido', '2026-09-21 09:00', '2026-09-25')]);

    requerimientoDelReporte(test()->servicio, respuestaDelProveedor('sin_arreglo', '2026-10-06 09:00', '2026-10-08', '2026-10-06 10:00'));
}

test('cuenta los días del proveedor desde el requerimiento, o la recepción si no se imprimió, en calendario y en hábiles', function () {
    requerimientosDeOctubre();

    $filas = collect(reporteDeContratos($this->jefe)->assertOk()->json('datos.requerimientos'))->keyBy('numero');

    expect($filas['RP-2026-0001'])->toMatchArray([
        'situacion' => 'atendido', 'situacion_etiqueta' => 'Atendido', 'dias_desde' => 'requerimiento', 'dias' => 6, 'dias_habiles' => 3,
        'folio' => 'TIC-2026-00901', 'equipo' => '001774 · Computador OPTIPLEX 7480', 'contrato' => 'SIE-GADPE-018-2026', 'en_curso' => false,
        'atendido_en' => '2026-10-12', 'tecnico_proveedor' => 'Jorge Preciado',
    ])
        ->and($filas['RP-2026-0002'])->toMatchArray(['situacion' => 'no_cubierto', 'dias_desde' => 'recepcion', 'dias' => 4, 'dias_habiles' => 1])
        ->and($filas['RP-2026-0003'])->toMatchArray(['situacion' => 'reemplazado', 'dias_desde' => 'recepcion', 'dias' => 1, 'dias_habiles' => 1])
        ->and($filas['RP-2026-0004'])->toMatchArray(['situacion' => 'con_proveedor', 'situacion_etiqueta' => 'Con el proveedor', 'dias' => 2, 'dias_habiles' => 2, 'en_curso' => true])
        ->and($filas['RP-2026-0005'])->toMatchArray(['situacion' => 'devuelto', 'situacion_etiqueta' => 'Devuelto a TIC', 'dias' => null, 'dias_habiles' => null])
        ->and($filas['RP-2026-0006'])->toMatchArray(['situacion' => 'por_recibir', 'dias' => null])
        ->and($filas['RP-2026-0007'])->toMatchArray(['situacion' => 'anulado', 'situacion_etiqueta' => 'Ticket anulado', 'dias' => null])
        ->and($filas->has('RP-2026-0008'))->toBeFalse()
        ->and($filas->keys()->first())->toBe('RP-2026-0007');
});

test('resume cada contrato: resueltos, no cubiertos, devueltos, en curso y los días de los que el proveedor respondió', function () {
    requerimientosDeOctubre();

    $datos = reporteDeContratos($this->jefe)->assertOk()->json('datos');

    expect(collect($datos['contratos'])->pluck('proceso')->all())->toBe(['RE-GADPE-004-2026', 'SIE-GADPE-018-2026'])
        ->and($datos['contratos'][1])->toMatchArray([
            'tipo' => 'Subasta Inversa Electrónica', 'administrador' => 'Quiñónez Carlos', 'fecha_fin' => '2026-12-31',
            'requerimientos' => 7, 'resueltos' => 2, 'atendidos' => 1, 'reemplazados' => 1, 'no_cubiertos' => 1, 'sin_arreglo' => 0,
            'devueltos' => 1, 'anulados' => 1, 'en_curso' => 2,
            // 6, 4 y 1 días; 3, 1 y 1 hábiles. El que sigue con el proveedor no entra.
            'dias_promedio' => 3.7, 'dias_maximo' => 6, 'dias_habiles_promedio' => 1.7, 'dias_habiles_maximo' => 3,
        ])
        ->and($datos['totales'])->toMatchArray([
            'requerimientos' => 8, 'resueltos' => 2, 'sin_arreglo' => 1, 'dias_promedio' => 3.3, 'dias_habiles_promedio' => 1.8,
        ]);
});

test('el administrador ve solo los contratos que administra hoy; la mesa entera, todos', function () {
    requerimientosDeOctubre();

    $suyo = reporteDeContratos($this->administrador)->assertOk()->json('datos');
    expect(collect($suyo['contratos'])->pluck('proceso')->all())->toBe(['SIE-GADPE-018-2026'])
        ->and($suyo['totales']['requerimientos'])->toBe(7);
    reporteDeContratos($this->administrador, ['contrato_vigencia_id' => $this->servicio->id])->assertForbidden();

    $disponibles = fn (User $u) => collect($this->actingAs($u, 'sanctum')->getJson('/api/v1/tic/reportes/contratos/disponibles')->assertOk()->json('datos'))->pluck('proceso')->all();
    expect($disponibles($this->administrador))->toBe(['SIE-GADPE-018-2026'])
        ->and($disponibles($this->jefe))->toBe(['RE-GADPE-004-2026', 'SIE-GADPE-018-2026'])
        // Un técnico que no administra ninguno no tiene reporte.
        ->and($disponibles($this->otroTecnico))->toBe([]);
    reporteDeContratos($this->otroTecnico)->assertForbidden();
    reporteDeContratos($this->usuarioPaola)->assertForbidden();

    // Si el contrato cambia de administrador, el reporte pasa al nuevo.
    $this->vigencia->update(['administrador_id' => $this->marta->id]);
    reporteDeContratos($this->administrador)->assertForbidden();
});

test('un contrato sin requerimientos en el período sale con sus cifras en cero', function () {
    $datos = reporteDeContratos($this->jefe, ['contrato_vigencia_id' => $this->servicio->id])->assertOk()->json('datos');

    expect($datos['contrato_id'])->toBe($this->servicio->id)
        ->and($datos['contratos'])->toHaveCount(1)
        ->and($datos['contratos'][0])->toMatchArray(['proceso' => 'RE-GADPE-004-2026', 'tipo' => 'Régimen Especial', 'requerimientos' => 0, 'dias_promedio' => null])
        ->and($datos['requerimientos'])->toBe([]);
});

test('se descarga en Excel y en PDF, con el contrato en el nombre del archivo', function () {
    requerimientosDeOctubre();

    $pdf = reporteDeContratos($this->administrador, ['contrato_vigencia_id' => $this->vigencia->id, 'formato' => 'pdf'])->assertOk();
    expect($pdf->headers->get('content-type'))->toBe('application/pdf')
        ->and(substr($pdf->getContent(), 0, 4))->toBe('%PDF');
    reporteDeContratos($this->jefe, ['formato' => 'pdf'])->assertOk();

    $html = view('pdf.tic.contratos', [
        'reporte' => app(\App\Services\Tic\Reportes\ReporteContratosService::class)
            ->generar(Carbon::parse('2026-10-01'), Carbon::parse('2026-10-14')->endOfDay(), null, $this->jefe),
        'titulo' => 'Requerimientos al proveedor por contrato', 'subtitulo' => '', 'logo' => '',
    ])->render();
    expect($html)->toContain('<h1>Requerimientos al proveedor por contrato</h1>')
        ->toContain('RP-2026-0001')->toContain('Por contrato')->toContain('2 *');

    Excel::fake();
    reporteDeContratos($this->administrador, ['contrato_vigencia_id' => $this->vigencia->id, 'formato' => 'excel'])->assertOk();
    Excel::assertDownloaded('requerimientos-al-proveedor-sie-gadpe-018-2026-2026-10-01-a-2026-10-14.xlsx', function ($libro) {
        $requerimientos = $libro->sheets()[1]->array();

        return count($libro->sheets()) === 2
            && $libro->sheets()[0]->array()[0][0] === 'SIE-GADPE-018-2026'
            && count($requerimientos) === 7
            && $requerimientos[0][0] === 'RP-2026-0007'
            && in_array('2 (en curso)', array_column($requerimientos, 12), true);
    });
});

test('los días hábiles de un plazo se cuentan después del inicio, sin fines de semana ni feriados', function () {
    $calendario = app(CalendarioHabil::class);

    expect($calendario->diasEntre(Carbon::parse('2026-10-05'), Carbon::parse('2026-10-07')))->toBe(2)
        // Del jueves 8 al lunes 12: el viernes es feriado y el fin de semana no cuenta.
        ->and($calendario->diasEntre(Carbon::parse('2026-10-08 15:00'), Carbon::parse('2026-10-12')))->toBe(1)
        ->and($calendario->diasEntre(Carbon::parse('2026-10-12'), Carbon::parse('2026-10-12 17:00')))->toBe(0)
        ->and($calendario->diasEntre(Carbon::parse('2026-10-12'), Carbon::parse('2026-10-05')))->toBe(0);
});
