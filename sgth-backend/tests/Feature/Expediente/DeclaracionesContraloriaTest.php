<?php

use App\Enums\TipoNombramiento;
use App\Models\Expediente\DeclaracionJuramentada;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

uses(Tests\TestCase::class, RefreshDatabase::class);

/*
 * «Declaraciones juramentadas»: las de todos los servidores y el archivo para
 * la Contraloría (docs/diseno-declaraciones-juramentadas.md, PR 1). Los envíos
 * se prueban en EnviosDeclaracionesTest.
 */

beforeEach(fn () => prepararDeclaraciones($this));

/** Los avisos de cada fila de la revisión, por el código de su declaración. */
function avisosDeLaRevision(object $prueba, string $hasta = '2026-01-31'): array
{
    return collect($prueba->getJson(RUTA_DECLARACIONES."/revision?hasta={$hasta}")->assertOk()->json('datos'))
        ->mapWithKeys(fn (array $f) => [$f['codigo_barras'] => array_column($f['avisos'], 'codigo')])
        ->all();
}

// ── El vínculo de cada declaración ────────────────────────────────────

test('al cambiar de vínculo, el fin sale con el que terminó y el inicio con el nuevo', function () {
    $ana = declaranteDePrueba($this, 'Alvarado');
    vinculoDeclaradoDePrueba($this, $ana, 'servicios_ocasionales', 'Asistente', '2025-01-01', '2025-12-31');
    vinculoDeclaradoDePrueba($this, $ana, 'nombramiento_provisional', 'Analista', '2026-01-02');

    // El inicio se presentó antes de entrar, y el fin, días después de cambiar.
    declaracionDePrueba($ana, 'inicio_gestion', '2025-12-30', '10000001');
    declaracionDePrueba($ana, 'fin_gestion', '2026-01-10', '10000002');
    declaracionDePrueba($ana, 'periodica', '2026-01-20', '10000003');

    expect(array_map(fn (array $l) => array_slice($l, 3), lineasDelArchivo($this, '2025-12-01')))->toBe([
        ['PROVISIONAL', '', 'INICIO DE GESTION', 'ANALISTA', '10000001'],
        ['', 'SERVICIOS OCASIONALES', 'FIN DE GESTION', 'ASISTENTE', '10000002'],
        ['PROVISIONAL', '', 'PERIODICA', 'ANALISTA', '10000003'],
    ]);
});

test('el fin de gestión de quien aún figura vigente no se va a un vínculo de hace años', function () {
    $ana = declaranteDePrueba($this, 'Alvarado');
    vinculoDeclaradoDePrueba($this, $ana, 'servicios_ocasionales', 'Asistente', '2020-01-01', '2021-12-31');
    vinculoDeclaradoDePrueba($this, $ana, 'nombramiento_permanente', 'Analista', '2022-01-03');
    declaracionDePrueba($ana, 'fin_gestion', '2026-01-10', '10000001');

    expect(lineasDelArchivo($this)[0][3])->toBe('PERMANENTE');
});

test('un vínculo cancelado no cuenta', function () {
    $ana = declaranteDePrueba($this, 'Alvarado');
    vinculoDeclaradoDePrueba($this, $ana, 'servicios_ocasionales', 'Asistente', '2026-01-05');
    vinculoDeclaradoDePrueba($this, $ana, 'nombramiento_permanente', 'Analista', '2026-01-10', null, 'cancelado');
    declaracionDePrueba($ana, 'inicio_gestion', '2026-01-10', '10000001');

    expect(lineasDelArchivo($this)[0][4])->toBe('SERVICIOS OCASIONALES');
});

test('si Talento Humano elige otro vínculo, manda el elegido', function () {
    $ana = declaranteDePrueba($this, 'Alvarado');
    $anterior = vinculoDeclaradoDePrueba($this, $ana, 'servicios_ocasionales', 'Asistente', '2024-01-01', '2024-12-31');
    vinculoDeclaradoDePrueba($this, $ana, 'nombramiento_permanente', 'Analista', '2025-01-02');
    declaracionDePrueba($ana, 'fin_gestion', '2026-01-10', '10000001', ['contrato_id' => $anterior->id]);

    expect(array_slice(lineasDelArchivo($this)[0], 3, 4))
        ->toBe(['', 'SERVICIOS OCASIONALES', 'FIN DE GESTION', 'ASISTENTE']);
});

test('cada modalidad va en su campo, con el texto de la Contraloría', function (string $modalidad, string $nombramiento, string $contrato) {
    $ana = declaranteDePrueba($this, 'Alvarado');
    vinculoDeclaradoDePrueba($this, $ana, $modalidad, 'Analista', '2026-01-02');
    declaracionDePrueba($ana, 'inicio_gestion', '2026-01-05', '10000001');

    expect(array_slice(lineasDelArchivo($this)[0], 3, 2))->toBe([$nombramiento, $contrato]);
})->with([
    ['nombramiento_permanente', 'PERMANENTE', ''],
    ['nombramiento_provisional', 'PROVISIONAL', ''],
    ['libre_nombramiento_remocion', 'LIBRE NOMBRAMIENTO Y REMOCION', ''],
    ['eleccion_popular', 'PERIODO FIJO', ''],
    ['servicios_ocasionales', '', 'SERVICIOS OCASIONALES'],
    ['codigo_trabajo', '', 'CONTRATO INDIVIDUAL DE TRABAJO A TIEMPO INDEFINIDO'],
    ['servicios_profesionales', '', 'SERVICIOS PROFESIONALES'],
]);

test('la prueba de las modalidades las cubre todas', function () {
    expect(TipoNombramiento::cases())->toHaveCount(7);
});

// ── El archivo ────────────────────────────────────────────────────────

test('el archivo va por apellidos, sin encabezado ni líneas vacías y con su nombre', function () {
    foreach (['Zambrano' => '10000001', 'Alvarado' => '10000002', 'Mina' => '10000003'] as $apellido => $codigo) {
        $servidor = declaranteDePrueba($this, $apellido);
        vinculoDeclaradoDePrueba($this, $servidor, 'nombramiento_permanente', 'Analista', '2026-01-02');
        declaracionDePrueba($servidor, 'inicio_gestion', '2026-01-31', $codigo);
    }
    // Fuera por un día.
    declaracionDePrueba(declaranteDePrueba($this, 'Bone'), 'periodica', '2026-02-01', '10000004');

    $respuesta = $this->get(RUTA_DECLARACIONES.'/envios/'.generarEnvio($this).'/archivo')->assertOk();

    expect($respuesta->headers->get('Content-Disposition'))
        ->toBe('attachment; filename=declaraciones_01-01-2026_31-01-2026.txt')
        ->and($respuesta->headers->get('Content-Type'))->toBe('text/plain; charset=UTF-8')
        ->and(array_map(fn ($l) => explode('|', $l)[1], explode("\n", $respuesta->streamedContent())))
        ->toBe(['ALVARADO', 'MINA', 'ZAMBRANO']);
});

test('nada de lo escrito en una ficha parte la línea', function () {
    $ana = declaranteDePrueba($this, 'Ibáñez  De la', "Ana\tMaría");
    vinculoDeclaradoDePrueba($this, $ana, 'nombramiento_permanente', 'Analista | Jefe  de área', '2026-01-02');
    declaracionDePrueba($ana, 'inicio_gestion', '2026-01-05', '10000001');

    expect(lineasDelArchivo($this)[0])->toBe([
        $ana->cedula, 'IBÁÑEZ DE LA', 'ANA MARÍA', 'PERMANENTE', '', 'INICIO DE GESTION', 'ANALISTA JEFE DE ÁREA', '10000001',
    ]);
});

test('más declaraciones no hacen más consultas', function () {
    $consultas = function (): int {
        DB::enableQueryLog();
        DB::flushQueryLog();
        $envio = generarEnvio($this);
        textoDelEnvio($this, $envio);
        $this->getJson(RUTA_DECLARACIONES.'?per_page=100&vinculo=nombramiento_permanente')->assertOk();
        // Descartado, sus declaraciones vuelven para la siguiente medida.
        $this->deleteJson(RUTA_DECLARACIONES."/envios/{$envio}")->assertOk();

        return count(DB::getQueryLog());
    };
    $registrar = function (int $cuantas, int $desde): void {
        for ($i = 0; $i < $cuantas; $i++) {
            $servidor = declaranteDePrueba($this, "Apellido{$i}");
            vinculoDeclaradoDePrueba($this, $servidor, 'nombramiento_permanente', 'Analista', '2026-01-02');
            declaracionDePrueba($servidor, 'inicio_gestion', '2026-01-05', (string) ($desde + $i));
        }
    };

    $registrar(3, 10000000);
    $consultas(); // La primera llena la caché de permisos.
    $conPocas = $consultas();
    $registrar(40, 20000000);

    expect($consultas())->toBe($conPocas);
});

// ── La revisión previa ────────────────────────────────────────────────

test('la revisión no avisa de una fila que está bien', function () {
    $ana = declaranteDePrueba($this, 'Alvarado');
    vinculoDeclaradoDePrueba($this, $ana, 'nombramiento_permanente', 'Analista', '2026-01-02');
    declaracionDePrueba($ana, 'inicio_gestion', '2026-01-05', '10000001');

    expect(avisosDeLaRevision($this))->toBe(['10000001' => []]);
});

test('la revisión avisa de la cédula, del código y del vínculo que falta', function () {
    declaracionDePrueba(declaranteDePrueba($this, 'Alvarado', cedula: '1111111111'), 'inicio_gestion', '2026-01-05', '1000001');
    declaracionDePrueba(declaranteDePrueba($this, 'Bone', cedula: '123'), 'inicio_gestion', '2026-01-05', 'AB-00001');

    expect(avisosDeLaRevision($this))->toBe([
        '1000001'  => ['cedula', 'codigo', 'vinculo'],
        'AB-00001' => ['cedula', 'codigo', 'vinculo'],
    ]);

    $textos = array_column($this->getJson(RUTA_DECLARACIONES.'/revision?hasta=2026-01-31')->json('datos.0.avisos'), 'texto');
    expect($textos[1])->toBe('El código tiene 7 dígitos. Lo habitual son 8.');
});

test('la revisión avisa del código que ya está en otro servidor, y dice en cuál', function () {
    foreach (['Bone' => '2025-06-01', 'Alvarado' => '2026-01-05'] as $apellido => $fecha) {
        $servidor = declaranteDePrueba($this, $apellido);
        vinculoDeclaradoDePrueba($this, $servidor, 'nombramiento_permanente', 'Analista', '2025-01-02');
        $suyas[$apellido] = declaracionDePrueba($servidor, 'periodica', $fecha, '10000001');
    }
    // Ya informada, no entra en el archivo: el código se busca en toda la institución.
    informarDePrueba($this, $suyas['Bone'], '2025-07-05');

    $this->getJson(RUTA_DECLARACIONES.'/revision?hasta=2026-01-31')
        ->assertOk()
        ->assertJsonCount(1, 'datos')
        ->assertJsonPath('datos.0.avisos.0.codigo', 'repetido')
        ->assertJsonPath('datos.0.avisos.0.texto', 'El mismo código está en la declaración de Bone Ana.');
});

test('la revisión avisa de dos iguales del mismo vínculo, y no de fin e inicio al cambiar', function () {
    $ana = declaranteDePrueba($this, 'Alvarado');
    vinculoDeclaradoDePrueba($this, $ana, 'servicios_ocasionales', 'Asistente', '2025-01-01', '2025-12-31');
    vinculoDeclaradoDePrueba($this, $ana, 'nombramiento_provisional', 'Analista', '2026-01-02');
    declaracionDePrueba($ana, 'fin_gestion', '2026-01-10', '10000001');
    declaracionDePrueba($ana, 'inicio_gestion', '2026-01-10', '10000002');
    // El inicio del vínculo anterior, el año pasado: es de otro vínculo.
    informarDePrueba($this, declaracionDePrueba($ana, 'inicio_gestion', '2025-01-10', '10000003'), '2025-02-05');

    expect(avisosDeLaRevision($this))->toBe(['10000001' => [], '10000002' => []]);

    declaracionDePrueba($ana, 'inicio_gestion', '2026-01-12', '10000004');

    expect(avisosDeLaRevision($this))
        ->toBe(['10000001' => [], '10000002' => ['duplicado'], '10000004' => ['duplicado']]);
});

// ── El listado ────────────────────────────────────────────────────────

test('el listado filtra por fechas, tipo, vínculo y texto, y resume por tipo', function () {
    $ana = declaranteDePrueba($this, 'Alvarado', 'Ana');
    vinculoDeclaradoDePrueba($this, $ana, 'nombramiento_permanente', 'Analista', '2025-01-02');
    declaracionDePrueba($ana, 'periodica', '2026-01-05', '10000001');
    $luis = declaranteDePrueba($this, 'Bone', 'Luis');
    vinculoDeclaradoDePrueba($this, $luis, 'servicios_profesionales', 'Técnico', '2026-01-02');
    declaracionDePrueba($luis, 'inicio_gestion', '2026-01-08', '10000002');
    declaracionDePrueba($luis, 'periodica', '2026-02-08', '20000003');

    $codigos = fn (string $filtros) => $this->getJson(RUTA_DECLARACIONES."?{$filtros}")
        ->assertOk()->json('datos.*.codigo_barras');

    expect($codigos(''))->toBe(['20000003', '10000002', '10000001'])
        ->and($codigos('desde=2026-01-01&hasta=2026-01-31'))->toBe(['10000002', '10000001'])
        ->and($codigos('tipo=periodica'))->toBe(['20000003', '10000001'])
        ->and($codigos('vinculo=servicios_profesionales'))->toBe(['20000003', '10000002'])
        ->and($codigos('buscar=bone luis'))->toBe(['20000003', '10000002'])
        ->and($codigos('buscar=2000'))->toBe(['20000003'])
        ->and($codigos('buscar='.$ana->cedula))->toBe(['10000001']);

    $this->getJson(RUTA_DECLARACIONES.'?tipo=periodica&per_page=1')
        ->assertOk()
        ->assertJsonPath('meta.total', 2)
        ->assertJsonPath('datos.0.servidor.nombre', 'Bone Luis')
        ->assertJsonPath('datos.0.informa', ['nombramiento' => '', 'contrato' => 'SERVICIOS PROFESIONALES', 'cargo' => 'TÉCNICO'])
        ->assertJsonMissingPath('datos.0.avisos');

    // El resumen no mira el filtro del tipo.
    $this->getJson(RUTA_DECLARACIONES.'/resumen?desde=2026-01-01&hasta=2026-01-31&tipo=periodica')
        ->assertOk()
        ->assertJsonPath('datos', ['total' => 2, 'inicio_gestion' => 1, 'periodica' => 1, 'fin_gestion' => 0]);
});

test('un rango al revés es un 422', function () {
    $this->getJson(RUTA_DECLARACIONES.'?desde=2026-02-01&hasta=2026-01-01')
        ->assertUnprocessable()
        ->assertJsonStructure(['errores' => ['hasta']]);
});

test('sin el permiso del expediente no se ve ni se descarga', function () {
    Role::firstOrCreate(['name' => 'servidor', 'guard_name' => 'sanctum']);
    $otro = User::factory()->create();
    $otro->assignRole('servidor');
    $this->actingAs($otro, 'sanctum');

    foreach (['', '/resumen', '/revision?hasta=2026-01-31', '/envios'] as $ruta) {
        $this->getJson(RUTA_DECLARACIONES.$ruta)->assertForbidden();
    }
});

// ── Registrar ─────────────────────────────────────────────────────────

test('el formulario sabe con qué vínculo se informará y cuáles puede elegir', function () {
    $ana = declaranteDePrueba($this, 'Alvarado');
    $anterior = vinculoDeclaradoDePrueba($this, $ana, 'servicios_ocasionales', 'Asistente', '2025-01-01', '2025-12-31');
    $nuevo = vinculoDeclaradoDePrueba($this, $ana, 'eleccion_popular', 'Analista', '2026-01-02');
    $ruta = "/api/v1/expediente/servidores/{$ana->id}/declaraciones-juramentadas/vinculos";

    $this->getJson("{$ruta}?tipo_declaracion=fin_gestion&fecha_declaracion=2026-01-10")
        ->assertOk()
        ->assertJsonPath('datos.propuesto_id', $anterior->id)
        ->assertJsonPath('datos.vinculos.*.id', [$nuevo->id, $anterior->id])
        ->assertJsonPath('datos.vinculos.0.nivel_jerarquico_superior', true)
        ->assertJsonPath('datos.vinculos.1.nivel_jerarquico_superior', false)
        ->assertJsonPath('datos.vinculos.1.cargo', 'Asistente');

    $this->getJson("{$ruta}?tipo_declaracion=inicio_gestion&fecha_declaracion=2026-01-10")
        ->assertOk()->assertJsonPath('datos.propuesto_id', $nuevo->id);
});

test('se guarda el vínculo elegido y si es persona expuesta, y se pueden quitar', function () {
    $ana = declaranteDePrueba($this, 'Alvarado');
    $vinculo = vinculoDeclaradoDePrueba($this, $ana, 'nombramiento_permanente', 'Analista', '2025-01-02');
    $ajeno = vinculoDeclaradoDePrueba($this, declaranteDePrueba($this, 'Bone'), 'nombramiento_permanente', 'Analista', '2025-01-02');
    $ruta = "/api/v1/expediente/servidores/{$ana->id}/declaraciones-juramentadas";
    $datos = ['tipo_declaracion' => 'periodica', 'fecha_declaracion' => '2026-01-05', 'codigo_barras' => ' 1000 0001 '];

    $this->postJson($ruta, [...$datos, 'contrato_id' => $ajeno->id])
        ->assertUnprocessable()
        ->assertJsonPath('errores.contrato_id.0', 'Ese vínculo no es de este servidor.');

    // Como llega de un formulario con archivo: todo es texto.
    $id = $this->post($ruta, [...$datos, 'contrato_id' => (string) $vinculo->id, 'persona_expuesta' => '1'], ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('datos.codigo_barras', '10000001')
        ->json('datos.id');

    expect(DeclaracionJuramentada::find($id))
        ->contrato_id->toBe($vinculo->id)
        ->persona_expuesta->toBeTrue();

    $this->post("{$ruta}/{$id}", [...$datos, '_method' => 'PUT', 'contrato_id' => '', 'persona_expuesta' => ''], ['Accept' => 'application/json'])
        ->assertOk();

    expect(DeclaracionJuramentada::find($id))->contrato_id->toBeNull()->persona_expuesta->toBeNull();

    // El cambio deja rastro.
    $rastro = Activity::where('subject_type', (new DeclaracionJuramentada)->getMorphClass())
        ->where('subject_id', $id)->where('event', 'updated')->sole();
    expect($rastro->properties['old']['persona_expuesta'])->toBeTrue()
        ->and($rastro->causer_id)->toBe($this->uath->id);
});

test('un código que ya tiene otro servidor no se registra, y se dice quién lo tiene', function () {
    $luis = declaranteDePrueba($this, 'Bone', 'Luis');
    $suya = declaracionDePrueba($luis, 'periodica', '2025-06-01', '10000001');
    $ana = declaranteDePrueba($this, 'Alvarado');
    $ruta = "/api/v1/expediente/servidores/{$ana->id}/declaraciones-juramentadas";
    $datos = ['tipo_declaracion' => 'periodica', 'fecha_declaracion' => '2026-01-05', 'codigo_barras' => '10000001'];

    $this->postJson($ruta, $datos)
        ->assertUnprocessable()
        ->assertJsonPath('errores.codigo_barras.0', "Ese código ya está en la declaración de Bone Luis (cédula {$luis->cedula}). Revise cuál de las dos lo tiene bien.");

    // Corregida la otra, el código queda libre; y editar la propia no choca consigo misma.
    $suya->update(['codigo_barras' => '10000009']);
    $id = $this->postJson($ruta, $datos)->assertCreated()->json('datos.id');
    $this->putJson("{$ruta}/{$id}", $datos)->assertOk();
    $this->postJson($ruta, $datos)
        ->assertUnprocessable()
        ->assertJsonPath('errores.codigo_barras.0', 'Ese código de barras ya está registrado en este expediente.');
});
