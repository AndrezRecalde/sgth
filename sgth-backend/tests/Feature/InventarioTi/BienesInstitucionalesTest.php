<?php

use App\Models\InventarioTi\BienInformatico;
use App\Models\InventarioTi\Marca;
use App\Models\InventarioTi\TipoBien;
use App\Models\User;
use Database\Seeders\RolPermisoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/*
| «Bienes institucionales» de TIC (docs/diseno-bienes-olympo.md, 5.2): todos
| los bienes de Olympo, con su custodio y sus traspasos, solo para quien tiene
| el permiso individual `ver-bienes-institucionales`.
|
| El Olympo de prueba está en tests/Support/OlympoFixtures.php.
*/

uses(Tests\TestCase::class, RefreshDatabase::class);

const URL_BIENES_INSTITUCIONALES = '/api/v1/inventario/bienes-institucionales';

/** Los códigos que devuelve la consulta con esos filtros, en su orden. */
function codigosInstitucionales(array $filtros = []): array
{
    return collect(test()->getJson(URL_BIENES_INSTITUCIONALES.'?'.http_build_query($filtros))->assertOk()->json('datos'))
        ->pluck('codigo')->all();
}

beforeEach(function () {
    $this->seed(RolPermisoSeeder::class);
    crearOlympoDePrueba();
    $olympo = olympoDePrueba();

    $unidad = fn (string $nombre) => $olympo->table('hr_department')
        ->insertGetId(['name' => $nombre, 'complete_name' => "PREFECTURA / {$nombre} / {$nombre}"]);
    $this->tic = $unidad('GESTION DE TECNOLOGIA');
    $this->administrativa = $unidad('GESTION ADMINISTRATIVA');
    // El mismo nombre en otra unidad, como pasa en Olympo.
    $this->administrativaBis = $unidad('GESTION ADMINISTRATIVA');

    $empleado = fn (string $nombre, string $cedula, int $unidad, bool $activo = true) => $olympo->table('hr_employee')
        ->insertGetId(['name' => $nombre, 'identification_id' => $cedula, 'department_id' => $unidad, 'active' => $activo]);
    $this->ana = $empleado('CORTEZ VALENCIA ANA LUCIA', '0801111111', $this->tic);
    $this->luis = $empleado('PEREZ QUIÑONEZ LUIS', '0802222222', $this->administrativa);
    $this->marta = $empleado('QUIÑONEZ MINA MARTA', '0803333333', $this->administrativaBis, activo: false);

    $this->muebles = $olympo->table('account_asset_category')->insertGetId(['name' => 'MOBILIARIOS']);
    $this->computo = $olympo->table('account_asset_category')->insertGetId(['name' => 'EQUIPOS INFORMÁTICOS']);
    $this->bodega = $olympo->table('stock_asset')->insertGetId(['name' => 'BODEGA']);
    $this->oficinaTic = $olympo->table('stock_asset')->insertGetId(['name' => 'OFICINA TIC']);
    // Sin bienes: no se ofrece en los filtros.
    $olympo->table('stock_asset')->insertGetId(['name' => 'TALLER VACIO']);

    $bien = fn (string $codigo, array $datos = []) => bienOlympoDePrueba([
        'codigo' => $codigo, 'categoria_id' => $this->muebles, 'ubicacion_id' => $this->bodega, ...$datos,
    ]);
    $this->computador = $bien('001774', [
        'codigo_anterior' => '003-01-022-03636', 'nombre' => "COMPUTADOR TODO EN UNO\nCON TECLADO", 'valor' => 1578,
        'compra' => '2026-04-10', 'categoria_id' => $this->computo, 'ubicacion_id' => $this->oficinaTic,
        'unidad_id' => $this->tic, 'custodio' => $this->ana,
    ]);
    $this->silla = $bien('000397', ['custodio' => $this->luis]);
    $this->mesa = $bien('000500', ['custodio' => $this->marta]);
    $this->escritorio = $bien('000600');
    // Dado de baja: no aparece.
    $bien('000700', ['vigente' => false, 'custodio' => $this->ana]);

    $this->tecnico = User::factory()->create(['primer_login' => false]);
    $this->tecnico->assignRole('tecnico-dtic');
    $this->tecnico->givePermissionTo('ver-bienes-institucionales');
    $this->actingAs($this->tecnico, 'sanctum');
});

afterEach(function () {
    borrarOlympoDePrueba();
});

// ── El listado ───────────────────────────────────────────────────────────────

test('lista todos los bienes vigentes por código, con su custodio', function () {
    $respuesta = $this->getJson(URL_BIENES_INSTITUCIONALES)->assertOk()
        ->assertJsonPath('meta.total', 4)
        ->assertJsonPath('meta.por_pagina', 15);

    expect(collect($respuesta->json('datos'))->pluck('codigo')->all())->toBe(['000397', '000500', '000600', '001774'])
        ->and($respuesta->json('datos.3'))->toBe([
            'id' => $this->computador, 'codigo' => '001774', 'codigo_anterior' => '003-01-022-03636',
            'nombre' => 'COMPUTADOR TODO EN UNO', 'descripcion' => 'CON TECLADO',
            'categoria' => 'EQUIPOS INFORMÁTICOS', 'ubicacion' => 'OFICINA TIC',
            'fecha_compra' => '2026-04-10', 'valor_compra' => '1578.00',
            'custodio' => ['nombre' => 'CORTEZ VALENCIA ANA LUCIA', 'cedula' => '0801111111', 'unidad' => 'GESTION DE TECNOLOGIA', 'activo' => true],
        ])
        // Sin custodio, y con un custodio que ya no está activo en Olympo.
        ->and($respuesta->json('datos.2.custodio'))->toBeNull()
        ->and($respuesta->json('datos.1.custodio.activo'))->toBeFalse();
});

test('filtra por código o código anterior, servidor, unidad, ubicación, categoría y sin custodio', function () {
    expect(codigosInstitucionales(['codigo' => '1774']))->toBe(['001774'])
        ->and(codigosInstitucionales(['codigo' => '022-036']))->toBe(['001774'])
        // Un comodín escrito se busca como tal.
        ->and(codigosInstitucionales(['codigo' => '%']))->toBe([])
        ->and(codigosInstitucionales(['servidor' => 'quiñonez']))->toBe(['000397', '000500'])
        ->and(codigosInstitucionales(['servidor' => '0801']))->toBe(['001774'])
        // Por nombre: las dos unidades que se llaman igual.
        ->and(codigosInstitucionales(['unidad' => 'GESTION ADMINISTRATIVA']))->toBe(['000397', '000500'])
        ->and(codigosInstitucionales(['ubicacion_id' => $this->oficinaTic]))->toBe(['001774'])
        ->and(codigosInstitucionales(['categoria_id' => $this->muebles]))->toBe(['000397', '000500', '000600'])
        ->and(codigosInstitucionales(['sin_custodio' => 'true']))->toBe(['000600'])
        ->and(codigosInstitucionales(['sin_custodio' => 1, 'categoria_id' => $this->computo]))->toBe([]);
});

test('pagina de 15 en 15, y fuera de rango conserva el total para poder volver', function () {
    foreach (range(1, 14) as $n) {
        bienOlympoDePrueba(['codigo' => sprintf('009%03d', $n), 'categoria_id' => $this->muebles]);
    }

    $this->getJson(URL_BIENES_INSTITUCIONALES.'?page=2')->assertOk()
        ->assertJsonPath('meta.total', 18)
        ->assertJsonPath('meta.ultima_pagina', 2)
        ->assertJsonCount(3, 'datos');

    $this->getJson(URL_BIENES_INSTITUCIONALES.'?page=5')->assertOk()
        ->assertJsonPath('meta.total', 18)
        ->assertJsonCount(0, 'datos');
});

test('las opciones de los filtros traen solo lo que tiene bienes, y las unidades por nombre sin repetir', function () {
    $this->getJson(URL_BIENES_INSTITUCIONALES.'/filtros')->assertOk()
        ->assertJsonPath('datos.categorias', [
            ['id' => $this->computo, 'nombre' => 'EQUIPOS INFORMÁTICOS'],
            ['id' => $this->muebles, 'nombre' => 'MOBILIARIOS'],
        ])
        ->assertJsonPath('datos.ubicaciones', [
            ['id' => $this->bodega, 'nombre' => 'BODEGA'],
            ['id' => $this->oficinaTic, 'nombre' => 'OFICINA TIC'],
        ])
        ->assertJsonPath('datos.unidades', ['GESTION ADMINISTRATIVA', 'GESTION DE TECNOLOGIA']);
});

// ── El detalle ───────────────────────────────────────────────────────────────

test('el detalle trae la unidad del bien y sus traspasos en orden, con los externos y la ubicación', function () {
    // Se crean desordenados para comprobar el orden. El borrador no sale.
    $alUltimo = traspasoOlympoDePrueba($this->computador, $this->ana, '2026-04-13', 'No.0595-GADPE-HAP-GAD-2026', extra: ['de_externo' => true]);
    $aBodega = traspasoOlympoDePrueba($this->computador, null, '2025-01-10', null, extra: ['destino' => $this->bodega]);
    $aExterno = traspasoOlympoDePrueba($this->computador, null, '2025-06-02', 'Memo 12', extra: ['de' => $this->luis, 'a_externo' => true]);
    traspasoOlympoDePrueba($this->computador, $this->luis, '2026-05-01', 'Borrador', 'draft');

    // El inventario TIC lo guardó sin los ceros.
    $equipo = BienInformatico::unguarded(fn () => BienInformatico::create([
        'codigo_qr' => '1774-QR', 'codigo_institucional' => '1774',
        'tipo_bien_id' => TipoBien::create(['nombre' => 'Computador'])->id,
        'marca_id' => Marca::create(['nombre' => 'HP'])->id,
        'estado_operativo' => 'en_uso', 'condicion_fisica' => 'bueno',
    ]));

    $this->getJson(URL_BIENES_INSTITUCIONALES."/{$this->computador}")->assertOk()
        ->assertJsonPath('datos.bien.codigo', '001774')
        ->assertJsonPath('datos.bien.custodio.nombre', 'CORTEZ VALENCIA ANA LUCIA')
        ->assertJsonPath('datos.unidad_del_bien', 'GESTION DE TECNOLOGIA')
        ->assertJsonPath('datos.bien_informatico_id', $equipo->id)
        ->assertJsonPath('datos.traspasos', [
            ['id' => $aBodega, 'fecha' => '2025-01-10', 'documento' => null, 'de' => null, 'a' => null, 'ubicacion' => 'BODEGA'],
            ['id' => $aExterno, 'fecha' => '2025-06-02', 'documento' => 'Memo 12', 'de' => 'PEREZ QUIÑONEZ LUIS', 'a' => 'Custodio externo', 'ubicacion' => null],
            ['id' => $alUltimo, 'fecha' => '2026-04-13', 'documento' => 'No.0595-GADPE-HAP-GAD-2026', 'de' => 'Custodio externo', 'a' => 'CORTEZ VALENCIA ANA LUCIA', 'ubicacion' => null],
        ]);
});

test('un bien sin equipo en TIC no trae enlace, y uno dado de baja o que no existe responde 404', function () {
    $this->getJson(URL_BIENES_INSTITUCIONALES."/{$this->silla}")->assertOk()
        ->assertJsonPath('datos.bien_informatico_id', null)
        ->assertJsonPath('datos.traspasos', []);

    $dadoDeBaja = bienOlympoDePrueba(['codigo' => '000800', 'vigente' => false]);
    $this->getJson(URL_BIENES_INSTITUCIONALES."/{$dadoDeBaja}")->assertNotFound();
    $this->getJson(URL_BIENES_INSTITUCIONALES.'/999999')->assertNotFound();
});

// ── Acceso y fallas ──────────────────────────────────────────────────────────

test('sin el permiso individual responde 403, aunque tenga el inventario TIC', function () {
    $tecnico = User::factory()->create(['primer_login' => false]);
    $tecnico->assignRole('tecnico-dtic');
    $this->actingAs($tecnico, 'sanctum');

    $this->getJson(URL_BIENES_INSTITUCIONALES)->assertForbidden();
    $this->getJson(URL_BIENES_INSTITUCIONALES.'/filtros')->assertForbidden();
    $this->getJson(URL_BIENES_INSTITUCIONALES."/{$this->silla}")->assertForbidden();
});

test('el permiso no va en ningún rol: TI lo da persona por persona', function () {
    foreach (Role::where('guard_name', 'sanctum')->get() as $rol) {
        expect($rol->hasPermissionTo('ver-bienes-institucionales'))->toBeFalse("{$rol->name} no debería tenerlo por rol");
    }
});

test('la migración crea el permiso y vuelve atrás', function () {
    $migracion = require database_path('migrations/2027_01_06_000000_crear_permiso_ver_bienes_institucionales.php');

    $migracion->down();
    expect(Permission::where('name', 'ver-bienes-institucionales')->exists())->toBeFalse();

    $migracion->up();
    $migracion->up();
    expect(Permission::where('name', 'ver-bienes-institucionales')->where('guard_name', 'sanctum')->count())->toBe(1);
});

test('si Olympo no responde lo dice con un 503', function () {
    apagarOlympoDePrueba();

    $this->getJson(URL_BIENES_INSTITUCIONALES)
        ->assertStatus(503)
        ->assertJsonPath('mensaje', 'No se pudo consultar el sistema financiero (Olympo). Inténtelo más tarde.');

    // Para que afterEach pueda borrar el esquema.
    crearOlympoDePrueba();
});
