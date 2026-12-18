<?php

use App\Models\Expediente\Servidor;
use App\Models\InventarioTi\BienInformatico;
use App\Models\InventarioTi\ContratoVigencia;
use App\Models\InventarioTi\Marca;
use App\Models\InventarioTi\TipoBien;
use App\Models\User;
use App\Enums\RegimenLaboral;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Database\Seeders\InventarioTiCatalogoSeeder;
use Database\Seeders\RolPermisoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

/*
| Los catálogos del inventario (fase 1.1). Hasta aquí había tablas de tipos y
| marcas, pero ninguna ruta las llenaba: registrar un equipo pedía ids que
| nadie podía dar de alta.
*/

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    BienInformatico::unguard();
    Servidor::unguard();

    $this->seed(RolPermisoSeeder::class);

    $this->tecnico = User::factory()->create(['primer_login' => false]);
    $this->tecnico->assignRole('tecnico-dtic');
    // Lleva el control del inventario: desde el 2026-12-12 el rol no lo trae
    // y TI se lo da desde Usuarios.
    $this->tecnico->givePermissionTo('gestionar-inventario-ti');
    $this->actingAs($this->tecnico, 'sanctum');
});

function equipoDeCatalogo(array $atributos): BienInformatico
{
    static $n = 6000;
    $n++;

    return BienInformatico::create(array_merge([
        'codigo_qr' => "{$n}-QR", 'codigo_institucional' => (string) $n,
        'estado_operativo' => 'disponible', 'condicion_fisica' => 'bueno',
    ], $atributos));
}

test('la marca no se repite sin distinguir mayusculas ni espacios', function () {
    $this->postJson('/api/v1/inventario/marcas', ['nombre' => 'DELL'])->assertCreated();

    $this->postJson('/api/v1/inventario/marcas', ['nombre' => '  dell '])
        ->assertStatus(422)
        ->assertJsonStructure(['errores' => ['nombre']]);
});

test('una marca en uso no se borra, y una borrada se puede volver a crear', function () {
    $tipo = TipoBien::create(['nombre' => 'Computador']);
    $hp = Marca::create(['nombre' => 'HP']);
    $lenovo = Marca::create(['nombre' => 'LENOVO']);
    equipoDeCatalogo(['tipo_bien_id' => $tipo->id, 'marca_id' => $hp->id]);

    $this->deleteJson("/api/v1/inventario/marcas/{$hp->id}")->assertStatus(422);

    $this->deleteJson("/api/v1/inventario/marcas/{$lenovo->id}")->assertOk();
    $this->postJson('/api/v1/inventario/marcas', ['nombre' => 'Lenovo'])->assertCreated();

    $marcas = $this->getJson('/api/v1/inventario/marcas')->assertOk()->json('datos');
    expect(collect($marcas)->firstWhere('nombre', 'HP')['bienes_count'])->toBe(1);
});

test('el subtipo no se repite dentro de su tipo, pero si en otro', function () {
    $computador = TipoBien::create(['nombre' => 'Computador']);
    $impresora = TipoBien::create(['nombre' => 'Impresora']);

    $this->postJson('/api/v1/inventario/subtipos', ['tipo_bien_id' => $computador->id, 'nombre' => 'Completo'])->assertCreated();
    $this->postJson('/api/v1/inventario/subtipos', ['tipo_bien_id' => $computador->id, 'nombre' => 'COMPLETO'])->assertStatus(422);
    $this->postJson('/api/v1/inventario/subtipos', ['tipo_bien_id' => $impresora->id, 'nombre' => 'Completo'])->assertCreated();
});

test('sede y piso juntos no se repiten', function () {
    $this->postJson('/api/v1/inventario/ubicaciones', ['sede' => 'Edificio principal', 'piso' => '3'])->assertCreated();
    $this->postJson('/api/v1/inventario/ubicaciones', ['sede' => 'Edificio principal', 'piso' => '4'])->assertCreated();
    $this->postJson('/api/v1/inventario/ubicaciones', ['sede' => 'edificio principal', 'piso' => '3'])
        ->assertStatus(422)
        ->assertJsonStructure(['errores' => ['sede']]);

    $this->postJson('/api/v1/inventario/ubicaciones', ['sede' => 'Bodega de Tachina'])->assertCreated();
    $this->postJson('/api/v1/inventario/ubicaciones', ['sede' => 'Bodega de Tachina'])->assertStatus(422);
    // San Mateo ya la trae el catálogo.
    $this->postJson('/api/v1/inventario/ubicaciones', ['sede' => 'san mateo'])->assertStatus(422);
});

test('el contrato de vigencia guarda su cronograma y lo reemplaza al editar', function () {
    $administrador = Servidor::create([
        'cedula' => '0805555555', 'nombre' => 'Carlos', 'apellido' => 'Batioja',
        'regimen_laboral' => RegimenLaboral::LOSEP, 'estado' => true,
    ]);

    $creado = $this->postJson('/api/v1/inventario/contratos-vigencia', [
        'proceso'          => 'SIE-GADPE-018-2021',
        'tipo_contrato'    => 'subasta_inversa_electronica',
        'administrador_id' => $administrador->id,
        'fecha_inicio'     => '2021-10-04',
        'fecha_fin'        => '2024-10-30',
        'cronograma'       => [
            ['fecha_desde' => '2022-10-15', 'fecha_hasta' => '2022-10-30'],
            ['fecha_desde' => '2023-10-15', 'fecha_hasta' => '2023-10-30'],
        ],
    ])->assertCreated();

    expect($creado->json('datos.cronograma'))->toHaveCount(2)
        ->and($creado->json('datos.administrador.nombre'))->toBe('Batioja Carlos')
        ->and($creado->json('datos.vigente'))->toBeFalse();

    $id = $creado->json('datos.id');
    $this->putJson("/api/v1/inventario/contratos-vigencia/{$id}", [
        'cronograma' => [['fecha_desde' => '2024-10-15', 'fecha_hasta' => '2024-10-30', 'descripcion' => 'Tercer año']],
    ])->assertOk();

    expect(ContratoVigencia::find($id)->cronograma()->pluck('descripcion')->all())->toBe(['Tercer año']);

    $this->postJson('/api/v1/inventario/contratos-vigencia', ['proceso' => 'sie-gadpe-018-2021', 'tipo_contrato' => 'infima_cuantia'])
        ->assertStatus(422)->assertJsonValidationErrors(['proceso'], 'errores');
    $this->postJson('/api/v1/inventario/contratos-vigencia', [
        'proceso' => 'OTRO-2025', 'tipo_contrato' => 'infima_cuantia', 'fecha_inicio' => '2025-01-01', 'fecha_fin' => '2024-01-01',
    ])->assertStatus(422)->assertJsonValidationErrors(['fecha_fin'], 'errores');
});

test('el contrato pide su tipo de procedimiento (2026-12-18)', function () {
    $this->postJson('/api/v1/inventario/contratos-vigencia', ['proceso' => 'IC-GADPE-001-2026'])
        ->assertStatus(422)->assertJsonValidationErrors(['tipo_contrato'], 'errores');
    $this->postJson('/api/v1/inventario/contratos-vigencia', ['proceso' => 'IC-GADPE-001-2026', 'tipo_contrato' => 'catalogo_electronico'])
        ->assertStatus(422)->assertJsonValidationErrors(['tipo_contrato'], 'errores');

    $creado = $this->postJson('/api/v1/inventario/contratos-vigencia', ['proceso' => 'IC-GADPE-001-2026', 'tipo_contrato' => 'infima_cuantia'])
        ->assertCreated();
    expect($creado->json('datos.tipo_contrato'))->toBe('infima_cuantia')
        ->and($creado->json('datos.tipo_contrato_etiqueta'))->toBe('Ínfima Cuantía')
        ->and($creado->json('datos.archivo'))->toBeNull();

    // Uno de antes, sin tipo: se corrige por partes, pero el tipo no se vacía.
    $viejo = ContratoVigencia::create(['proceso' => 'SIE-2021-VIEJO']);
    $this->putJson("/api/v1/inventario/contratos-vigencia/{$viejo->id}", ['proveedor' => 'Proveedor S.A.'])->assertOk()
        ->assertJsonPath('datos.tipo_contrato', null);
    $this->putJson("/api/v1/inventario/contratos-vigencia/{$viejo->id}", ['tipo_contrato' => null])
        ->assertStatus(422)->assertJsonValidationErrors(['tipo_contrato'], 'errores');
    $this->putJson("/api/v1/inventario/contratos-vigencia/{$viejo->id}", ['tipo_contrato' => 'regimen_especial'])->assertOk()
        ->assertJsonPath('datos.tipo_contrato_etiqueta', 'Régimen Especial');

    // La base tampoco admite un tipo que no existe.
    expect(fn () => DB::table('contratos_vigencia')->where('id', $viejo->id)->update(['tipo_contrato' => 'otro']))
        ->toThrow(QueryException::class);
});

test('el PDF del contrato se sube, se reemplaza y se descarga (2026-12-18)', function () {
    Storage::fake('local');
    $contrato = ContratoVigencia::create(['proceso' => 'SIE-GADPE-018-2021', 'tipo_contrato' => 'subasta_inversa_electronica']);
    $url = "/api/v1/inventario/contratos-vigencia/{$contrato->id}/archivo";

    $this->getJson($url)->assertNotFound();

    $this->post($url, ['archivo' => UploadedFile::fake()->create('contrato.docx', 50)], ['Accept' => 'application/json'])
        ->assertStatus(422)->assertJsonValidationErrors(['archivo'], 'errores');
    $this->post($url, ['archivo' => UploadedFile::fake()->create('grande.pdf', 20481, 'application/pdf')], ['Accept' => 'application/json'])
        ->assertStatus(422)->assertJsonValidationErrors(['archivo'], 'errores');

    $subido = $this->post($url, ['archivo' => UploadedFile::fake()->create('contrato.pdf', 100, 'application/pdf')], ['Accept' => 'application/json'])
        ->assertOk();
    expect($subido->json('datos.archivo.nombre'))->toBe('contrato.pdf')
        ->and($subido->json('datos.archivo.subido_en'))->not->toBeNull();
    $primero = $contrato->fresh()->archivo_ruta;
    Storage::disk('local')->assertExists($primero);
    expect($primero)->toStartWith("inventario/contratos/{$contrato->id}/")
        ->and($contrato->fresh()->archivo_subido_por)->toBe($this->tecnico->id);

    // Reemplazarlo borra el anterior.
    $this->post($url, ['archivo' => UploadedFile::fake()->create('contrato-firmado.pdf', 100, 'application/pdf')], ['Accept' => 'application/json'])
        ->assertOk()->assertJsonPath('datos.archivo.nombre', 'contrato-firmado.pdf');
    Storage::disk('local')->assertMissing($primero);
    Storage::disk('local')->assertExists($contrato->fresh()->archivo_ruta);

    $descarga = $this->get($url)->assertOk();
    expect($descarga->headers->get('content-disposition'))->toContain('contrato-firmado.pdf');

    // La lista dice que lo tiene, sin la ruta del disco.
    $fila = collect($this->getJson('/api/v1/inventario/contratos-vigencia')->json('datos'))->firstWhere('id', $contrato->id);
    expect($fila['archivo']['nombre'])->toBe('contrato-firmado.pdf')
        ->and($fila)->not->toHaveKey('archivo_ruta');
});

test('un contrato que cubre equipos no se borra', function () {
    $contrato = ContratoVigencia::create(['proceso' => 'SIE-2023-01']);
    equipoDeCatalogo([
        'tipo_bien_id' => TipoBien::create(['nombre' => 'Computador'])->id,
        'marca_id' => Marca::create(['nombre' => 'HP'])->id,
        'contrato_vigencia_id' => $contrato->id,
    ]);

    $this->deleteJson("/api/v1/inventario/contratos-vigencia/{$contrato->id}")->assertStatus(422);
});

test('cambiar los anios de vida util de un tipo recalcula sus equipos (2026-12-16)', function () {
    $computador = TipoBien::create(['nombre' => 'Computador', 'anios_vida_util' => 0]);
    $impresora = TipoBien::create(['nombre' => 'Impresora', 'anios_vida_util' => 3]);
    $marca = ['marca_id' => Marca::create(['nombre' => 'DELL'])->id];
    $origen = \App\Models\InventarioTi\OrigenBien::create([
        'tipo_origen' => 'donacion_nacional', 'entidad_origen' => 'MINTEL', 'fecha_adquisicion' => '2021-06-30',
    ]);
    $comprado = equipoDeCatalogo([...$marca, 'tipo_bien_id' => $computador->id, 'fecha_compra' => '2022-03-10']);
    // Sin fecha de compra, cuenta desde la adquisición de su origen.
    $donado = equipoDeCatalogo([...$marca, 'tipo_bien_id' => $computador->id, 'origen_bien_id' => $origen->id]);
    $sinFecha = equipoDeCatalogo([...$marca, 'tipo_bien_id' => $computador->id]);
    $deOtroTipo = equipoDeCatalogo([...$marca, 'tipo_bien_id' => $impresora->id, 'fecha_compra' => '2022-03-10', 'fecha_fin_vida_util' => '2025-03-10']);
    $fin = fn (BienInformatico $b) => $b->fresh()->fecha_fin_vida_util?->toDateString();

    $this->putJson("/api/v1/inventario/tipos/{$computador->id}", ['nombre' => 'Computador', 'anios_vida_util' => 5])->assertOk();

    expect($fin($comprado))->toBe('2027-03-10')
        ->and($fin($donado))->toBe('2026-06-30')
        ->and($fin($sinFecha))->toBeNull()
        ->and($fin($deOtroTipo))->toBe('2025-03-10');
    // Se ve sin editar el equipo: la del donado ya se cumplió.
    expect($this->getJson("/api/v1/inventario/bienes/{$donado->id}")->assertOk()->json('datos.vida_util_cumplida'))->toBeTrue();

    // A 0 años, sus equipos quedan sin fecha.
    $this->putJson("/api/v1/inventario/tipos/{$computador->id}", ['nombre' => 'Computador', 'anios_vida_util' => 0])->assertOk();
    expect($fin($comprado))->toBeNull()->and($fin($donado))->toBeNull();

    // Si los años no cambian, no se recalcula: renombrar el tipo no toca las fechas.
    $comprado->update(['fecha_fin_vida_util' => '2030-01-01']);
    $this->putJson("/api/v1/inventario/tipos/{$computador->id}", ['nombre' => 'Computadora', 'anios_vida_util' => 0])->assertOk();
    expect($fin($comprado))->toBe('2030-01-01');
});

test('el formulario recibe los catalogos y los estados en una consulta', function () {
    $this->seed(InventarioTiCatalogoSeeder::class);

    $datos = $this->getJson('/api/v1/inventario/catalogos')->assertOk()->json('datos');

    $computador = collect($datos['tipos'])->firstWhere('nombre', 'Computador');
    expect(collect($computador['subtipos'])->pluck('nombre')->all())->toContain('Todo en uno', 'CPU')
        ->and(collect($datos['estados'])->pluck('valor')->all())->toContain('en_uso', 'disponible', 'dado_de_baja')
        // Las siembra la migración de ubicaciones: el edificio sin piso, la planta baja y seis pisos.
        ->and(collect($datos['ubicaciones'])->where('sede', 'Edificio Central'))->toHaveCount(8);
});

test('el auditor consulta los catalogos pero no los cambia', function () {
    $auditor = User::factory()->create(['primer_login' => false]);
    $auditor->assignRole('auditor');
    $this->actingAs($auditor, 'sanctum');

    $this->getJson('/api/v1/inventario/catalogos')->assertOk();
    $this->getJson('/api/v1/inventario/contratos-vigencia')->assertOk();
    $this->postJson('/api/v1/inventario/marcas', ['nombre' => 'ACER'])->assertForbidden();
    $this->postJson('/api/v1/inventario/contratos-vigencia', ['proceso' => 'X'])->assertForbidden();
});

test('quien consulta los contratos descarga su PDF, pero no lo sube (2026-12-18)', function () {
    Storage::fake('local');
    $contrato = ContratoVigencia::create(['proceso' => 'SIE-2023-01', 'tipo_contrato' => 'regimen_especial']);
    $this->post("/api/v1/inventario/contratos-vigencia/{$contrato->id}/archivo",
        ['archivo' => UploadedFile::fake()->create('contrato.pdf', 10, 'application/pdf')], ['Accept' => 'application/json'])->assertOk();

    $auditor = User::factory()->create(['primer_login' => false]);
    $auditor->assignRole('auditor');
    $this->actingAs($auditor, 'sanctum');

    $this->get("/api/v1/inventario/contratos-vigencia/{$contrato->id}/archivo")->assertOk();
    $this->post("/api/v1/inventario/contratos-vigencia/{$contrato->id}/archivo",
        ['archivo' => UploadedFile::fake()->create('otro.pdf', 10, 'application/pdf')], ['Accept' => 'application/json'])->assertForbidden();
});
