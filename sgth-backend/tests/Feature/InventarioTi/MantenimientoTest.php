<?php

use App\Contracts\InventarioTi\MantenimientoServiceInterface;
use App\Enums\EstadoBien;
use App\Exceptions\ReglaNegocioException;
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
|
| Desde el 2026-12-18 no hay registro suelto: cada mantenimiento sale de un
| ticket al resolverse o de una campaña (docs/diseno-mantenimientos-y-proveedor-tic.md,
| §3; MantenimientoPorTicketTest). Aquí se prueba el servicio que usan los dos,
| la consulta y la anulación.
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

/** Lo que registra el ticket al resolverse o la campaña: el servicio, como el técnico de turno. */
function mantenimientoDePrueba(array $datos = []): MantenimientoBien
{
    return app(MantenimientoServiceInterface::class)->registrar(array_merge([
        'bien_informatico_id' => test()->equipo->id,
        'tipo_mantenimiento'  => 'correctivo',
        'realizado_por'       => 'tic',
        'fecha_mantenimiento' => now()->toDateString(),
        'descripcion'         => 'Cambio de la fuente de poder.',
    ], $datos));
}

test('el mantenimiento de TIC queda con su tecnico y puede devolver el equipo al servicio', function () {
    $mantenimiento = mantenimientoDePrueba(['estado_equipo' => 'disponible', 'costo' => 35.5]);
    $datos = $this->getJson("/api/v1/inventario/mantenimientos/{$mantenimiento->id}")->assertOk()->json('datos');

    expect($datos['tipo_etiqueta'])->toBe('Correctivo')
        ->and($datos['tecnico']['id'])->toBe($this->tecnico->id)
        ->and($datos['contrato_vigencia'])->toBeNull()
        ->and($datos['costo'])->toBe(35.5)
        ->and($datos['soporte_anterior'])->toBeNull()
        // Sin custodio, «vuelve al servicio» es «disponible».
        ->and($this->equipo->fresh()->estado_operativo)->toBe(EstadoBien::DISPONIBLE);
});

test('el del proveedor va ligado al contrato del equipo y sin tecnico de TIC', function () {
    $mantenimiento = mantenimientoDePrueba(['realizado_por' => 'proveedor', 'tipo_mantenimiento' => 'preventivo', 'tecnico_id' => $this->tecnico->id, 'estado_equipo' => 'en_garantia']);
    $datos = $this->getJson("/api/v1/inventario/mantenimientos/{$mantenimiento->id}")->assertOk()->json('datos');

    expect($datos['contrato_vigencia']['proceso'])->toBe('SIE-GADPE-018-2021')
        ->and($datos['tecnico'])->toBeNull()
        ->and($this->equipo->fresh()->estado_operativo)->toBe(EstadoBien::EN_GARANTIA);
});

test('un equipo de baja no recibe mantenimientos', function () {
    $this->equipo->update(['estado_operativo' => EstadoBien::DADO_DE_BAJA]);

    expect(fn () => mantenimientoDePrueba())->toThrow(ReglaNegocioException::class, 'El equipo está dado de baja');
});

test('ya no se registra un mantenimiento suelto ni se pide el aviso del ticket reciente (2026-12-18)', function () {
    foreach (['jefe-tic', 'coordinador-mesa-ayuda', 'tecnico-dtic'] as $rol) {
        $this->actingAs(tecnicoDeCampo($rol), 'sanctum');
        $this->postJson('/api/v1/inventario/mantenimientos', [
            'bien_informatico_id' => $this->equipo->id, 'tipo_mantenimiento' => 'correctivo', 'realizado_por' => 'tic',
            'fecha_mantenimiento' => now()->toDateString(), 'descripcion' => 'Cambio de la fuente de poder.',
        ])->assertStatus(405);
        $this->getJson("/api/v1/inventario/mantenimientos/ticket-reciente?bien_informatico_id={$this->equipo->id}")->assertNotFound();
    }

    expect(MantenimientoBien::count())->toBe(0);
});

test('anular deja el mantenimiento en el historial pero fuera del listado', function () {
    $id = mantenimientoDePrueba()->id;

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
    mantenimientoDePrueba(['tipo_mantenimiento' => 'preventivo', 'fecha_mantenimiento' => now()->subMonth()->toDateString()]);
    mantenimientoDePrueba(['realizado_por' => 'proveedor']);
    MantenimientoBien::create([
        'bien_informatico_id' => $this->equipo->id, 'tipo_mantenimiento' => 'repotenciacion',
        'fecha_mantenimiento' => null, 'descripcion' => 'Cambio del disco a SSD. Del Excel de TIC.', 'soporte_anterior' => '45496',
    ]);

    expect(array_column($this->getJson('/api/v1/inventario/mantenimientos')->json('datos'), 'tipo_mantenimiento'))
        ->toBe(['correctivo', 'preventivo', 'repotenciacion'])
        ->and($this->getJson('/api/v1/inventario/mantenimientos?realizado_por=proveedor')->json('meta.total'))->toBe(1)
        ->and($this->getJson('/api/v1/inventario/mantenimientos?search=45496')->json('meta.total'))->toBe(1);
});

// ── Quién anula (2026-12-18) ─────────────────────────────────────────────

function tecnicoDeCampo(string $rol = 'tecnico-dtic'): User
{
    $u = User::factory()->create(['primer_login' => false, 'activo' => true]);
    $u->assignRole($rol);

    return $u;
}

test('el jefe y el coordinador anulan cualquiera; el técnico, ni el suelto que registró él', function () {
    $campo = tecnicoDeCampo();
    $base = [
        'bien_informatico_id' => $this->equipo->id, 'tipo_mantenimiento' => 'correctivo', 'realizado_por' => 'tic',
        'fecha_mantenimiento' => now()->toDateString(), 'tecnico_id' => $campo->id, 'descripcion' => 'Limpieza interna.',
    ];
    // Uno suelto de antes del 2026-12-18 que registró él, uno de un ticket y uno de una campaña.
    $suyo = MantenimientoBien::create([...$base, 'created_by' => $campo->id])->id;
    $solicitante = \App\Models\Expediente\Servidor::create([
        'cedula' => '0807777772', 'nombre' => 'Rosa', 'apellido' => 'Cortez', 'regimen_laboral' => \App\Enums\RegimenLaboral::LOSEP, 'estado' => true,
    ]);
    $ticket = DB::table('tickets')->insertGetId([
        'codigo_ticket' => 'TIC-2026-00960', 'solicitante_id' => $solicitante->id, 'tipo_ticket' => 'incidente',
        'asunto' => 'No enciende', 'descripcion' => 'No enciende.', 'estado' => 'cerrado', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $deTicket = MantenimientoBien::create([...$base, 'created_by' => $campo->id, 'ticket_id' => $ticket])->id;
    $deCampania = MantenimientoBien::create([...$base, 'created_by' => $campo->id])->id;
    $campania = DB::table('campanias_mantenimiento')->insertGetId([
        'nombre' => 'Piso 2, diciembre', 'descripcion' => 'Limpieza interna', 'ubicacion_id' => Ubicacion::value('id'),
        'fecha_inicio' => now()->startOfMonth()->toDateString(), 'fecha_fin' => now()->endOfMonth()->toDateString(), 'created_by' => $this->tecnico->id,
    ]);
    DB::table('campania_equipos')->insert([
        'campania_id' => $campania, 'bien_informatico_id' => $this->equipo->id, 'estado' => 'hecho', 'mantenimiento_bien_id' => $deCampania,
    ]);

    $this->actingAs($campo, 'sanctum');
    expect(collect($this->getJson('/api/v1/inventario/mantenimientos')->assertOk()->json('datos'))->pluck('puede_anular')->unique()->all())
        ->toBe([false]);
    $historial = collect($this->getJson("/api/v1/inventario/bienes/{$this->equipo->id}/historial")->json('datos.mantenimientos'));
    expect($historial->firstWhere('id', $deCampania))->toMatchArray(['de_campania' => true, 'puede_anular' => false]);
    foreach ([$suyo, $deTicket, $deCampania] as $id) {
        $this->postJson("/api/v1/inventario/mantenimientos/{$id}/anular", ['motivo' => 'No era el equipo.'])
            ->assertForbidden()->assertJsonFragment(['mensaje' => 'Un mantenimiento registrado por error lo anula el jefe de TIC o el coordinador de la mesa de ayuda.']);
    }

    foreach (['jefe-tic' => $suyo, 'coordinador-mesa-ayuda' => $deCampania] as $rol => $id) {
        $this->actingAs(tecnicoDeCampo($rol), 'sanctum')
            ->postJson("/api/v1/inventario/mantenimientos/{$id}/anular", ['motivo' => 'Se registró en el equipo equivocado.'])
            ->assertOk()->assertJsonPath('datos.puede_anular', false);
    }
});

test('los tecnicos son quienes registran mantenimientos y el auditor solo consulta', function () {
    $servidor = User::factory()->create(['primer_login' => false, 'activo' => true]);
    $servidor->assignRole('servidor');

    $ids = array_column($this->getJson('/api/v1/inventario/mantenimientos/tecnicos')->assertOk()->json('datos'), 'id');
    expect($ids)->toContain($this->tecnico->id)->not->toContain($servidor->id);

    $id = mantenimientoDePrueba()->id;
    $auditor = User::factory()->create(['primer_login' => false]);
    $auditor->assignRole('auditor');
    $this->actingAs($auditor, 'sanctum');

    $this->getJson('/api/v1/inventario/mantenimientos')->assertOk();
    $this->postJson("/api/v1/inventario/mantenimientos/{$id}/anular", ['motivo' => 'Se registró en el equipo equivocado.'])->assertForbidden();
});
