<?php

use App\Enums\RegimenLaboral;
use App\Models\Expediente\Servidor;
use App\Models\InventarioTi\AsignacionBien;
use App\Models\InventarioTi\BienInformatico;
use App\Models\InventarioTi\Marca;
use App\Models\InventarioTi\TipoBien;
use App\Models\User;
use Database\Seeders\RolPermisoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

/*
| «Mis bienes» del Portal (docs/diseno-bienes-olympo.md, 5.1): lo que Olympo
| tiene a nombre del servidor, cruzado con el inventario TIC del SGTH.
|
| El Olympo de prueba está en tests/Support/OlympoFixtures.php.
*/

uses(Tests\TestCase::class, RefreshDatabase::class);

/** Un equipo del inventario TIC, con su custodia. */
function equipoTicEnMisBienes(string $codigo, Servidor $custodio, ?Servidor $usuario = null, string $estado = AsignacionBien::ESTADO_ACTIVA): AsignacionBien
{
    $bien = BienInformatico::create([
        'codigo_qr' => "{$codigo}-QR", 'codigo_institucional' => $codigo,
        'tipo_bien_id' => test()->tipoTic, 'marca_id' => test()->marcaTic,
        'modelo' => 'ProDesk 400', 'numero_serie' => "SN-{$codigo}",
        'estado_operativo' => 'en_uso', 'condicion_fisica' => 'bueno',
    ]);

    return AsignacionBien::create([
        'bien_informatico_id' => $bien->id, 'servidor_id' => $custodio->id, 'usuario_servidor_id' => $usuario?->id,
        'fecha_asignacion' => '2026-01-05', 'estado' => $estado, 'motivo' => AsignacionBien::MOTIVO_ENTREGA,
    ]);
}

beforeEach(function () {
    BienInformatico::unguard();
    AsignacionBien::unguard();
    $this->seed(RolPermisoSeeder::class);

    crearOlympoDePrueba();
    $olympo = olympoDePrueba();
    $this->anaEnOlympo = $olympo->table('hr_employee')->insertGetId(['name' => 'CORTEZ VALENCIA ANA LUCIA', 'identification_id' => '0801111111']);
    $this->luisEnOlympo = $olympo->table('hr_employee')->insertGetId(['name' => 'PEREZ QUIÑONEZ LUIS', 'identification_id' => '0802222222']);

    $servidor = fn (string $cedula, string $nombre, string $apellido) => Servidor::create([
        'cedula' => $cedula, 'nombre' => $nombre, 'apellido' => $apellido,
        'regimen_laboral' => RegimenLaboral::LOSEP, 'estado' => true,
    ]);
    $this->ana = $servidor('0801111111', 'Ana', 'Cortez');
    $this->luis = $servidor('0802222222', 'Luis', 'Perez');
    $this->usuario = usuarioDelPortalOlympo($this->ana);

    $this->tipoTic = TipoBien::create(['nombre' => 'Computador'])->id;
    $this->marcaTic = Marca::create(['nombre' => 'HP'])->id;
});

afterEach(function () {
    borrarOlympoDePrueba();
});

function misBienes(?User $usuario = null): \Illuminate\Testing\TestResponse
{
    return test()->actingAs($usuario ?? test()->usuario, 'sanctum')->getJson('/api/v1/autoservicio/mis-bienes');
}

// ── Lo que Olympo tiene a su nombre ─────────────────────────────────────────

test('muestra los bienes que Olympo tiene a su nombre, por código y desde cuándo', function () {
    $computador = bienOlympoDePrueba([
        'codigo' => '006679', 'nombre' => 'COMPUTADOR TODO EN UNO', 'categoria' => 'EQUIPOS INFORMÁTICOS',
        'ubicacion' => 'GESTION TIC', 'compra' => '2026-04-10', 'valor' => 1578, 'custodio' => $this->anaEnOlympo,
    ]);
    // Antes lo tuvo Luis, y hay un traspaso a ella todavía en borrador: cuenta
    // el último aprobado que la tiene como destino.
    traspasoOlympoDePrueba($computador, $this->luisEnOlympo, '2025-01-10', 'Memo 1');
    traspasoOlympoDePrueba($computador, $this->anaEnOlympo, '2026-04-13', 'No.0595-GADPE-HAP-GAD-2026');
    traspasoOlympoDePrueba($computador, $this->anaEnOlympo, '2026-05-01', 'Borrador', 'draft');

    // El nombre en varias líneas: la primera es el nombre. Llegó sin traspaso.
    $silla = bienOlympoDePrueba([
        'codigo' => '000397', 'codigo_anterior' => '003-01-022-03636', 'nombre' => "SILLA PLASTICA\nMEDIDAS: FONDO 40CM\n\n",
        'valor' => 71.27, 'custodio' => $this->anaEnOlympo,
    ]);

    // Ni lo de otra persona ni lo dado de baja.
    bienOlympoDePrueba(['codigo' => '000500', 'custodio' => $this->luisEnOlympo]);
    bienOlympoDePrueba(['codigo' => '000600', 'custodio' => $this->anaEnOlympo, 'vigente' => false]);

    $respuesta = misBienes()->assertOk()
        ->assertJsonPath('mensaje', 'Sus bienes.')
        ->assertJsonPath('datos.olympo_disponible', true)
        ->assertJsonPath('datos.equipos_tic', []);

    expect($respuesta->json('datos.a_su_cargo'))->toBe([
        [
            'id' => $silla, 'codigo' => '000397', 'codigo_anterior' => '003-01-022-03636',
            'nombre' => 'SILLA PLASTICA', 'descripcion' => 'MEDIDAS: FONDO 40CM',
            'categoria' => 'MOBILIARIOS', 'ubicacion' => 'BODEGA',
            'fecha_compra' => '2024-03-01', 'valor_compra' => '71.27',
            'desde' => null, 'documento_desde' => null,
            'bien_informatico_id' => null, 'asignacion_tic_id' => null,
        ],
        [
            'id' => $computador, 'codigo' => '006679', 'codigo_anterior' => null,
            'nombre' => 'COMPUTADOR TODO EN UNO', 'descripcion' => null,
            'categoria' => 'EQUIPOS INFORMÁTICOS', 'ubicacion' => 'GESTION TIC',
            'fecha_compra' => '2026-04-10', 'valor_compra' => '1578.00',
            'desde' => '2026-04-13', 'documento_desde' => 'No.0595-GADPE-HAP-GAD-2026',
            'bien_informatico_id' => null, 'asignacion_tic_id' => null,
        ],
    ]);
});

// ── El cruce con el inventario TIC ──────────────────────────────────────────

test('cruza con el inventario TIC aunque los ceros del código no coincidan', function () {
    bienOlympoDePrueba(['codigo' => '001774', 'custodio' => $this->anaEnOlympo]);
    bienOlympoDePrueba(['codigo' => '002000', 'custodio' => $this->anaEnOlympo]);

    // En TIC es su custodia: trae el equipo y el acta.
    $suyo = equipoTicEnMisBienes('1774', $this->ana);
    // En TIC lo tiene Luis y ella lo usa: el equipo sí, el acta no, porque
    // no la firmó.
    $loUsa = equipoTicEnMisBienes('2000', $this->luis, $this->ana);

    $respuesta = misBienes()->assertOk()->assertJsonPath('datos.equipos_tic', []);

    expect($respuesta->json('datos.a_su_cargo.0'))
        ->toMatchArray(['codigo' => '001774', 'bien_informatico_id' => $suyo->bien_informatico_id, 'asignacion_tic_id' => $suyo->id])
        ->and($respuesta->json('datos.a_su_cargo.1'))
        ->toMatchArray(['codigo' => '002000', 'bien_informatico_id' => $loUsa->bien_informatico_id, 'asignacion_tic_id' => null]);
});

test('lo que no cruza va a los equipos de TIC, con la nota si TIC se lo asignó sin respaldo en Olympo', function () {
    bienOlympoDePrueba(['codigo' => '000397', 'custodio' => $this->anaEnOlympo]);

    $sinRespaldo = equipoTicEnMisBienes('3001', $this->ana);
    $loUsa = equipoTicEnMisBienes('3002', $this->luis, $this->ana);
    // Ni lo devuelto ni lo de otra persona.
    equipoTicEnMisBienes('3003', $this->ana, estado: AsignacionBien::ESTADO_DEVUELTA);
    equipoTicEnMisBienes('3004', $this->luis);

    $equipos = collect(misBienes()->assertOk()->json('datos.equipos_tic'))->keyBy('codigo');

    expect($equipos->pluck('codigo')->sort()->values()->all())->toBe(['3001', '3002'])
        ->and($equipos['3001'])->toBe([
            'asignacion_id' => $sinRespaldo->id, 'bien_informatico_id' => $sinRespaldo->bien_informatico_id,
            'codigo' => '3001', 'tipo' => 'Computador', 'marca' => 'HP', 'modelo' => 'ProDesk 400',
            'serie' => 'SN-3001', 'es_custodio' => true, 'sin_respaldo_en_olympo' => true,
        ])
        ->and($equipos['3002'])->toMatchArray([
            'asignacion_id' => $loUsa->id, 'es_custodio' => false, 'sin_respaldo_en_olympo' => false,
        ]);
});

// ── Cuando no hay nada que mostrar ──────────────────────────────────────────

test('si Olympo no responde, sigue mostrando los equipos de TIC y lo dice', function () {
    bienOlympoDePrueba(['codigo' => '001774', 'custodio' => $this->anaEnOlympo]);
    $suyo = equipoTicEnMisBienes('1774', $this->ana);
    apagarOlympoDePrueba();

    misBienes()->assertOk()
        ->assertJsonPath('mensaje', 'No se pudo consultar el sistema financiero (Olympo). Sus equipos de TIC sí se muestran.')
        ->assertJsonPath('datos.a_su_cargo', null)
        ->assertJsonPath('datos.olympo_disponible', false)
        // Sin la nota: no se sabe si Olympo lo tiene a su nombre.
        ->assertJsonPath('datos.equipos_tic.0.asignacion_id', $suyo->id)
        ->assertJsonPath('datos.equipos_tic.0.sin_respaldo_en_olympo', false);

    // Para que afterEach pueda borrar el esquema.
    crearOlympoDePrueba();
});

test('sin expediente o sin bienes en Olympo lo dice en vez de mostrar una lista vacía sin más', function () {
    misBienes(usuarioDelPortalOlympo(null))->assertOk()
        ->assertJsonPath('mensaje', 'Su usuario no está vinculado a un expediente.')
        ->assertJsonPath('datos', ['a_su_cargo' => [], 'olympo_disponible' => true, 'equipos_tic' => []]);

    misBienes(usuarioDelPortalOlympo($this->luis))->assertOk()
        ->assertJsonPath('mensaje', 'No encontramos bienes a su cargo en el registro de Activos Fijos y Bodega.')
        ->assertJsonPath('datos.a_su_cargo', []);
});

test('sin acceso al Portal no ve sus bienes', function () {
    bienOlympoDePrueba(['codigo' => '000500', 'custodio' => $this->luisEnOlympo]);

    misBienes(User::factory()->create(['servidor_id' => $this->luis->id]))->assertForbidden();
});
