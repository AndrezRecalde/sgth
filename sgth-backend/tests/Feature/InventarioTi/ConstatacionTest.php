<?php

use App\Enums\RegimenLaboral;
use App\Models\Estructura\Puesto;
use App\Models\Expediente\ContratoServidor;
use App\Models\Expediente\Servidor;
use App\Models\InventarioTi\BienInformatico;
use App\Models\InventarioTi\Constatacion;
use App\Models\InventarioTi\Marca;
use App\Models\InventarioTi\MovimientoUbicacionBien;
use App\Models\InventarioTi\TipoBien;
use App\Models\InventarioTi\Ubicacion;
use App\Models\User;
use Database\Seeders\RolPermisoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;

/*
| La constatación física por QR (docs/diseno-subsistema-tic.md, fase 5.2): TIC
| recorre una ubicación escaneando las etiquetas; lo que está en su lugar, lo
| registrado en otra parte (que se mueve aquí), lo dado de alta en sitio y,
| al cerrar, lo que no apareció. Reemplaza `auditoria/*`, que era simulada.
*/

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    Servidor::unguard();
    BienInformatico::unguard();
    $this->seed(RolPermisoSeeder::class);
    $this->travelTo(now()->setDate(2026, 10, 14)->setTime(9, 0));
    config(['app.frontend_url' => 'https://sgth.gadpe.gob.ec']);

    $this->tecnico = User::factory()->create(['primer_login' => false]);
    $this->tecnico->assignRole('tecnico-dtic');
    // Lleva el control del inventario: desde el 2026-12-12 el rol no lo trae
    // y TI se lo da desde Usuarios.
    $this->tecnico->givePermissionTo('gestionar-inventario-ti');
    $this->auditor = User::factory()->create(['primer_login' => false]);
    $this->auditor->assignRole('auditor');

    $this->piso2 = Ubicacion::where('sede', 'Edificio Central')->where('piso', 'Piso 2')->sole();
    $this->sanMateo = Ubicacion::where('sede', 'San Mateo')->sole();
    // Las direcciones son el nivel 2: lo único que se puede elegir para acotar.
    $this->gadpe = unidadDePrueba(['nombre' => 'GADPE']);
    $this->tic = unidadDePrueba(['nombre' => 'Gestión de TIC', 'nivel' => 2, 'unidad_padre_id' => $this->gadpe->id]);
    $this->obras = unidadDePrueba(['nombre' => 'Dirección de Obras', 'nivel' => 2, 'unidad_padre_id' => $this->gadpe->id]);
    $this->computador = TipoBien::create(['nombre' => 'Computador']);
    $this->hp = Marca::create(['nombre' => 'HP']);
    $this->actingAs($this->tecnico, 'sanctum');
});

function equipoConstatado(array $atributos = []): BienInformatico
{
    static $n = 9500;
    $n++;

    return BienInformatico::create(array_merge([
        'codigo_qr' => "{$n}-QR", 'codigo_institucional' => (string) $n,
        'tipo_bien_id' => test()->computador->id, 'marca_id' => test()->hp->id,
        'estado_operativo' => 'disponible', 'condicion_fisica' => 'bueno', 'ubicacion_id' => test()->piso2->id,
    ], $atributos));
}

function abrirConstatacion(array $datos = []): int
{
    return test()->postJson('/api/v1/inventario/constataciones', [
        'nombre' => 'Piso 2, octubre de 2026', 'ubicacion_id' => test()->piso2->id, ...$datos,
    ])->assertCreated()->json('datos.id');
}

function escanearEn(int $id, string $codigo): \Illuminate\Testing\TestResponse
{
    return test()->postJson("/api/v1/inventario/constataciones/{$id}/escanear", ['codigo' => $codigo]);
}

test('la hace solo TIC; el auditor la consulta', function () {
    $id = abrirConstatacion();

    $this->actingAs($this->auditor, 'sanctum');
    $this->getJson('/api/v1/inventario/constataciones')->assertOk()->assertJsonPath('datos.0.id', $id);
    $this->getJson("/api/v1/inventario/constataciones/{$id}")->assertOk();
    $this->postJson('/api/v1/inventario/constataciones', ['nombre' => 'Otra', 'ubicacion_id' => $this->piso2->id])->assertForbidden();
    escanearEn($id, '9999')->assertForbidden();
    // Las rutas simuladas ya no existen.
    $this->actingAs($this->tecnico, 'sanctum')->postJson('/api/v1/inventario/auditoria/escanear', ['codigo_qr' => 'x'])->assertNotFound();
});

test('el recorrido: en su lugar, de otra ubicación movida aquí, de baja, repetido y desconocido; al cerrar, lo que faltó', function () {
    $enSuLugar = equipoConstatado();
    $faltante = equipoConstatado();
    $deSanMateo = equipoConstatado(['ubicacion_id' => $this->sanMateo->id]);
    $monitor = equipoConstatado(['bien_padre_id' => $deSanMateo->id, 'ubicacion_id' => $this->sanMateo->id]);
    $deBaja = equipoConstatado(['estado_operativo' => 'dado_de_baja']);
    $id = abrirConstatacion();

    // Con la cámara llega la URL de la etiqueta; a mano, el código.
    escanearEn($id, "https://sgth.gadpe.gob.ec/tic/inventario/equipos/{$enSuLugar->id}")->assertOk()
        ->assertJsonPath('datos.fila.resultado', 'en_su_lugar');
    $otra = escanearEn($id, " {$deSanMateo->codigo_institucional} ")->assertOk()->json('datos');
    expect($otra['fila'])->toMatchArray(['resultado' => 'otra_ubicacion', 'ubicacion_registrada' => 'San Mateo']);
    escanearEn($id, $deBaja->codigo_institucional)->assertJsonPath('datos.fila.resultado', 'de_baja');
    escanearEn($id, $enSuLugar->codigo_institucional)->assertJsonPath('datos.repetido', true);
    escanearEn($id, '000777')->assertOk()->assertJsonPath('datos.encontrado', false)->assertJsonPath('datos.codigo', '000777');

    $resumen = $this->getJson("/api/v1/inventario/constataciones/{$id}")->assertOk()->json('datos.resumen');
    expect($resumen)->toMatchArray(['esperados' => 2, 'pendientes' => 1, 'en_su_lugar' => 1, 'otra_ubicacion' => 1, 'de_baja' => 1]);

    // Lo encontrado aquí que estaba registrado en San Mateo pasa a esta ubicación, con su monitor.
    $this->postJson("/api/v1/inventario/constataciones/{$id}/items/{$otra['fila']['item_id']}/mover")->assertOk();
    expect($deSanMateo->fresh()->ubicacion_id)->toBe($this->piso2->id)
        ->and($monitor->fresh()->ubicacion_id)->toBe($this->piso2->id)
        ->and(MovimientoUbicacionBien::where('bien_informatico_id', $deSanMateo->id)->sole()->motivo)->toBe('constatacion');
    $this->postJson("/api/v1/inventario/constataciones/{$id}/items/{$otra['fila']['item_id']}/mover")->assertStatus(422);

    $this->postJson("/api/v1/inventario/constataciones/{$id}/cerrar", ['observaciones' => 'Faltó revisar la sala de reuniones.'])->assertOk()
        ->assertJsonPath('datos.estado', 'cerrada');
    $cerrada = $this->getJson("/api/v1/inventario/constataciones/{$id}")->json('datos');
    $noEncontrados = collect($cerrada['filas'])->where('resultado', 'no_encontrado')->pluck('codigo_institucional')->all();
    expect($noEncontrados)->toBe([$faltante->codigo_institucional])
        ->and($cerrada['resumen']['pendientes'])->toBe(0);

    // Cerrada, ya no cambia.
    escanearEn($id, $faltante->codigo_institucional)->assertStatus(422);

    $acta = $this->get("/api/v1/inventario/constataciones/{$id}/acta")->assertOk();
    expect($acta->headers->get('content-type'))->toBe('application/pdf')->and(substr($acta->getContent(), 0, 4))->toBe('%PDF');
});

test('lo registrado en sitio durante la constatación cuenta como nuevo', function () {
    $id = abrirConstatacion();
    $this->travel(10)->minutes();
    $codigo = $this->postJson('/api/v1/inventario/bienes', [
        'codigo_institucional' => '9590', 'tipo_bien_id' => $this->computador->id, 'marca_id' => $this->hp->id,
        'ubicacion_id' => $this->piso2->id, 'constatacion_alta_id' => $id,
    ])->assertCreated()->json('datos.codigo_institucional');

    escanearEn($id, $codigo)->assertJsonPath('datos.fila.resultado', 'nuevo');
});

test('un alta normal posterior a la apertura no cuenta como registrada en sitio', function () {
    // Antes bastaba con que el equipo fuera más nuevo que la constatación (D5).
    $id = abrirConstatacion();
    $this->travel(10)->minutes();
    $normal = equipoConstatado();

    escanearEn($id, $normal->codigo_institucional)->assertJsonPath('datos.fila.resultado', 'en_su_lugar');
});

test('el alta en sitio va a una constatación abierta y en su ubicación', function () {
    $id = abrirConstatacion();
    $alta = fn (array $datos) => $this->postJson('/api/v1/inventario/bienes', [
        'codigo_institucional' => (string) random_int(9600, 9699), 'tipo_bien_id' => $this->computador->id, 'marca_id' => $this->hp->id,
        'ubicacion_id' => $this->piso2->id, 'constatacion_alta_id' => $id, ...$datos,
    ]);

    $alta(['ubicacion_id' => null])->assertStatus(422)->assertJsonValidationErrors(['ubicacion_id'], 'errores');

    $this->postJson("/api/v1/inventario/constataciones/{$id}/cerrar", ['observaciones' => null])->assertOk();
    $alta([])->assertStatus(422)->assertJsonValidationErrors(['constatacion_alta_id'], 'errores');
});

/** Un servidor de prueba en esa unidad. */
function servidorDeUnidad(int $unidadId, string $cedula): Servidor
{
    return Servidor::create(['cedula' => $cedula, 'nombre' => 'Servidor', 'apellido' => "De {$cedula}", 'unidad_administrativa_id' => $unidadId, 'regimen_laboral' => RegimenLaboral::LOSEP, 'estado' => true]);
}

function entregarA(BienInformatico $bien, Servidor $s): void
{
    test()->postJson('/api/v1/inventario/asignaciones', ['bien_informatico_id' => $bien->id, 'servidor_id' => $s->id, 'fecha_asignacion' => now()->toDateString()])->assertCreated();
}

/** @return list<string> */
function codigosEsperados(int $id): array
{
    return collect(test()->getJson("/api/v1/inventario/constataciones/{$id}")->json('datos.filas'))
        ->where('esperado', true)->pluck('codigo_institucional')->sort()->values()->all();
}

test('con unidad, solo se espera lo de esa unidad: la de quien lo tiene o, sin custodio, la del equipo', function () {
    $dePaola = equipoConstatado(['unidad_administrativa_id' => $this->obras->id]);
    entregarA($dePaola, servidorDeUnidad($this->tic->id, '0804444441'));
    $bodegaTic = equipoConstatado(['unidad_administrativa_id' => $this->tic->id]);
    equipoConstatado(['unidad_administrativa_id' => $this->obras->id]);

    $id = abrirConstatacion(['unidades' => [$this->tic->id]]);

    expect(codigosEsperados($id))->toBe(collect([$dePaola->codigo_institucional, $bodegaTic->codigo_institucional])->sort()->values()->all())
        ->and($this->getJson("/api/v1/inventario/constataciones/{$id}")->json('datos.unidades'))->toBe([['id' => $this->tic->id, 'nombre' => 'Gestión de TIC']]);
});

test('una dirección trae los equipos de sus subunidades, a cualquier profundidad', function () {
    $soporte = unidadDePrueba(['nombre' => 'Soporte Técnico', 'nivel' => 3, 'unidad_padre_id' => $this->tic->id]);
    $redes = unidadDePrueba(['nombre' => 'Redes', 'nivel' => 4, 'unidad_padre_id' => $soporte->id]);
    // Una subunidad inactiva también cuenta: si alguien sigue en ella, su equipo sigue en la dirección.
    $vieja = unidadDePrueba(['nombre' => 'Desarrollo (antigua)', 'nivel' => 3, 'unidad_padre_id' => $this->tic->id, 'estado' => false]);

    $deSoporte = equipoConstatado(['unidad_administrativa_id' => $this->obras->id]);
    entregarA($deSoporte, servidorDeUnidad($soporte->id, '0804444442'));
    $bodegaRedes = equipoConstatado(['unidad_administrativa_id' => $redes->id]);
    $deLaVieja = equipoConstatado();
    entregarA($deLaVieja, servidorDeUnidad($vieja->id, '0804444443'));
    // De Obras, aunque esté en el mismo piso: no se espera.
    equipoConstatado(['unidad_administrativa_id' => $this->obras->id]);
    // De TIC, pero en otro piso: tampoco.
    equipoConstatado(['unidad_administrativa_id' => $soporte->id, 'ubicacion_id' => $this->sanMateo->id]);

    $id = abrirConstatacion(['unidades' => [$this->tic->id]]);

    expect(codigosEsperados($id))->toBe(collect([$deSoporte, $bodegaRedes, $deLaVieja])->pluck('codigo_institucional')->sort()->values()->all());
});

test('se pueden constatar varias direcciones del mismo piso a la vez; sin ninguna, el piso entero', function () {
    $legal = unidadDePrueba(['nombre' => 'Asesoría Legal', 'nivel' => 2, 'unidad_padre_id' => $this->gadpe->id]);
    $deTic = equipoConstatado(['unidad_administrativa_id' => $this->tic->id]);
    $deObras = equipoConstatado(['unidad_administrativa_id' => $this->obras->id]);
    $deLegal = equipoConstatado(['unidad_administrativa_id' => $legal->id]);
    $sinUnidad = equipoConstatado();

    $dos = abrirConstatacion(['unidades' => [$this->tic->id, $this->obras->id]]);
    $todo = abrirConstatacion(['unidades' => []]);

    expect(codigosEsperados($dos))->toBe(collect([$deTic, $deObras])->pluck('codigo_institucional')->sort()->values()->all())
        // Por nombre: el acta y la ficha las nombran en ese orden.
        ->and(collect($this->getJson("/api/v1/inventario/constataciones/{$dos}")->json('datos.unidades'))->pluck('nombre')->all())->toBe(['Dirección de Obras', 'Gestión de TIC'])
        ->and(codigosEsperados($todo))->toBe(collect([$deTic, $deObras, $deLegal, $sinUnidad])->pluck('codigo_institucional')->sort()->values()->all())
        ->and($this->getJson("/api/v1/inventario/constataciones/{$todo}")->json('datos.unidades'))->toBe([])
        // La lista también las trae.
        ->and(collect($this->getJson('/api/v1/inventario/constataciones')->json('datos'))->firstWhere('id', $dos)['unidades'])
        ->toBe([['id' => $this->obras->id, 'nombre' => 'Dirección de Obras'], ['id' => $this->tic->id, 'nombre' => 'Gestión de TIC']]);
});

test('solo se eligen direcciones activas: ni una subunidad suelta ni la institución entera', function () {
    $soporte = unidadDePrueba(['nombre' => 'Soporte Técnico', 'nivel' => 3, 'unidad_padre_id' => $this->tic->id]);
    $cerrada = unidadDePrueba(['nombre' => 'Dirección Cerrada', 'nivel' => 2, 'unidad_padre_id' => $this->gadpe->id, 'estado' => false]);
    $abrir = fn (array $unidades) => $this->postJson('/api/v1/inventario/constataciones', [
        'nombre' => 'Piso 2, octubre de 2026', 'ubicacion_id' => $this->piso2->id, 'unidades' => $unidades,
    ]);

    foreach ([[$soporte->id], [$this->gadpe->id], [$cerrada->id], [$this->tic->id, $soporte->id]] as $unidades) {
        $abrir($unidades)->assertStatus(422)->assertJsonPath('errores.unidades.0', 'Elija solo direcciones: cada una incluye sus subunidades.');
    }
    $abrir([$this->tic->id, $this->tic->id])->assertStatus(422)->assertJsonValidationErrors(['unidades.0'], 'errores');

    expect(Constatacion::count())->toBe(0);
});

test('el acta nombra las direcciones con sus subunidades, o «Todas» si es el piso entero', function () {
    $dos = abrirConstatacion(['unidades' => [$this->tic->id, $this->obras->id]]);
    $una = abrirConstatacion(['unidades' => [$this->tic->id]]);
    $todo = abrirConstatacion();

    expect(actaDeConstatacionEnHtml($dos))->toContain('Piso 2, de Dirección de Obras y Gestión de TIC, con sus subunidades')->toContain('Unidades</td>')
        ->and(actaDeConstatacionEnHtml($una))->toContain('Piso 2, de Gestión de TIC, con sus subunidades')->toContain('Unidad</td>')
        ->and(actaDeConstatacionEnHtml($todo))->toContain('<td>Todas</td>')->not->toContain('con sus subunidades');
});

test('la migración copia la unidad de cada constatación a su lista, y al deshacerse vuelve la primera', function () {
    $id = abrirConstatacion(['unidades' => [$this->tic->id, $this->obras->id]]);
    $primera = DB::table('constatacion_unidades')->where('constatacion_id', $id)->orderBy('id')->value('unidad_administrativa_id');
    $migracion = require database_path('migrations/2027_01_29_000000_constatacion_por_unidades.php');

    $migracion->down();
    expect(Schema::hasTable('constatacion_unidades'))->toBeFalse()
        ->and(DB::table('constataciones')->where('id', $id)->value('unidad_administrativa_id'))->toBe($primera);

    $migracion->up();
    expect(Schema::hasColumn('constataciones', 'unidad_administrativa_id'))->toBeFalse()
        ->and(DB::table('constatacion_unidades')->where('constatacion_id', $id)->pluck('unidad_administrativa_id')->all())->toBe([$primera]);
});

// ── Activos Fijos y Bodega (5.2b, P13) ─────────────────────────────────────

/** El jefe de Activos Fijos y Bodega en el organigrama: el titular con contrato vigente sobre el puesto de jefatura. */
function jefeDeActivosFijosDePrueba(Puesto $puesto, string $apellido, string $cedula): ContratoServidor
{
    $s = Servidor::create([
        'cedula' => $cedula, 'nombre' => 'Jefe', 'apellido' => $apellido,
        'unidad_administrativa_id' => $puesto->unidad_administrativa_id, 'regimen_laboral' => RegimenLaboral::LOSEP, 'estado' => true,
    ]);

    return ContratoServidor::create([
        'servidor_id' => $s->id, 'tipo_nombramiento' => 'nombramiento_permanente', 'unidad_administrativa_id' => $puesto->unidad_administrativa_id,
        'puesto_id' => $puesto->id, 'fecha_inicio' => '2024-01-02', 'estado' => 'vigente',
    ]);
}

/** El acta, en HTML, con los mismos datos con los que la ruta armó el PDF. */
function actaDeConstatacionEnHtml(int $id): string
{
    $datos = null;
    View::composer('pdf.inventario.acta-constatacion', function ($vista) use (&$datos) {
        $datos ??= $vista->getData();
    });
    test()->get("/api/v1/inventario/constataciones/{$id}/acta")->assertOk();

    return view('pdf.inventario.acta-constatacion', $datos)->render();
}

test('se abre con o sin Activos Fijos y Bodega, y la marca solo cambia mientras está en curso', function () {
    $sin = abrirConstatacion();
    $con = abrirConstatacion(['participa_activos_fijos' => true]);

    $this->getJson("/api/v1/inventario/constataciones/{$sin}")->assertOk()
        ->assertJsonPath('datos.participa_activos_fijos', false)->assertJsonPath('datos.firmante_activos_fijos', null);
    $this->getJson("/api/v1/inventario/constataciones/{$con}")->assertOk()
        ->assertJsonPath('datos.participa_activos_fijos', true)->assertJsonPath('datos.firmante_activos_fijos.sellado', false);
    expect(collect($this->getJson('/api/v1/inventario/constataciones')->json('datos'))->pluck('participa_activos_fijos', 'id')->all())
        ->toBe([$con => true, $sin => false]);

    // En curso se corrige; el auditor no.
    $this->patchJson("/api/v1/inventario/constataciones/{$sin}/activos-fijos", ['participa_activos_fijos' => true])->assertOk()
        ->assertJsonPath('datos.participa_activos_fijos', true);
    $this->patchJson("/api/v1/inventario/constataciones/{$sin}/activos-fijos", [])->assertStatus(422)
        ->assertJsonValidationErrors('participa_activos_fijos', 'errores');
    $this->actingAs($this->auditor, 'sanctum')
        ->patchJson("/api/v1/inventario/constataciones/{$sin}/activos-fijos", ['participa_activos_fijos' => false])->assertForbidden();

    // Cerrada, ya no.
    $this->actingAs($this->tecnico, 'sanctum')->postJson("/api/v1/inventario/constataciones/{$con}/cerrar")->assertOk();
    $this->patchJson("/api/v1/inventario/constataciones/{$con}/activos-fijos", ['participa_activos_fijos' => false])->assertStatus(422)
        ->assertJsonPath('mensaje', 'La constatación ya está cerrada: no se puede modificar.');
    expect(Constatacion::find($con)->participa_activos_fijos)->toBeTrue();
});

test('quien firma por Activos Fijos y Bodega queda sellado al cerrar, aunque después cambie el jefe', function () {
    $unidad = unidadDePrueba(['codigo' => 'AFB-01', 'nombre' => 'Activos Fijos y Bodega']);
    config(['inventario.unidad_activos_fijos_codigo' => 'AFB-01']);
    $puesto = puestoJefeDePrueba($unidad, 'Jefe de Activos Fijos y Bodega');
    $saliente = jefeDeActivosFijosDePrueba($puesto, 'Cortez', '0805550001');

    $cerrada = abrirConstatacion(['participa_activos_fijos' => true]);
    $abierta = abrirConstatacion(['participa_activos_fijos' => true]);
    $this->getJson("/api/v1/inventario/constataciones/{$cerrada}")
        ->assertJsonPath('datos.firmante_activos_fijos', ['nombre' => 'Jefe Cortez', 'cargo' => 'Jefe de Activos Fijos y Bodega', 'sellado' => false]);
    $this->postJson("/api/v1/inventario/constataciones/{$cerrada}/cerrar")->assertOk();

    // Cambia el jefe: la cerrada conserva al de su cierre; la que sigue en curso ya muestra al nuevo.
    $saliente->update(['estado' => 'terminado', 'fecha_fin' => now()->toDateString()]);
    jefeDeActivosFijosDePrueba($puesto, 'Valencia', '0805550002');

    $this->getJson("/api/v1/inventario/constataciones/{$cerrada}")
        ->assertJsonPath('datos.firmante_activos_fijos', ['nombre' => 'Jefe Cortez', 'cargo' => 'Jefe de Activos Fijos y Bodega', 'sellado' => true]);
    $this->getJson("/api/v1/inventario/constataciones/{$abierta}")
        ->assertJsonPath('datos.firmante_activos_fijos.nombre', 'Jefe Valencia');
    expect(actaDeConstatacionEnHtml($cerrada))->toContain('Jefe Cortez')->not->toContain('Jefe Valencia');
});

test('el acta lleva dos firmas, o tres cuando participa Activos Fijos y Bodega', function () {
    $sin = abrirConstatacion();
    $this->postJson("/api/v1/inventario/constataciones/{$sin}/cerrar")->assertOk();
    // Sin la unidad en el organigrama (o con el puesto vacante) sale el cargo, y se firma a mano.
    config(['inventario.unidad_activos_fijos_codigo' => 'SIN-UNIDAD']);
    $con = abrirConstatacion(['participa_activos_fijos' => true]);
    $this->postJson("/api/v1/inventario/constataciones/{$con}/cerrar")->assertOk();

    $html = actaDeConstatacionEnHtml($sin);
    expect(substr_count($html, 'class="firma-rotulo"'))->toBe(2)
        ->and($html)->not->toContain('Activos Fijos');

    $html = actaDeConstatacionEnHtml($con);
    expect(substr_count($html, 'class="firma-rotulo"'))->toBe(3)
        ->and($html)->toContain('con la participación de la Unidad de Activos Fijos y Bodega')
        ->toContain('Por Activos Fijos y Bodega')
        ->toContain('Responsable de Activos Fijos y Bodega');
    expect(Constatacion::find($con)->firmante_activos_fijos)
        ->toBe(['nombre' => null, 'cargo' => 'Responsable de Activos Fijos y Bodega']);
});
