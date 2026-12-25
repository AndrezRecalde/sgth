<?php

use App\Models\Expediente\Desvinculacion;
use App\Models\Expediente\DesvinculacionPaso;
use App\Models\Expediente\MovimientoPersonal;
use App\Models\User;
use Database\Seeders\FeriadoInstitucionalSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(Tests\TestCase::class, RefreshDatabase::class);

/*
 * «Por presentar»: quién debería tener una declaración y no la tiene, por mes, y
 * el aviso de lo que falta por informar en el Inicio de Talento Humano
 * (docs/diseno-declaraciones-juramentadas.md, 4.5 y 4.6).
 */

beforeEach(function () {
    prepararDeclaraciones($this);
    $this->travelTo(now()->setDate(2026, 2, 5)->setTime(9, 0));
});

/** Las filas de ese mes, como «Apellido tipo límite». */
function porPresentar(object $prueba, string $mes = '2026-01'): array
{
    return array_map(
        fn (array $f) => explode(' ', $f['servidor']['nombre'])[0]." {$f['tipo_declaracion']} {$f['limite']}",
        $prueba->getJson(RUTA_DECLARACIONES."/por-presentar?mes={$mes}")->assertOk()->json('datos'),
    );
}

/** El desenlace de la salida, con su paso «Declaración» en «no aplica». */
function declaracionNoAplica(object $prueba, int $servidorId, int $contratoId, ?User $quien): void
{
    $cierre = MovimientoPersonal::create([
        'servidor_id' => $servidorId, 'tipo_movimiento' => 'cesacion_funciones', 'estado' => 'registrada',
        'descripcion' => 'Cese de prueba.', 'fecha_efectiva' => '2026-01-15',
    ]);
    Desvinculacion::create([
        'servidor_id' => $servidorId, 'contrato_id' => $contratoId, 'movimiento_cierre_id' => $cierre->id,
        'fecha_salida' => '2026-01-15', 'estado' => Desvinculacion::ABIERTA,
    ])->pasos()->create([
        'paso' => 'declaracion', 'estado' => DesvinculacionPaso::NO_APLICA, 'nota' => 'De prueba.', 'registrado_por' => $quien?->id,
    ]);
}

// ── Inicio y fin de gestión ───────────────────────────────────────────

test('pide el inicio a quien entró ese mes y no lo tiene, con el día del ingreso como límite', function () {
    $falta = declaranteDePrueba($this, 'Falta');
    $vinculo = vinculoDeclaradoDePrueba($this, $falta, 'nombramiento_provisional', 'Analista', '2026-01-12');
    $cumplio = declaranteDePrueba($this, 'Cumplio');
    vinculoDeclaradoDePrueba($this, $cumplio, 'codigo_trabajo', 'Auxiliar', '2026-01-02');
    // La presentó antes de entrar.
    declaracionDePrueba($cumplio, 'inicio_gestion', '2025-12-30', '10000001');
    vinculoDeclaradoDePrueba($this, declaranteDePrueba($this, 'Antiguo'), 'nombramiento_permanente', 'Analista', '2025-12-31');

    $this->getJson(RUTA_DECLARACIONES.'/por-presentar?mes=2026-01')->assertOk()
        ->assertJsonCount(1, 'datos')
        ->assertJsonPath('datos.0', [
            'id' => "inicio_gestion-{$vinculo->id}",
            'servidor' => ['id' => $falta->id, 'nombre' => 'Falta Ana', 'cedula' => $falta->cedula],
            'tipo_declaracion' => 'inicio_gestion',
            'contrato_id' => $vinculo->id,
            'vinculo' => 'Nombramiento Provisional',
            'cargo' => 'Analista',
            'fecha' => '2026-01-12',
            'limite' => '2026-01-12',
            'dias_restantes' => -24,
        ]);
});

test('el inicio se pide antes del ingreso; el fin, solo cuando el vínculo ya terminó', function () {
    vinculoDeclaradoDePrueba($this, declaranteDePrueba($this, 'Entrara'), 'nombramiento_provisional', 'Analista', '2026-02-16');
    vinculoDeclaradoDePrueba($this, declaranteDePrueba($this, 'Sigue'), 'servicios_ocasionales', 'Analista', '2025-02-20', '2026-02-20', 'vigente');

    expect(porPresentar($this, '2026-02'))->toBe(['Entrara inicio_gestion 2026-02-16']);

    $this->travelTo(now()->setDate(2026, 2, 20));
    expect(porPresentar($this, '2026-02'))->toBe([
        'Entrara inicio_gestion 2026-02-16', 'Sigue fin_gestion 2026-03-20',
    ]);
});

test('el fin de gestión vence a los 20 días hábiles, sin contar los feriados', function () {
    $this->seed(FeriadoInstitucionalSeeder::class);
    // Con Carnaval en medio, el 16 y el 17 de febrero.
    vinculoDeclaradoDePrueba($this, declaranteDePrueba($this, 'Carnaval'), 'nombramiento_provisional', 'Analista', '2025-01-02', '2026-02-05');
    vinculoDeclaradoDePrueba($this, declaranteDePrueba($this, 'Enero'), 'nombramiento_provisional', 'Analista', '2025-01-02', '2026-01-05');

    expect(porPresentar($this, '2026-02'))->toBe(['Carnaval fin_gestion 2026-03-09'])
        ->and(porPresentar($this))->toBe(['Enero fin_gestion 2026-02-02']);
});

test('quien cambia de contrato a nombramiento presenta el fin de uno y el inicio del otro', function () {
    $servidor = declaranteDePrueba($this, 'Cambia');
    $antes = vinculoDeclaradoDePrueba($this, $servidor, 'servicios_ocasionales', 'Asistente', '2025-01-02', '2026-01-04', 'terminado');
    vinculoDeclaradoDePrueba($this, $servidor, 'nombramiento_provisional', 'Analista', '2026-01-05');

    expect(porPresentar($this))->toBe(['Cambia inicio_gestion 2026-01-05', 'Cambia fin_gestion 2026-01-30']);

    // Cada una resuelve la suya, y no la otra.
    declaracionDePrueba($servidor, 'inicio_gestion', '2026-01-06', '10000001');
    expect(porPresentar($this))->toBe(['Cambia fin_gestion 2026-01-30']);

    // Muy tarde, la regla ya no la atribuye al contrato anterior: hay que decirlo.
    $this->travelTo(now()->setDate(2026, 6, 1));
    $tarde = declaracionDePrueba($servidor, 'fin_gestion', '2026-05-20', '10000002');
    expect(porPresentar($this))->toBe(['Cambia fin_gestion 2026-01-30']);
    $tarde->update(['contrato_id' => $antes->id]);
    expect(porPresentar($this))->toBe([]);
});

test('una declaración muy anterior al ingreso es de otro vínculo y no lo cubre', function () {
    $servidor = declaranteDePrueba($this, 'Reingresa');
    vinculoDeclaradoDePrueba($this, $servidor, 'nombramiento_provisional', 'Analista', '2026-01-12');
    declaracionDePrueba($servidor, 'inicio_gestion', '2021-03-01', '10000001');

    expect(porPresentar($this))->toBe(['Reingresa inicio_gestion 2026-01-12']);
});

test('no cuenta los vínculos cancelados ni los anulados, ni las fichas eliminadas', function () {
    vinculoDeclaradoDePrueba($this, declaranteDePrueba($this, 'Cancelado'), 'nombramiento_provisional', 'Analista', '2026-01-12', null, 'cancelado');
    vinculoDeclaradoDePrueba($this, declaranteDePrueba($this, 'Anulado'), 'nombramiento_provisional', 'Analista', '2026-01-12')->delete();
    $eliminado = declaranteDePrueba($this, 'Eliminado');
    vinculoDeclaradoDePrueba($this, $eliminado, 'nombramiento_provisional', 'Analista', '2026-01-12');
    $eliminado->delete();

    expect(porPresentar($this))->toBe([]);
});

test('no pide el fin que Talento Humano marcó que no aplica; el automático de servicios profesionales, sí', function () {
    $fallecio = declaranteDePrueba($this, 'Fallecio');
    $suyo = vinculoDeclaradoDePrueba($this, $fallecio, 'nombramiento_permanente', 'Analista', '2020-01-02', '2026-01-15');
    declaracionNoAplica($this, $fallecio->id, $suyo->id, $this->uath);

    $civil = declaranteDePrueba($this, 'Civil');
    $contrato = vinculoDeclaradoDePrueba($this, $civil, 'servicios_profesionales', 'Técnico', '2025-01-02', '2026-01-15', 'terminado');
    declaracionNoAplica($this, $civil->id, $contrato->id, null);

    expect(porPresentar($this))->toBe(['Civil fin_gestion 2026-02-12']);
});

// ── La periódica ──────────────────────────────────────────────────────

test('la periódica toca a los dos años de la última de inicio o periódica', function () {
    foreach (['Inicio' => 'inicio_gestion', 'Periodica' => 'periodica', 'Salida' => 'fin_gestion'] as $apellido => $tipo) {
        $servidor = declaranteDePrueba($this, $apellido);
        vinculoDeclaradoDePrueba($this, $servidor, 'nombramiento_permanente', 'Analista', '2020-01-02');
        declaracionDePrueba($servidor, $tipo, '2024-01-20', $apellido);
    }
    // Ya presentó la siguiente.
    $alDia = declaranteDePrueba($this, 'Aldia');
    vinculoDeclaradoDePrueba($this, $alDia, 'nombramiento_permanente', 'Analista', '2020-01-02');
    declaracionDePrueba($alDia, 'periodica', '2024-01-10', '10000001');
    declaracionDePrueba($alDia, 'periodica', '2026-01-08', '10000002');

    expect(porPresentar($this))->toBe(['Inicio periodica 2026-01-20', 'Periodica periodica 2026-01-20'])
        // Se ve venir en su mes, y el del que ya cumplió se movió dos años.
        ->and(porPresentar($this, '2028-01'))->toBe(['Aldia periodica 2028-01-08']);
});

test('quien ya salió, o termina antes de cumplir los dos años, no presenta la periódica', function () {
    foreach (['Salio' => ['2025-11-30', 'terminado'], 'Termina' => ['2026-01-15', 'vigente'], 'Sigue' => ['2026-12-31', 'vigente']] as $apellido => [$hasta, $estado]) {
        $servidor = declaranteDePrueba($this, $apellido);
        vinculoDeclaradoDePrueba($this, $servidor, 'servicios_ocasionales', 'Analista', '2023-01-02', $hasta, $estado);
        declaracionDePrueba($servidor, 'periodica', '2024-01-20', $apellido);
    }

    // Quien termina el 15 presenta la de fin.
    expect(porPresentar($this))->toBe(['Sigue periodica 2026-01-20', 'Termina fin_gestion 2026-02-12']);
});

test('la del 29 de febrero vence el último día de febrero', function () {
    $servidor = declaranteDePrueba($this, 'Bisiesto');
    vinculoDeclaradoDePrueba($this, $servidor, 'nombramiento_permanente', 'Analista', '2020-01-02');
    declaracionDePrueba($servidor, 'periodica', '2024-02-29', '10000001');

    expect(porPresentar($this, '2026-02'))->toBe(['Bisiesto periodica 2026-02-28'])
        ->and(porPresentar($this, '2026-03'))->toBe([]);
});

// ── La consulta ───────────────────────────────────────────────────────

test('las ordena por su límite, exige el mes y no hace más consultas con más gente', function () {
    vinculoDeclaradoDePrueba($this, declaranteDePrueba($this, 'Zambrano'), 'nombramiento_provisional', 'Analista', '2026-01-12');
    vinculoDeclaradoDePrueba($this, declaranteDePrueba($this, 'Álava'), 'nombramiento_provisional', 'Analista', '2026-01-12');
    vinculoDeclaradoDePrueba($this, declaranteDePrueba($this, 'Mina'), 'nombramiento_provisional', 'Analista', '2026-01-05');

    $contar = function () {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $filas = porPresentar($this);
        DB::disableQueryLog();

        return [$filas, count(DB::getQueryLog())];
    };
    $contar();
    [$filas, $antes] = $contar();
    expect($filas)->toBe([
        'Mina inicio_gestion 2026-01-05', 'Álava inicio_gestion 2026-01-12', 'Zambrano inicio_gestion 2026-01-12',
    ]);

    foreach (range(1, 15) as $i) {
        vinculoDeclaradoDePrueba($this, declaranteDePrueba($this, "Otro{$i}"), 'nombramiento_provisional', 'Analista', '2026-01-20');
    }
    expect($contar()[1])->toBe($antes);

    $this->getJson(RUTA_DECLARACIONES.'/por-presentar')->assertStatus(422);
    $this->getJson(RUTA_DECLARACIONES.'/por-presentar?mes=enero')->assertStatus(422);
});

test('pide el mismo permiso que registrar una declaración', function () {
    $this->actingAs(User::factory()->create(), 'sanctum')
        ->getJson(RUTA_DECLARACIONES.'/por-presentar?mes=2026-01')->assertForbidden();
});

// ── El aviso del Inicio ───────────────────────────────────────────────

/** La fila del Inicio de Talento Humano, o null si no sale. */
function avisoDeDeclaraciones(object $prueba): ?array
{
    return collect($prueba->getJson('/api/v1/sgth/inicio')->assertOk()->json('datos.por_atender'))
        ->firstWhere('clave', 'declaraciones_por_informar');
}

test('del 1 al 10 el Inicio cuenta las del mes anterior por informar, hasta que el archivo se marca como subido', function () {
    declaracionesDePrueba($this, '2026-01-20', '10000001', '10000002');
    declaracionesDePrueba($this, '2025-11-03', '9000001');
    declaracionesDePrueba($this, '2026-02-02', '20000001');
    vinculoDeclaradoDePrueba($this, declaranteDePrueba($this, 'Falta'), 'nombramiento_provisional', 'Analista', '2026-01-12');

    $fila = [
        'grupo' => 'expediente', 'clave' => 'declaraciones_por_informar', 'total' => 3, 'periodo' => '2026-01',
        'desde' => '2025-11-03', 'en_archivo' => 0, 'sin_presentar' => 1, 'limite' => '2026-02-10',
    ];
    expect(avisoDeDeclaraciones($this))->toBe($fila);

    // Generarlo no es subirlo.
    $envio = generarEnvio($this);
    expect(avisoDeDeclaraciones($this))->toBe([...$fila, 'desde' => null, 'en_archivo' => 3]);

    $this->putJson(RUTA_DECLARACIONES."/envios/{$envio}/subido", ['subido_en' => '2026-02-05'])->assertOk();
    expect(avisoDeDeclaraciones($this))->toBe([...$fila, 'total' => 0, 'desde' => null]);
});

test('después del 10 el aviso sale solo si queda alguna sin informar', function () {
    $this->travelTo(now()->setDate(2026, 2, 11));
    expect(avisoDeDeclaraciones($this))->toBeNull();

    declaracionesDePrueba($this, '2026-02-03', '20000001');
    expect(avisoDeDeclaraciones($this))->toBeNull();

    declaracionesDePrueba($this, '2026-01-20', '10000001');
    expect(avisoDeDeclaraciones($this))->toMatchArray(['total' => 1, 'periodo' => '2026-01', 'limite' => '2026-02-10']);
});

test('el 31 de marzo el mes anterior es febrero', function () {
    $this->travelTo(now()->setDate(2026, 3, 31));
    declaracionesDePrueba($this, '2026-02-10', '20000001');

    expect(avisoDeDeclaraciones($this))->toMatchArray(['total' => 1, 'periodo' => '2026-02']);
});
