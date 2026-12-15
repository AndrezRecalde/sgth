<?php

use App\Enums\EstadoBien;
use App\Models\InventarioTi\BienInformatico;
use App\Models\InventarioTi\ContratoVigencia;
use App\Models\InventarioTi\Marca;
use App\Models\InventarioTi\MantenimientoBien;
use App\Models\InventarioTi\TipoBien;
use App\Models\InventarioTi\Ubicacion;
use App\Models\User;
use Database\Seeders\RolPermisoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

/*
| Los mantenimientos de los equipos (docs/diseno-subsistema-tic.md, fase 1.5).
| El controlador respondía «Mantenimiento programado» sin guardar nada.
*/

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    BienInformatico::unguard();
    $this->seed(RolPermisoSeeder::class);

    $this->tecnico = User::factory()->create(['primer_login' => false, 'activo' => true]);
    $this->tecnico->assignRole('tecnico-dtic');
    // Lleva el control del inventario: desde el 2026-12-12 el rol no lo trae
    // y TI se lo da desde Usuarios.
    $this->tecnico->givePermissionTo('gestionar-inventario-ti');

    $this->contrato = ContratoVigencia::create(['proceso' => 'SIE-GADPE-018-2021', 'proveedor' => 'Proveedor S.A.']);
    $this->equipo = BienInformatico::create([
        'codigo_qr' => '1774-QR', 'codigo_institucional' => '001774',
        'tipo_bien_id' => TipoBien::create(['nombre' => 'Computador'])->id,
        'marca_id' => Marca::create(['nombre' => 'DELL'])->id,
        'contrato_vigencia_id' => $this->contrato->id,
        'estado_operativo' => 'en_mantenimiento', 'condicion_fisica' => 'regular',
    ]);

    $this->actingAs($this->tecnico, 'sanctum');
});

function mantenimientoDePrueba(array $datos = []): \Illuminate\Testing\TestResponse
{
    return test()->postJson('/api/v1/inventario/mantenimientos', array_merge([
        'bien_informatico_id' => test()->equipo->id,
        'tipo_mantenimiento'  => 'correctivo',
        'realizado_por'       => 'tic',
        'fecha_mantenimiento' => now()->toDateString(),
        'descripcion'         => 'Cambio de la fuente de poder.',
    ], $datos));
}

test('el mantenimiento de TIC queda con su tecnico y puede devolver el equipo al servicio', function () {
    $datos = mantenimientoDePrueba(['estado_equipo' => 'disponible', 'costo' => 35.5])
        ->assertCreated()->json('datos');

    expect($datos['tipo_etiqueta'])->toBe('Correctivo')
        ->and($datos['tecnico']['id'])->toBe($this->tecnico->id)
        ->and($datos['contrato_vigencia'])->toBeNull()
        ->and($datos['costo'])->toBe(35.5)
        ->and($datos['soporte_anterior'])->toBeNull()
        // Sin custodio, «vuelve al servicio» es «disponible».
        ->and($this->equipo->fresh()->estado_operativo)->toBe(EstadoBien::DISPONIBLE);
});

test('el del proveedor va ligado al contrato del equipo y sin tecnico de TIC', function () {
    $datos = mantenimientoDePrueba(['realizado_por' => 'proveedor', 'tipo_mantenimiento' => 'preventivo', 'tecnico_id' => $this->tecnico->id, 'estado_equipo' => 'en_garantia'])
        ->assertCreated()->json('datos');

    expect($datos['contrato_vigencia']['proceso'])->toBe('SIE-GADPE-018-2021')
        ->and($datos['tecnico'])->toBeNull()
        ->and($this->equipo->fresh()->estado_operativo)->toBe(EstadoBien::EN_GARANTIA);
});

test('la fecha es obligatoria y no futura, y un equipo de baja no recibe mantenimientos', function () {
    mantenimientoDePrueba(['fecha_mantenimiento' => null])->assertStatus(422)->assertJsonStructure(['errores' => ['fecha_mantenimiento']]);
    mantenimientoDePrueba(['fecha_mantenimiento' => now()->addDay()->toDateString()])->assertStatus(422);
    mantenimientoDePrueba(['estado_equipo' => 'dado_de_baja'])->assertStatus(422)->assertJsonStructure(['errores' => ['estado_equipo']]);

    $this->equipo->update(['estado_operativo' => EstadoBien::DADO_DE_BAJA]);
    mantenimientoDePrueba()->assertStatus(422);
});

test('el soporte del sistema anterior ya no se acepta (2026-12-12)', function () {
    mantenimientoDePrueba(['soporte_anterior' => '48700'])->assertStatus(422)
        ->assertJsonValidationErrors(['soporte_anterior' => 'El sistema anterior ya no se usa'], 'errores');
});

test('anular deja el mantenimiento en el historial pero fuera del listado', function () {
    $id = mantenimientoDePrueba()->assertCreated()->json('datos.id');

    $this->postJson("/api/v1/inventario/mantenimientos/{$id}/anular", ['motivo' => 'Se registró en el equipo equivocado.'])
        ->assertOk()->assertJsonPath('datos.anulado', true);
    $this->postJson("/api/v1/inventario/mantenimientos/{$id}/anular", ['motivo' => 'Otra vez la misma anulación.'])->assertStatus(422);

    expect($this->getJson('/api/v1/inventario/mantenimientos')->json('meta.total'))->toBe(0)
        ->and($this->getJson('/api/v1/inventario/mantenimientos?incluir_anulados=1')->json('meta.total'))->toBe(1)
        ->and($this->getJson("/api/v1/inventario/bienes/{$this->equipo->id}/historial")->json('datos.mantenimientos.0.motivo_anulacion'))
        ->toBe('Se registró en el equipo equivocado.')
        ->and(MantenimientoBien::withTrashed()->count())->toBe(1);
});

test('el listado filtra por tipo y por quien lo hizo y deja los sin fecha al final', function () {
    mantenimientoDePrueba(['tipo_mantenimiento' => 'preventivo', 'fecha_mantenimiento' => now()->subMonth()->toDateString()])->assertCreated();
    mantenimientoDePrueba(['realizado_por' => 'proveedor'])->assertCreated();
    MantenimientoBien::create([
        'bien_informatico_id' => $this->equipo->id, 'tipo_mantenimiento' => 'repotenciacion',
        'fecha_mantenimiento' => null, 'descripcion' => 'Cambio del disco a SSD. Del Excel de TIC.', 'soporte_anterior' => '45496',
    ]);

    expect(array_column($this->getJson('/api/v1/inventario/mantenimientos')->json('datos'), 'tipo_mantenimiento'))
        ->toBe(['correctivo', 'preventivo', 'repotenciacion'])
        ->and($this->getJson('/api/v1/inventario/mantenimientos?realizado_por=proveedor')->json('meta.total'))->toBe(1)
        ->and($this->getJson('/api/v1/inventario/mantenimientos?search=45496')->json('meta.total'))->toBe(1);
});

// ── El técnico sin el control del inventario (2026-12-14) ────────────────

function tecnicoDeCampo(string $rol = 'tecnico-dtic'): User
{
    $u = User::factory()->create(['primer_login' => false, 'activo' => true]);
    $u->assignRole($rol);

    return $u;
}

test('el tecnico registra su mantenimiento suelto, a su nombre y de este mes; el jefe, el de cualquiera', function () {
    $campo = tecnicoDeCampo();
    $otro = tecnicoDeCampo();
    $mesPasado = now()->startOfMonth()->subDay()->toDateString();
    $this->actingAs($campo, 'sanctum');

    $datos = mantenimientoDePrueba()->assertCreated()->json('datos');
    expect($datos['tecnico']['id'])->toBe($campo->id)
        ->and($datos['puede_anular'])->toBeTrue();

    mantenimientoDePrueba(['tecnico_id' => $otro->id])->assertStatus(422)
        ->assertJsonValidationErrors(['tecnico_id' => 'Usted registra solo sus mantenimientos'], 'errores');
    mantenimientoDePrueba(['tecnico_id' => $campo->id])->assertCreated();
    mantenimientoDePrueba(['fecha_mantenimiento' => $mesPasado])->assertStatus(422)
        ->assertJsonValidationErrors(['fecha_mantenimiento' => 'La fecha debe ser de este mes'], 'errores');
    // Lo que hizo el proveedor también, contra el contrato del equipo y sin técnico.
    $proveedor = mantenimientoDePrueba(['realizado_por' => 'proveedor'])->assertCreated()->json('datos');
    expect($proveedor['contrato_vigencia']['proceso'])->toBe('SIE-GADPE-018-2021')
        ->and($proveedor['tecnico'])->toBeNull();

    foreach (['jefe-tic', 'coordinador-mesa-ayuda'] as $rol) {
        $this->actingAs(tecnicoDeCampo($rol), 'sanctum');
        expect(mantenimientoDePrueba(['tecnico_id' => $otro->id, 'fecha_mantenimiento' => $mesPasado])->assertCreated()->json('datos.tecnico.id'))
            ->toBe($otro->id);
    }
});

test('el tecnico anula solo los sueltos que registro el; el jefe y el coordinador, cualquiera', function () {
    $campo = tecnicoDeCampo();
    $this->actingAs($campo, 'sanctum');
    $suyo = mantenimientoDePrueba()->assertCreated()->json('datos.id');

    // A su nombre, pero no suyos para anular: uno que registró otro, uno de un
    // ticket y uno de una campaña de preventivo.
    $base = [
        'bien_informatico_id' => $this->equipo->id, 'tipo_mantenimiento' => 'correctivo', 'realizado_por' => 'tic',
        'fecha_mantenimiento' => now()->toDateString(), 'tecnico_id' => $campo->id, 'descripcion' => 'Limpieza interna.',
    ];
    $solicitante = \App\Models\Expediente\Servidor::create([
        'cedula' => '0807777772', 'nombre' => 'Rosa', 'apellido' => 'Cortez', 'regimen_laboral' => \App\Enums\RegimenLaboral::LOSEP, 'estado' => true,
    ]);
    $ticket = DB::table('tickets')->insertGetId([
        'codigo_ticket' => 'TIC-2026-00960', 'solicitante_id' => $solicitante->id, 'tipo_ticket' => 'incidente',
        'asunto' => 'No enciende', 'descripcion' => 'No enciende.', 'estado' => 'cerrado', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $delControl = MantenimientoBien::create([...$base, 'created_by' => $this->tecnico->id])->id;
    $deTicket = MantenimientoBien::create([...$base, 'created_by' => $campo->id, 'ticket_id' => $ticket])->id;
    $deCampania = MantenimientoBien::create([...$base, 'created_by' => $campo->id])->id;
    $campania = DB::table('campanias_mantenimiento')->insertGetId([
        'nombre' => 'Piso 2, diciembre', 'descripcion' => 'Limpieza interna', 'ubicacion_id' => Ubicacion::value('id'),
        'fecha_inicio' => now()->startOfMonth()->toDateString(), 'fecha_fin' => now()->endOfMonth()->toDateString(), 'created_by' => $this->tecnico->id,
    ]);
    DB::table('campania_equipos')->insert([
        'campania_id' => $campania, 'bien_informatico_id' => $this->equipo->id, 'estado' => 'hecho', 'mantenimiento_bien_id' => $deCampania,
    ]);

    $puede = collect($this->getJson('/api/v1/inventario/mantenimientos')->assertOk()->json('datos'))->pluck('puede_anular', 'id');
    expect($puede[$suyo])->toBeTrue()
        ->and($puede[$delControl])->toBeFalse()
        ->and($puede[$deTicket])->toBeFalse()
        ->and($puede[$deCampania])->toBeFalse();
    $historial = collect($this->getJson("/api/v1/inventario/bienes/{$this->equipo->id}/historial")->json('datos.mantenimientos'));
    expect($historial->firstWhere('id', $deCampania))->toMatchArray(['de_campania' => true, 'puede_anular' => false]);

    foreach ([$delControl, $deTicket, $deCampania] as $id) {
        $this->postJson("/api/v1/inventario/mantenimientos/{$id}/anular", ['motivo' => 'No era el equipo.'])
            ->assertForbidden()->assertJsonFragment(['mensaje' => 'Usted anula solo los mantenimientos sueltos que registró: el de otro, o el que salió de un ticket o de una campaña, lo anula el jefe de TIC o el coordinador.']);
    }
    $this->postJson("/api/v1/inventario/mantenimientos/{$suyo}/anular", ['motivo' => 'Lo registré dos veces.'])
        ->assertOk()->assertJsonPath('datos.puede_anular', false);

    foreach (['jefe-tic' => $delControl, 'coordinador-mesa-ayuda' => $deCampania] as $rol => $id) {
        $this->actingAs(tecnicoDeCampo($rol), 'sanctum')
            ->postJson("/api/v1/inventario/mantenimientos/{$id}/anular", ['motivo' => 'Se registró en el equipo equivocado.'])->assertOk();
    }
});

// ── El aviso del ticket reciente del equipo (2026-12-15) ─────────────────

/** Un ticket del equipo, resuelto hace `$diasAtras` días (o sin resolver). */
function ticketDelEquipo(int $bienId, string $estado = 'cerrado', ?int $diasAtras = 2, ?int $tecnicoId = null): int
{
    static $n = 970;
    $n++;
    $solicitante = \App\Models\Expediente\Servidor::firstOrCreate(['cedula' => '0807777773'], [
        'nombre' => 'Rosa', 'apellido' => 'Cortez', 'regimen_laboral' => \App\Enums\RegimenLaboral::LOSEP, 'estado' => true,
    ]);

    return DB::table('tickets')->insertGetId([
        'codigo_ticket' => "TIC-2026-00{$n}", 'solicitante_id' => $solicitante->id, 'tipo_ticket' => 'incidente',
        'asunto' => 'No enciende', 'descripcion' => 'No enciende.', 'estado' => $estado, 'bien_informatico_id' => $bienId,
        'tecnico_id' => $tecnicoId, 'resuelto_por' => $diasAtras === null ? null : $tecnicoId,
        'resuelto_en' => $diasAtras === null ? null : now()->subDays($diasAtras), 'solucion' => $diasAtras === null ? null : 'Se cambió la fuente.',
        'created_at' => now()->subDays(12), 'updated_at' => now(),
    ]);
}

test('el aviso trae el ticket del equipo resuelto en los ultimos 7 dias, con su mantenimiento si lo dejo', function () {
    $url = "/api/v1/inventario/mantenimientos/ticket-reciente?bien_informatico_id={$this->equipo->id}";
    expect($this->getJson($url)->assertOk()->json('datos'))->toBeNull();

    // Uno de hace más de 7 días y uno que sigue en curso no cuentan.
    ticketDelEquipo($this->equipo->id, 'cerrado', 9, $this->tecnico->id);
    ticketDelEquipo($this->equipo->id, 'en_proceso', null, $this->tecnico->id);
    expect($this->getJson($url)->json('datos'))->toBeNull();

    $ticket = ticketDelEquipo($this->equipo->id, 'resuelto', 2, $this->tecnico->id);
    $datos = $this->getJson($url)->json('datos');
    expect($datos)->toMatchArray([
        'id' => $ticket, 'resuelto_en' => now()->subDays(2)->toDateString(), 'equipo' => '001774', 'mantenimiento' => null, 'puede_ver' => true,
    ]);

    MantenimientoBien::create([
        'bien_informatico_id' => $this->equipo->id, 'ticket_id' => $ticket, 'tipo_mantenimiento' => 'correctivo', 'realizado_por' => 'tic',
        'fecha_mantenimiento' => now()->subDays(2)->toDateString(), 'tecnico_id' => $this->tecnico->id, 'descripcion' => 'Del ticket.',
    ]);
    expect($this->getJson($url)->json('datos.mantenimiento'))->toBe('Correctivo');

    // Otro técnico ve el aviso, pero no abre un ticket que no tiene asignado.
    $this->actingAs(tecnicoDeCampo(), 'sanctum');
    expect($this->getJson($url)->assertOk()->json('datos'))->toMatchArray(['id' => $ticket, 'puede_ver' => false]);

    // El auditor no registra mantenimientos: tampoco pide el aviso.
    $auditor = User::factory()->create(['primer_login' => false]);
    $auditor->assignRole('auditor');
    $this->actingAs($auditor, 'sanctum')->getJson($url)->assertForbidden();
});

test('el mantenimiento se liga al ticket que se resolvio sin uno, y no al que ya lo tiene ni al de otro equipo', function () {
    $sinMantenimiento = ticketDelEquipo($this->equipo->id);
    $this->actingAs(tecnicoDeCampo(), 'sanctum');

    $datos = mantenimientoDePrueba(['ticket_id' => $sinMantenimiento])->assertCreated()->json('datos');
    expect($datos['ticket_id'])->toBe($sinMantenimiento)
        // Ligado a un ticket ya no es suelto: lo anula el jefe o el coordinador.
        ->and($datos['puede_anular'])->toBeFalse();

    mantenimientoDePrueba(['ticket_id' => $sinMantenimiento])->assertStatus(422)
        ->assertJsonValidationErrors(['ticket_id' => 'ya dejó su mantenimiento'], 'errores');

    $otroEquipo = BienInformatico::create([
        'codigo_qr' => '1775-QR', 'codigo_institucional' => '001775', 'tipo_bien_id' => $this->equipo->tipo_bien_id,
        'marca_id' => $this->equipo->marca_id, 'estado_operativo' => 'en_uso', 'condicion_fisica' => 'bueno',
    ]);
    mantenimientoDePrueba(['ticket_id' => ticketDelEquipo($otroEquipo->id)])->assertStatus(422)
        ->assertJsonValidationErrors(['ticket_id' => 'Ese ticket no es de este equipo'], 'errores');
    mantenimientoDePrueba(['ticket_id' => ticketDelEquipo($this->equipo->id, 'cerrado', 9)])->assertStatus(422)
        ->assertJsonValidationErrors(['ticket_id' => 'resuelto en los últimos 7 días'], 'errores');
    mantenimientoDePrueba(['ticket_id' => ticketDelEquipo($this->equipo->id, 'en_proceso', null)])->assertStatus(422)
        ->assertJsonValidationErrors(['ticket_id' => 'resuelto en los últimos 7 días'], 'errores');

    expect(MantenimientoBien::where('ticket_id', $sinMantenimiento)->count())->toBe(1);
});

test('los tecnicos son quienes registran mantenimientos y el auditor solo consulta', function () {
    $servidor = User::factory()->create(['primer_login' => false, 'activo' => true]);
    $servidor->assignRole('servidor');

    $ids = array_column($this->getJson('/api/v1/inventario/mantenimientos/tecnicos')->assertOk()->json('datos'), 'id');
    expect($ids)->toContain($this->tecnico->id)->not->toContain($servidor->id);

    $auditor = User::factory()->create(['primer_login' => false]);
    $auditor->assignRole('auditor');
    $this->actingAs($auditor, 'sanctum');

    $this->getJson('/api/v1/inventario/mantenimientos')->assertOk();
    mantenimientoDePrueba()->assertForbidden();
});
