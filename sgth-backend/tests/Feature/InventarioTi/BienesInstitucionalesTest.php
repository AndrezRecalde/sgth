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

// ── El Excel ─────────────────────────────────────────────────────────────────

/** La hoja del Excel descargado con esos filtros. */
function hojaDelExcelDeBienes(array $filtros = []): PhpOffice\PhpSpreadsheet\Worksheet\Worksheet
{
    $respuesta = test()->get(URL_BIENES_INSTITUCIONALES.'/excel?'.http_build_query($filtros))->assertOk();

    expect($respuesta->headers->get('content-type'))->toContain('spreadsheetml');

    return PhpOffice\PhpSpreadsheet\IOFactory::load($respuesta->getFile()->getPathname())->getActiveSheet();
}

test('el Excel lleva título, filtros y encabezados, con los códigos y la cédula como texto y sin total', function () {
    $this->travelTo(now()->setDate(2026, 12, 2)->setTime(10, 30));

    $respuesta = $this->get(URL_BIENES_INSTITUCIONALES.'/excel')->assertOk();
    expect($respuesta->headers->get('content-disposition'))->toContain('bienes-institucionales_2026-12-02.xlsx');

    $hoja = hojaDelExcelDeBienes();

    expect($hoja->getTitle())->toBe('Bienes')
        ->and($hoja->getCell('A1')->getValue())->toBe('Bienes institucionales')
        ->and($hoja->getCell('A2')->getValue())->toBe('Registro de Activos Fijos y Bodega · Todos los bienes vigentes · 4 bienes · Generado el 02/12/2026 10:30')
        ->and($hoja->rangeToArray('A4:L4')[0])->toBe([
            'N.º', 'Código', 'Código anterior', 'Bien', 'Descripción', 'Categoría', 'Ubicación',
            'Custodio', 'Cédula', 'Unidad del custodio', 'Compra', 'Valor de compra',
        ])
        // Por código, como la consulta; como número, Excel se come los ceros.
        ->and($hoja->getCell('B5')->getValue())->toBe('000397')
        ->and($hoja->getCell('B5')->getDataType())->toBe(PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING)
        ->and($hoja->getCell('H6')->getValue())->toBe('QUIÑONEZ MINA MARTA (inactivo en Olympo)')
        ->and($hoja->getCell('H7')->getValue())->toBe('Sin custodio')
        // El computador, con todo.
        ->and($hoja->rangeToArray('B8:J8')[0])->toBe([
            '001774', '003-01-022-03636', 'COMPUTADOR TODO EN UNO', 'CON TECLADO', 'EQUIPOS INFORMÁTICOS',
            'OFICINA TIC', 'CORTEZ VALENCIA ANA LUCIA', '0801111111', 'GESTION DE TECNOLOGIA',
        ])
        ->and($hoja->getCell('I8')->getDataType())->toBe(PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING)
        ->and(PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject($hoja->getCell('K8')->getValue())->format('Y-m-d'))->toBe('2026-04-10')
        ->and($hoja->getStyle('K8')->getNumberFormat()->getFormatCode())->toBe('dd/mm/yyyy')
        ->and($hoja->getCell('L8')->getValue())->toEqual(1578)
        ->and($hoja->getStyle('L8')->getNumberFormat()->getFormatCode())->toBe('#,##0.00')
        // Es el valor de compra: no se suma.
        ->and($hoja->getCell('A9')->getValue())->toBeNull()
        ->and($hoja->getAutoFilter()->getRange())->toBe('A4:L8');
});

test('el Excel trae solo lo filtrado y dice los filtros con sus nombres', function () {
    $hoja = hojaDelExcelDeBienes(['categoria_id' => $this->muebles, 'sin_custodio' => 1]);

    expect($hoja->getCell('A2')->getValue())->toStartWith('Registro de Activos Fijos y Bodega · Categoría: MOBILIARIOS · Sin custodio · 1 bien · ')
        ->and($hoja->getCell('B5')->getValue())->toBe('000600')
        ->and($hoja->getCell('B6')->getValue())->toBeNull();

    expect(hojaDelExcelDeBienes(['ubicacion_id' => $this->oficinaTic, 'unidad' => 'GESTION DE TECNOLOGIA'])->getCell('A2')->getValue())
        ->toContain('Unidad del custodio: GESTION DE TECNOLOGIA · Ubicación: OFICINA TIC · 1 bien');
});

test('el Excel sin resultados lo dice', function () {
    $hoja = hojaDelExcelDeBienes(['codigo' => 'no-existe']);

    expect($hoja->getCell('A2')->getValue())->toContain('Código: no-existe · 0 bienes')
        ->and($hoja->getCell('A5')->getValue())->toBe('Ningún bien cumple los filtros.');
});

// ── Acceso y fallas ──────────────────────────────────────────────────────────

test('sin el permiso individual responde 403, aunque tenga el inventario TIC', function () {
    $tecnico = User::factory()->create(['primer_login' => false]);
    $tecnico->assignRole('tecnico-dtic');
    $this->actingAs($tecnico, 'sanctum');

    $this->getJson(URL_BIENES_INSTITUCIONALES)->assertForbidden();
    $this->getJson(URL_BIENES_INSTITUCIONALES.'/filtros')->assertForbidden();
    $this->getJson(URL_BIENES_INSTITUCIONALES.'/excel')->assertForbidden();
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
