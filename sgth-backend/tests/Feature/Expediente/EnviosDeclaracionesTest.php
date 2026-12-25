<?php

use App\Models\Expediente\DeclaracionJuramentada;
use App\Models\Expediente\EnvioDeclaraciones;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

uses(Tests\TestCase::class, RefreshDatabase::class);

/*
 * «Envíos»: qué declaraciones llevó cada archivo para la Contraloría y si ya se
 * subió (docs/diseno-declaraciones-juramentadas.md, 4.4).
 */

const RUTA_ENVIOS = RUTA_DECLARACIONES.'/envios';

beforeEach(fn () => prepararDeclaraciones($this));

/** Los códigos que siguen por informar hasta fin de enero. */
function porInformar(object $prueba, string $hasta = '2026-01-31'): array
{
    return $prueba->getJson(RUTA_DECLARACIONES."/revision?hasta={$hasta}")->assertOk()->json('datos.*.codigo_barras');
}

/** Los códigos del listado en ese estado. */
function enEstado(object $prueba, string $estado): array
{
    return $prueba->getJson(RUTA_DECLARACIONES."?estado={$estado}")->assertOk()->json('datos.*.codigo_barras');
}

// ── Generar ───────────────────────────────────────────────────────────

test('al generar el archivo, sus declaraciones salen de lo que falta por informar', function () {
    declaracionesDePrueba($this, '2026-01-05', '10000001', '10000002');
    declaracionesDePrueba($this, '2026-02-05', '20000001');

    $envio = generarEnvio($this);

    expect(porInformar($this))->toBe([])
        ->and(porInformar($this, '2026-02-28'))->toBe(['20000001'])
        ->and(enEstado($this, 'en_archivo'))->toBe(['10000002', '10000001'])
        ->and(enEstado($this, 'por_informar'))->toBe(['20000001'])
        ->and(enEstado($this, 'informada'))->toBe([]);

    $this->getJson(RUTA_ENVIOS)->assertOk()->assertJsonCount(1, 'datos')
        ->assertJsonPath('datos.0.id', $envio)
        ->assertJsonPath('datos.0.desde', '2026-01-01')
        ->assertJsonPath('datos.0.hasta', '2026-01-31')
        ->assertJsonPath('datos.0.filas', 2)
        ->assertJsonPath('datos.0.nombre_archivo', 'declaraciones_01-01-2026_31-01-2026.txt')
        ->assertJsonPath('datos.0.generado_por', $this->uath->nombre_completo)
        ->assertJsonPath('datos.0.subido_en', null);
});

test('una registrada tarde, de un mes ya informado, entra en el siguiente archivo', function () {
    declaracionesDePrueba($this, '2026-01-05', '10000001');
    generarEnvio($this);

    // Su constancia llegó en febrero, con la fecha de enero.
    declaracionesDePrueba($this, '2026-01-20', '10000002');
    declaracionesDePrueba($this, '2026-02-10', '20000001');

    expect(array_column(lineasDelArchivo($this, '2026-02-01', '2026-02-28'), 7))->toBe(['10000002', '20000001']);
});

test('las que se dejan fuera siguen por informar', function () {
    [, $dentro] = declaracionesDePrueba($this, '2026-01-05', '10000001', '10000002');

    $envio = generarEnvio($this, ids: [$dentro->id]);

    expect(explode('|', textoDelEnvio($this, $envio))[7])->toBe('10000002')
        ->and(porInformar($this))->toBe(['10000001']);
});

test('el archivo guardado es el que se generó, aunque después cambie la ficha', function () {
    [$declaracion] = declaracionesDePrueba($this, '2026-01-05', '10000001');
    $envio = generarEnvio($this);
    $antes = textoDelEnvio($this, $envio);

    $declaracion->update(['codigo_barras' => '99999999']);
    $declaracion->servidor->update(['apellido' => 'Corregido']);

    expect($antes)->toContain('APELLIDO 10000001')
        ->and(textoDelEnvio($this, $envio))->toBe($antes);
});

test('si algo cambió mientras se revisaba, no se genera nada', function (Closure $cambio) {
    $declaraciones = declaracionesDePrueba($this, '2026-01-05', '10000001', '10000002');
    $ids = array_column($declaraciones, 'id');
    $cambio($this, $declaraciones[0]);
    $envios = EnvioDeclaraciones::count();
    $archivos = count(Storage::disk('local')->allFiles());

    $this->postJson(RUTA_ENVIOS, ['desde' => '2026-01-01', 'hasta' => '2026-01-31', 'declaraciones' => $ids])
        ->assertUnprocessable()
        ->assertJsonPath('mensaje', fn (string $m) => str_starts_with($m, 'Alguna de estas declaraciones ya va en otro archivo'));

    expect(EnvioDeclaraciones::count())->toBe($envios)
        ->and(Storage::disk('local')->allFiles())->toHaveCount($archivos)
        ->and($declaraciones[1]->fresh()->envio_id)->toBeNull();
})->with([
    'otra persona la puso en su archivo' => [fn ($prueba, $d) => generarEnvio($prueba, ids: [$d->id])],
    'se eliminó' => [fn ($prueba, $d) => $d->delete()],
    'se eliminó la ficha' => [fn ($prueba, $d) => $d->servidor->delete()],
    'cambió a una fecha posterior' => [fn ($prueba, $d) => $d->update(['fecha_declaracion' => '2026-02-01'])],
]);

test('si el archivo no se puede guardar, las declaraciones siguen por informar', function () {
    declaracionesDePrueba($this, '2026-01-05', '10000001');
    $ids = DeclaracionJuramentada::pluck('id')->all();
    Storage::shouldReceive('disk')->with('local')->andReturn(Mockery::mock(['put' => false]));

    $this->postJson(RUTA_ENVIOS, ['desde' => '2026-01-01', 'hasta' => '2026-01-31', 'declaraciones' => $ids])
        ->assertServerError();

    expect(EnvioDeclaraciones::count())->toBe(0)->and(porInformar($this))->toBe(['10000001']);
});

test('sin declaraciones o sin fechas no se genera un archivo', function () {
    $this->postJson(RUTA_ENVIOS, ['desde' => '2026-01-01', 'hasta' => '2026-01-31', 'declaraciones' => []])
        ->assertUnprocessable()
        ->assertJsonPath('errores.declaraciones.0', 'Elija al menos una declaración para el archivo.');
    $this->postJson(RUTA_ENVIOS, ['desde' => '2026-02-01', 'hasta' => '2026-01-31', 'declaraciones' => [1]])
        ->assertUnprocessable()->assertJsonStructure(['errores' => ['hasta']]);
    $this->getJson(RUTA_DECLARACIONES.'/revision')
        ->assertUnprocessable()->assertJsonStructure(['errores' => ['hasta']]);
});

// ── Subir ─────────────────────────────────────────────────────────────

test('al marcarlo como subido, sus declaraciones quedan informadas ese día', function () {
    [$declaracion] = declaracionesDePrueba($this, '2026-01-05', '10000001');
    $envio = generarEnvio($this);
    $ayer = now()->subDay()->toDateString();

    $this->putJson(RUTA_ENVIOS."/{$envio}/subido", ['subido_en' => now()->addDay()->toDateString()])
        ->assertUnprocessable()
        ->assertJsonPath('errores.subido_en.0', 'La fecha en que se subió no puede ser futura.');

    $this->putJson(RUTA_ENVIOS."/{$envio}/subido", ['subido_en' => $ayer, 'nota' => 'Aceptado sin observaciones'])
        ->assertOk()
        ->assertJsonPath('datos.subido_en', $ayer)
        ->assertJsonPath('datos.subido_por', $this->uath->nombre_completo)
        ->assertJsonPath('datos.nota', 'Aceptado sin observaciones');

    expect(enEstado($this, 'informada'))->toBe(['10000001'])->and(enEstado($this, 'en_archivo'))->toBe([]);

    // Lo dicen las dos pantallas donde se puede corregir: la de todos y el expediente.
    $esperado = ['id' => $envio, 'generado_en' => now()->toDateString(), 'subido_en' => $ayer];
    $this->getJson(RUTA_DECLARACIONES)->assertOk()->assertJsonPath('datos.0.envio', $esperado);
    $this->getJson("/api/v1/expediente/servidores/{$declaracion->servidor_id}/declaraciones-juramentadas")
        ->assertOk()->assertJsonPath('datos.0.envio', $esperado);

    $this->putJson(RUTA_ENVIOS."/{$envio}/subido", ['subido_en' => $ayer])
        ->assertUnprocessable()
        ->assertJsonPath('mensaje', 'Este archivo ya está marcado como subido el '.now()->subDay()->format('d/m/Y').'.');

    $rastro = Activity::where('subject_type', (new EnvioDeclaraciones)->getMorphClass())
        ->where('subject_id', $envio)->where('event', 'updated')->sole();
    expect($rastro->causer_id)->toBe($this->uath->id);
});

test('uno marcado por error vuelve a estar por subir, y conserva la nota', function () {
    declaracionesDePrueba($this, '2026-01-05', '10000001');
    $envio = generarEnvio($this);
    $this->putJson(RUTA_ENVIOS."/{$envio}/subido", ['subido_en' => '2026-02-05', 'nota' => 'Era el de febrero'])->assertOk();

    $this->deleteJson(RUTA_ENVIOS."/{$envio}/subido")
        ->assertOk()
        ->assertJsonPath('datos.subido_en', null)
        ->assertJsonPath('datos.subido_por', null)
        ->assertJsonPath('datos.nota', 'Era el de febrero');

    expect(enEstado($this, 'en_archivo'))->toBe(['10000001']);
});

// ── Descartar ─────────────────────────────────────────────────────────

test('al descartarlo, sus declaraciones vuelven a estar por informar', function () {
    [$una, $eliminada] = declaracionesDePrueba($this, '2026-01-05', '10000001', '10000002');
    $envio = generarEnvio($this);
    $eliminada->delete();

    $this->deleteJson(RUTA_ENVIOS."/{$envio}")->assertOk();

    expect(porInformar($this))->toBe(['10000001'])
        // Si se restaura, tampoco queda apuntando a un archivo descartado.
        ->and(DeclaracionJuramentada::withTrashed()->find($eliminada->id)->envio_id)->toBeNull();
    $this->getJson(RUTA_ENVIOS)->assertOk()->assertJsonCount(0, 'datos');
    $this->getJson(RUTA_ENVIOS."/{$envio}/archivo")->assertNotFound();
    // La copia se conserva.
    expect(Storage::disk('local')->allFiles())->toHaveCount(1);
});

test('uno ya subido no se descarta sin quitarle antes la marca', function () {
    declaracionesDePrueba($this, '2026-01-05', '10000001');
    $envio = generarEnvio($this);
    $this->putJson(RUTA_ENVIOS."/{$envio}/subido", ['subido_en' => '2026-02-05'])->assertOk();

    $this->deleteJson(RUTA_ENVIOS."/{$envio}")
        ->assertUnprocessable()
        ->assertJsonPath('mensaje', 'Este archivo ya está marcado como subido y no se puede descartar. Si se marcó por error, quite primero esa marca.');
    expect(enEstado($this, 'informada'))->toBe(['10000001']);

    $this->deleteJson(RUTA_ENVIOS."/{$envio}/subido")->assertOk();
    $this->deleteJson(RUTA_ENVIOS."/{$envio}")->assertOk();
    expect(porInformar($this))->toBe(['10000001']);
});

// ── La lista ──────────────────────────────────────────────────────────

test('la lista va del más nuevo al más viejo, y más envíos no hacen más consultas', function () {
    $consultas = function (): int {
        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->getJson(RUTA_ENVIOS)->assertOk();

        return count(DB::getQueryLog());
    };
    declaracionesDePrueba($this, '2026-01-05', '10000001');
    $primero = generarEnvio($this);
    $consultas(); // La primera llena la caché de permisos.
    $conUno = $consultas();

    foreach (['10000002', '10000003', '10000004'] as $codigo) {
        declaracionesDePrueba($this, '2026-01-05', $codigo);
        $ultimo = generarEnvio($this);
    }

    expect($consultas())->toBe($conUno);
    $this->getJson(RUTA_ENVIOS)->assertJsonPath('datos.0.id', $ultimo)->assertJsonPath('datos.3.id', $primero)
        ->assertJsonPath('meta.total', 4);
});

test('si la copia ya no está, se dice en lugar de descargar un archivo vacío', function () {
    declaracionesDePrueba($this, '2026-01-05', '10000001');
    $envio = generarEnvio($this);
    Storage::disk('local')->delete(EnvioDeclaraciones::find($envio)->archivo_ruta);

    $this->getJson(RUTA_ENVIOS."/{$envio}/archivo")
        ->assertNotFound()->assertJsonPath('mensaje', 'El archivo de este envío ya no está guardado.');
});

test('sin el permiso del expediente no se genera, ni se marca, ni se descarta', function () {
    declaracionesDePrueba($this, '2026-01-05', '10000001');
    $envio = generarEnvio($this);
    Role::firstOrCreate(['name' => 'servidor', 'guard_name' => 'sanctum']);
    $otro = User::factory()->create();
    $otro->assignRole('servidor');
    $this->actingAs($otro, 'sanctum');

    $this->getJson(RUTA_ENVIOS)->assertForbidden();
    $this->postJson(RUTA_ENVIOS, [])->assertForbidden();
    $this->getJson(RUTA_ENVIOS."/{$envio}/archivo")->assertForbidden();
    $this->putJson(RUTA_ENVIOS."/{$envio}/subido", [])->assertForbidden();
    $this->deleteJson(RUTA_ENVIOS."/{$envio}/subido")->assertForbidden();
    $this->deleteJson(RUTA_ENVIOS."/{$envio}")->assertForbidden();
});
