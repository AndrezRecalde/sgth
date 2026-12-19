<?php

use App\Enums\EstadoTicket;
use App\Enums\RegimenLaboral;
use App\Models\Expediente\Servidor;
use App\Models\Helpdesk\Sla;
use App\Models\Helpdesk\Ticket;
use App\Models\InventarioTi\BienInformatico;
use App\Models\InventarioTi\Constatacion;
use App\Models\InventarioTi\ConstatacionItem;
use App\Models\InventarioTi\MantenimientoBien;
use App\Models\InventarioTi\Marca;
use App\Models\InventarioTi\OrigenBien;
use App\Models\InventarioTi\PrestamoEquipo;
use App\Models\InventarioTi\PrestamoItem;
use App\Models\InventarioTi\TipoBien;
use App\Models\User;
use Database\Seeders\RolPermisoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

/*
| El Historial de la ficha del equipo (D15, 2026-12-19;
| docs/diseno-mantenimientos-y-proveedor-tic.md §3A): sus tickets, el resumen
| del último año, sus préstamos y la última constatación en que se encontró.
| Con los roles reales del seeder.
*/

uses(Tests\TestCase::class, RefreshDatabase::class);

function usuarioDelHistorialDelEquipo(string $rol): User
{
    $usuario = User::factory()->create(['primer_login' => false]);
    $usuario->assignRole($rol);

    return $usuario;
}

function ticketDelEquipo(BienInformatico $bien, array $datos = []): Ticket
{
    static $n = 0;
    $n++;

    return Ticket::create([
        'codigo_ticket'       => sprintf('TIC-2026-%05d', $n),
        'sla_id'              => Sla::firstOrCreate(['prioridad' => 'media'], ['tiempo_resolucion_horas' => 24, 'tiempo_respuesta_horas' => 2])->id,
        'solicitante_id'      => test()->solicitante->id,
        'tipo_ticket'         => Ticket::ATENCION,
        'estado'              => EstadoTicket::ABIERTO->value,
        'asunto'              => "Ticket {$n}",
        'descripcion'         => 'Prueba del historial del equipo',
        'bien_informatico_id' => $bien->id,
        ...$datos,
    ]);
}

function historialDelEquipo(User $quien, BienInformatico $bien): \Illuminate\Testing\TestResponse
{
    return test()->actingAs($quien, 'sanctum')->getJson("/api/v1/inventario/bienes/{$bien->id}/historial")->assertOk();
}

beforeEach(function () {
    foreach ([Servidor::class, Sla::class, Ticket::class, BienInformatico::class, TipoBien::class, Marca::class, OrigenBien::class, MantenimientoBien::class,
        PrestamoEquipo::class, PrestamoItem::class, Constatacion::class, ConstatacionItem::class] as $modelo) {
        $modelo::unguard();
    }
    $this->seed(RolPermisoSeeder::class);

    $this->solicitante = Servidor::create([
        'cedula' => '0803333333', 'nombre' => 'Paola', 'apellido' => 'Benavides',
        'regimen_laboral' => RegimenLaboral::LOSEP, 'estado' => true,
    ]);
    $this->jefe = usuarioDelHistorialDelEquipo('jefe-tic');
    $this->tecnico = usuarioDelHistorialDelEquipo('tecnico-dtic');
    $this->otroTecnico = usuarioDelHistorialDelEquipo('tecnico-dtic');
    $this->auditor = usuarioDelHistorialDelEquipo('auditor');

    $tipo = TipoBien::create(['nombre' => 'Laptop', 'anios_vida_util' => 5]);
    $marca = Marca::create(['nombre' => 'Lenovo']);
    $origen = OrigenBien::create(['tipo_origen' => 'compra', 'identificador_documento' => 'OC-2024-001', 'entidad_origen' => 'GADPE', 'fecha_adquisicion' => now()->subYears(2)]);
    $equipo = fn (string $codigo, bool $prestable = false) => BienInformatico::create([
        'codigo_qr' => "{$codigo}-QR", 'codigo_institucional' => $codigo, 'tipo_bien_id' => $tipo->id,
        'marca_id' => $marca->id, 'origen_bien_id' => $origen->id,
        'estado_operativo' => 'disponible', 'condicion_fisica' => 'bueno', 'prestable' => $prestable,
    ]);
    $this->bien = $equipo('GADPE-100');
    $this->otroBien = $equipo('GADPE-200');
    $this->prestable = $equipo('GADPE-300', true);
});

test('la_ficha_trae_todos_los_tickets_del_equipo_del_mas_reciente_al_mas_antiguo', function () {
    $viejo = ticketDelEquipo($this->bien, ['created_at' => now()->subMonths(3)]);
    $resuelto = ticketDelEquipo($this->bien, [
        'estado' => EstadoTicket::RESUELTO->value, 'tecnico_id' => $this->tecnico->id,
        'tipo_soporte' => 'correctivo', 'created_at' => now()->subWeek(),
    ]);
    MantenimientoBien::create([
        'bien_informatico_id' => $this->bien->id, 'ticket_id' => $resuelto->id, 'tipo_mantenimiento' => 'correctivo',
        'fecha_mantenimiento' => now()->subWeek()->toDateString(), 'tecnico_id' => $this->tecnico->id,
        'descripcion' => 'Cambio de la fuente de poder', 'costo' => 0,
    ]);
    $anulado = ticketDelEquipo($this->bien, ['estado' => EstadoTicket::ANULADO->value, 'created_at' => now()->subDay()]);
    ticketDelEquipo($this->otroBien);

    $tickets = historialDelEquipo($this->jefe, $this->bien)->json('datos.tickets');

    expect(collect($tickets)->pluck('id')->all())->toBe([$anulado->id, $resuelto->id, $viejo->id])
        ->and($tickets[1])->toMatchArray([
            'codigo_ticket' => $resuelto->codigo_ticket,
            'estado' => 'resuelto', 'estado_etiqueta' => EstadoTicket::RESUELTO->etiqueta(),
            'tipo_soporte' => 'correctivo', 'tipo_soporte_etiqueta' => 'Mantenimiento correctivo',
            'dejo_mantenimiento' => true, 'actividad_relevante' => false, 'puede_abrir' => true,
        ])
        ->and($tickets[1]['tecnico'])->not->toBeNull()
        ->and($tickets[2]['dejo_mantenimiento'])->toBeFalse()
        ->and($tickets[2]['tipo_soporte'])->toBeNull();
});

test('un_mantenimiento_anulado_no_cuenta_como_que_el_ticket_lo_dejo', function () {
    $t = ticketDelEquipo($this->bien, ['estado' => EstadoTicket::RESUELTO->value, 'tipo_soporte' => 'preventivo']);
    MantenimientoBien::create([
        'bien_informatico_id' => $this->bien->id, 'ticket_id' => $t->id, 'tipo_mantenimiento' => 'preventivo',
        'fecha_mantenimiento' => now()->toDateString(), 'descripcion' => 'Limpieza', 'costo' => 0,
        'anulado_en' => now(), 'motivo_anulacion' => 'Era de otro equipo',
    ]);

    expect(historialDelEquipo($this->jefe, $this->bien)->json('datos.tickets.0.dejo_mantenimiento'))->toBeFalse();
});

test('las_actividades_relevantes_del_equipo_tambien_salen_marcadas', function () {
    // Sin SLA y con la fecha del pedido: los CHECK de las actividades relevantes.
    ticketDelEquipo($this->bien, [
        'tipo_ticket' => Ticket::ACTIVIDAD_RELEVANTE, 'sla_id' => null, 'pedido_en' => now()->toDateString(), 'tecnico_id' => $this->tecnico->id,
    ]);

    expect(historialDelEquipo($this->jefe, $this->bien)->json('datos.tickets.0.actividad_relevante'))->toBeTrue();
});

test('el_folio_abre_el_ticket_solo_a_quien_lo_puede_ver_en_la_bandeja', function () {
    $suyo = ticketDelEquipo($this->bien, ['tecnico_id' => $this->tecnico->id]);
    $deOtro = ticketDelEquipo($this->bien, ['tecnico_id' => $this->otroTecnico->id]);

    $abre = fn (User $quien) => collect(historialDelEquipo($quien, $this->bien)->json('datos.tickets'))
        ->mapWithKeys(fn (array $t) => [$t['id'] => $t['puede_abrir']])->all();

    // Quien ve la ficha ve la lista entera; el enlace, según la bandeja.
    expect($abre($this->tecnico))->toBe([$deOtro->id => false, $suyo->id => true])
        ->and($abre($this->jefe))->toBe([$deOtro->id => true, $suyo->id => true])
        // El auditor consulta el inventario, pero no la mesa de ayuda.
        ->and($abre($this->auditor))->toBe([$deOtro->id => false, $suyo->id => false]);
});

test('el_resumen_cuenta_los_tickets_y_mantenimientos_de_los_ultimos_12_meses', function () {
    ticketDelEquipo($this->bien, ['created_at' => now()->subMonths(2)]);
    ticketDelEquipo($this->bien, ['created_at' => now()->subMonths(11)]);
    ticketDelEquipo($this->bien, ['created_at' => now()->subMonths(13)]);
    ticketDelEquipo($this->bien, ['estado' => EstadoTicket::ANULADO->value]);
    $mant = fn (int $meses, array $mas = []) => MantenimientoBien::create([
        'bien_informatico_id' => $this->bien->id, 'tipo_mantenimiento' => 'preventivo',
        'fecha_mantenimiento' => now()->subMonths($meses)->toDateString(), 'descripcion' => 'Limpieza', 'costo' => 0, ...$mas,
    ]);
    $mant(1);
    $mant(14);
    $mant(2, ['anulado_en' => now(), 'motivo_anulacion' => 'Duplicado']);
    // Los del Excel de TIC no tienen fecha: no caen en ningún año.
    MantenimientoBien::create(['bien_informatico_id' => $this->bien->id, 'tipo_mantenimiento' => 'correctivo', 'descripcion' => 'Del Excel', 'costo' => 0]);

    expect(historialDelEquipo($this->jefe, $this->bien)->json('datos.resumen'))->toBe(['tickets' => 2, 'mantenimientos' => 1]);
});

test('los_prestamos_salen_solo_a_quien_ve_los_prestamos_y_si_el_equipo_se_presta', function () {
    $prestamo = fn (string $folio, string $estado, int $diasAtras) => PrestamoItem::create([
        'prestamo_equipo_id' => PrestamoEquipo::create([
            'folio' => $folio, 'servidor_id' => $this->solicitante->id, 'estado' => $estado, 'motivo' => 'Presentación',
            'lugar_uso' => 'Sala de sesiones', 'inicio_previsto' => now()->subDays($diasAtras), 'fin_previsto' => now()->subDays($diasAtras)->addHours(4),
        ])->id,
        'bien_informatico_id' => $this->prestable->id,
        'inicio' => now()->subDays($diasAtras), 'fin' => now()->subDays($diasAtras)->addHours(4),
        'condicion_devolucion' => $estado === 'devuelto' ? 'regular' : null,
        'novedad' => $estado === 'devuelto' ? 'Volvió sin el cargador' : null,
    ]);
    $prestamo('PRE-2026-00001', 'devuelto', 20);
    $prestamo('PRE-2026-00002', 'devuelto', 5);
    $prestamo('PRE-2026-00003', 'cancelado', 3);
    $prestamo('PRE-2026-00004', 'rechazado', 2);

    $prestamos = historialDelEquipo($this->jefe, $this->prestable)->json('datos.prestamos');

    expect(collect($prestamos)->pluck('folio')->all())->toBe(['PRE-2026-00002', 'PRE-2026-00001'])
        ->and($prestamos[0])->toMatchArray([
            'servidor' => 'Benavides Paola', 'estado' => 'devuelto', 'estado_etiqueta' => 'Devuelto',
            'condicion_devolucion' => 'Regular', 'novedad' => 'Volvió sin el cargador',
        ])
        // El auditor consulta los préstamos; el técnico, desde el 2026-12-12, no.
        ->and(historialDelEquipo($this->auditor, $this->prestable)->json('datos.prestamos'))->toHaveCount(2)
        ->and(historialDelEquipo($this->tecnico, $this->prestable)->json('datos.prestamos'))->toBeNull()
        // Un equipo que no se presta ni se prestó no tiene la sección.
        ->and(historialDelEquipo($this->jefe, $this->bien)->json('datos.prestamos'))->toBeNull();

    // El que se presta y todavía no salió, sí: la lista vacía.
    PrestamoItem::query()->delete();
    expect(historialDelEquipo($this->jefe, $this->prestable)->json('datos.prestamos'))->toBe([]);
});

test('la_constatacion_es_la_ultima_en_que_se_encontro_y_avisa_si_despues_no_aparecio', function () {
    $ubicacion = DB::table('ubicaciones')->insertGetId(['sede' => 'Edificio principal', 'piso' => '2', 'created_at' => now(), 'updated_at' => now()]);
    $constatacion = fn (string $nombre, int $diasAtras) => Constatacion::create([
        'nombre' => $nombre, 'ubicacion_id' => $ubicacion, 'estado' => Constatacion::CERRADA,
        'iniciada_por' => $this->jefe->id, 'cerrada_por' => $this->jefe->id, 'cerrada_en' => now()->subDays($diasAtras),
    ]);
    $item = fn (Constatacion $c, string $resultado, ?int $diasAtras) => ConstatacionItem::create([
        'constatacion_id' => $c->id, 'bien_informatico_id' => $this->bien->id, 'resultado' => $resultado,
        'escaneado_en' => $diasAtras === null ? null : now()->subDays($diasAtras),
    ]);

    expect(historialDelEquipo($this->jefe, $this->bien)->json('datos.constatacion'))
        ->toBe(['encontrado' => null, 'no_encontrado_despues' => null]);

    $item($constatacion('Piso 2, enero', 300), 'en_su_lugar', 301);
    $junio = $constatacion('Piso 2, junio', 180);
    $item($junio, 'otra_ubicacion', 181);

    expect(historialDelEquipo($this->jefe, $this->bien)->json('datos.constatacion'))
        ->toMatchArray(['no_encontrado_despues' => null])
        ->and(historialDelEquipo($this->jefe, $this->bien)->json('datos.constatacion.encontrado'))->toMatchArray([
            'id' => $junio->id, 'nombre' => 'Piso 2, junio', 'resultado' => 'otra_ubicacion',
            'resultado_etiqueta' => 'Registrado en otra ubicación', 'en_curso' => false,
        ]);

    // El no encontrado no tiene hora de escaneo: cuenta la del cierre.
    $diciembre = $constatacion('Piso 2, diciembre', 10);
    $item($diciembre, 'no_encontrado', null);

    $datos = historialDelEquipo($this->jefe, $this->bien)->json('datos.constatacion');
    expect($datos['encontrado']['id'])->toBe($junio->id)
        ->and($datos['no_encontrado_despues'])->toMatchArray(['id' => $diciembre->id, 'resultado' => 'no_encontrado']);
});

test('un_no_encontrado_anterior_al_ultimo_hallazgo_ya_no_se_avisa', function () {
    $ubicacion = DB::table('ubicaciones')->insertGetId(['sede' => 'Edificio principal', 'created_at' => now(), 'updated_at' => now()]);
    $marzo = Constatacion::create(['nombre' => 'Marzo', 'ubicacion_id' => $ubicacion, 'estado' => Constatacion::CERRADA,
        'iniciada_por' => $this->jefe->id, 'cerrada_en' => now()->subDays(200)]);
    $hoy = Constatacion::create(['nombre' => 'En curso', 'ubicacion_id' => $ubicacion, 'estado' => Constatacion::EN_CURSO,
        'iniciada_por' => $this->jefe->id]);
    ConstatacionItem::create(['constatacion_id' => $marzo->id, 'bien_informatico_id' => $this->bien->id, 'resultado' => 'no_encontrado']);
    ConstatacionItem::create(['constatacion_id' => $hoy->id, 'bien_informatico_id' => $this->bien->id, 'resultado' => 'en_su_lugar', 'escaneado_en' => now()]);

    $datos = historialDelEquipo($this->jefe, $this->bien)->json('datos.constatacion');

    expect($datos['encontrado'])->toMatchArray(['id' => $hoy->id, 'en_curso' => true])
        ->and($datos['no_encontrado_despues'])->toBeNull();
});
