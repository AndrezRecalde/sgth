<?php

namespace Tests\Feature\Expediente;

use App\Enums\EstadoAccionPersonal;
use App\Enums\TipoSubrogacion;
use App\Exceptions\ReglaNegocioException;
use App\Http\Resources\Expediente\MovimientoPersonalResource;
use App\Models\Estructura\Cargo;
use App\Models\Estructura\GrupoOcupacional;
use App\Models\Estructura\PartidaPresupuestaria;
use App\Models\Estructura\Puesto;
use App\Models\Estructura\UnidadAdministrativa;
use App\Models\Expediente\ContratoServidor;
use App\Models\Expediente\Servidor;
use App\Models\User;
use App\Services\Expediente\MovimientoPersonalStateService;
use App\Services\Expediente\SubrogacionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    // Sin quien firme no se suscribe: la máxima autoridad y Talento Humano,
    // ancladas y ocupadas, como en producción (hallazgo N14).
    organigramaDeFirmantesDePrueba();
    Role::firstOrCreate(['name' => 'admin-uath', 'guard_name' => 'sanctum']);
    $this->user = User::factory()->create();
    $this->user->assignRole('admin-uath');
    $this->actingAs($this->user, 'sanctum');

    $this->unidad = UnidadAdministrativa::create([
        'codigo' => 'TIC-01', 'nombre' => 'Tecnologías de la Información', 'nivel' => 2,
    ]);

    $this->partidaOrigen = PartidaPresupuestaria::create([
        'codigo' => '510105', 'descripcion' => 'Remuneraciones unificadas',
        'grupo_gasto' => 'Gastos en Personal', 'activo' => true, 'disponible' => true,
    ]);

    $this->partidaDestino = PartidaPresupuestaria::create([
        'codigo' => '510106', 'descripcion' => 'Subrogaciones',
        'grupo_gasto' => 'Gastos en Personal', 'activo' => true, 'disponible' => true,
    ]);

    // El grupo ocupacional es donde vive la R.M.U.: Puesto::rmu es un accesor
    // que la lee de aquí. Por eso una revisión salarial cambia, de golpe, la
    // cifra de todos los puestos del grado.
    $this->grupoJefe = GrupoOcupacional::create([
        // Del nivel jerárquico superior: solo esos se subrogan (fase 5.2).
        'grado_codigo' => 'NJS-1', 'grado_numerico' => 7, 'grupo' => 'Nivel Jerárquico Superior 1',
        'denominacion_generica' => 'Servidor Público 7', 'rmu' => 1412.00,
        'regimen' => 'losep', 'activo' => true,
    ]);

    $this->grupoAsistente = GrupoOcupacional::create([
        'grado_codigo' => 'SPA1', 'grado_numerico' => 1, 'grupo' => 'Servidor Público de Apoyo 1',
        'denominacion_generica' => 'Servidor Público de Apoyo 1', 'rmu' => 585.00,
        'regimen' => 'losep', 'activo' => true,
    ]);

    $this->puestoJefe = Puesto::create([
        'codigo' => 'P-JEFE-TIC',
        'unidad_administrativa_id' => $this->unidad->id,
        'plazas' => 1, 'es_jefe' => true,
        'cargo_id' => Cargo::firstOrCreate(
            ['nombre' => 'Jefe de Tecnologías']
        )->id,
        'grupo_ocupacional_id' => $this->grupoJefe->id,
        'partida_presupuestaria_id' => $this->partidaDestino->id,
    ]);

    $this->puestoAsistente = Puesto::create([
        'codigo' => 'P-ASIST-TIC',
        'unidad_administrativa_id' => $this->unidad->id,
        'plazas' => 1,
        'cargo_id' => Cargo::firstOrCreate(
            ['nombre' => 'Asistente Administrativo']
        )->id,
        'grupo_ocupacional_id' => $this->grupoAsistente->id,
        'partida_presupuestaria_id' => $this->partidaOrigen->id,
    ]);

    $this->contador = 0;

    $this->servidorCon = function (?Puesto $puesto, ?float $remuneracion = null): Servidor {
        $this->contador++;

        $servidor = Servidor::create([
            'cedula'   => str_pad((string) (7000000000 + $this->contador), 10, '0', STR_PAD_LEFT),
            'nombre'   => 'Servidor',
            'apellido' => 'Rmu'.$this->contador,
            'fecha_ingreso_institucion' => '2018-01-01',
        ]);

        if ($puesto) {
            ContratoServidor::create([
                'servidor_id'              => $servidor->id,
                'tipo_nombramiento'        => 'nombramiento_permanente',
                'unidad_administrativa_id' => $this->unidad->id,
                'puesto_id'                => $puesto->id,
                'remuneracion'             => $remuneracion,
                'fecha_inicio'             => '2018-01-01',
                'estado'                   => 'vigente',
            ]);
        }

        return $servidor->fresh();
    };

    $this->service = app(SubrogacionService::class);

    $this->registrar = function (Servidor $subrogante, ?Servidor $titular) {
        return $this->service->registrar([
            'tipo'                     => $titular
                ? TipoSubrogacion::SUBROGACION->value
                : TipoSubrogacion::ENCARGO->value,
            'servidor_subrogante_id'   => $subrogante->id,
            'servidor_subrogado_id'    => $titular?->id,
            'unidad_administrativa_id' => $this->unidad->id,
            'puesto_subrogado_id'      => $this->puestoJefe->id,
            'fecha_inicio'             => now()->toDateString(),
            'fecha_fin'                => now()->addMonth()->toDateString(),
            'motivo'                   => 'vacaciones',
            ...ausenciaOtraDePrueba(),
        ]);
    };
});

test('la acción congela ambas remuneraciones y la situación de origen', function () {
    $titular    = ($this->servidorCon)($this->puestoJefe);
    $subrogante = ($this->servidorCon)($this->puestoAsistente);

    $movimiento = ($this->registrar)($subrogante, $titular)->movimientoPersonal;

    expect((float) $movimiento->remuneracion_origen)->toBe(585.00)
        ->and((float) $movimiento->remuneracion_propuesta)->toBe(1412.00)
        ->and($movimiento->partida_origen_id)->toBe($this->partidaOrigen->id)
        ->and($movimiento->puesto_origen_id)->toBe($this->puestoAsistente->id)
        ->and($movimiento->unidad_origen_id)->toBe($this->unidad->id);
});

/**
 * Esta aserción decía antes que la partida propuesta era la del puesto
 * subrogado. Estaba mal: la subrogación no paga la remuneración de ese puesto
 * —su titular la sigue cobrando— sino la diferencia, y la Dirección Financiera
 * confirmó que esa se imputa a la 510512. Cargarla al puesto habría duplicado
 * el gasto sobre una plaza ya pagada.
 */
test('la diferencia se imputa a la partida de subrogaciones, no a la del puesto', function () {
    $this->seed(\Database\Seeders\PartidaPresupuestariaSeeder::class);

    $titular    = ($this->servidorCon)($this->puestoJefe);
    $subrogante = ($this->servidorCon)($this->puestoAsistente);

    $movimiento = ($this->registrar)($subrogante, $titular)->movimientoPersonal;

    expect($movimiento->partidaPresupuestaria?->codigo)->toBe('510512')
        ->and($movimiento->partida_presupuestaria_id)->not->toBe($this->partidaDestino->id);
});

/**
 * El punto de congelar: la diferencia autorizada es la que se calculó el día
 * del acto. Si se derivara del grupo ocupacional al imprimir, una revisión
 * salarial reescribiría retroactivamente lo que la autoridad aprobó.
 */
test('una revisión salarial posterior no altera la diferencia autorizada', function () {
    $titular    = ($this->servidorCon)($this->puestoJefe);
    $subrogante = ($this->servidorCon)($this->puestoAsistente);

    $movimiento = ($this->registrar)($subrogante, $titular)->movimientoPersonal;

    $diferenciaAutorizada = (float) $movimiento->remuneracion_propuesta
        - (float) $movimiento->remuneracion_origen;

    $this->grupoJefe->update(['rmu' => 1676.00]);
    $this->grupoAsistente->update(['rmu' => 630.00]);

    $movimiento->refresh();

    expect($diferenciaAutorizada)->toBe(827.00)
        ->and((float) $movimiento->remuneracion_propuesta - (float) $movimiento->remuneracion_origen)
        ->toBe(827.00)
        // Y el puesto sí refleja la revisión: la acción quedó congelada, el
        // catálogo no.
        ->and($this->puestoJefe->fresh()->rmu)->toBe(1676.00);
});

/**
 * La R.M.U. del contrato manda sobre la del grupo ocupacional: en Código del
 * Trabajo el puesto no define ninguna, y en LOSEP el contrato puede llevar un
 * monto ajustado que es el que la persona realmente percibe.
 */
test('la remuneración de origen sale del contrato cuando lo trae', function () {
    $titular    = ($this->servidorCon)($this->puestoJefe);
    $subrogante = ($this->servidorCon)($this->puestoAsistente, 700.00);

    $movimiento = ($this->registrar)($subrogante, $titular)->movimientoPersonal;

    expect((float) $movimiento->remuneracion_origen)->toBe(700.00);
});

test('un encargo sin titular también congela su situación', function () {
    $subrogante = ($this->servidorCon)($this->puestoAsistente);

    $movimiento = ($this->registrar)($subrogante, null)->movimientoPersonal;

    expect((float) $movimiento->remuneracion_origen)->toBe(585.00)
        ->and((float) $movimiento->remuneracion_propuesta)->toBe(1412.00);
});

// ── La partida de la diferencia no se hereda ────────────────────

/**
 * `partidaDeLaDiferencia()` documentaba que si 510512/510513 no están
 * registradas la acción queda sin partida y «el guard del Art. 105 lo rechazará
 * al suscribir». No lo rechazaba: la cadena de respaldo de aplicarSuscrita()
 * caía a la partida del contrato vigente del subrogante —y luego a la del
 * puesto—, así que la acción se suscribía igual y cargaba la diferencia al
 * vínculo que el subrogante ya tenía. Comprobado antes de arreglarlo: pasaba a
 * SUSCRITA con `partida_presupuestaria_id` en null.
 *
 * Aquí no se siembra el catálogo a propósito: sin el seeder, 510512 no existe.
 */
test('sin la partida de la diferencia en el catálogo, la acción no se suscribe', function () {
    $titular    = ($this->servidorCon)($this->puestoJefe);
    $subrogante = ($this->servidorCon)($this->puestoAsistente);

    $movimiento = ($this->registrar)($subrogante, $titular)->movimientoPersonal;
    $movimiento->update(['dictamen_presupuestario_ref' => 'DICT-2026-001']);

    expect($movimiento->partida_presupuestaria_id)->toBeNull();

    expect(fn () => app(MovimientoPersonalStateService::class)->transicionar(
        $movimiento->fresh(), EstadoAccionPersonal::SUSCRITA, []
    ))->toThrow(ReglaNegocioException::class);

    expect($movimiento->fresh()->estado)->toBe(EstadoAccionPersonal::BORRADOR);
});

test('el mensaje nombra las dos partidas y dice a quién pedirlas', function () {
    $titular    = ($this->servidorCon)($this->puestoJefe);
    $subrogante = ($this->servidorCon)($this->puestoAsistente);

    $movimiento = ($this->registrar)($subrogante, $titular)->movimientoPersonal;
    $movimiento->update(['dictamen_presupuestario_ref' => 'DICT-2026-001']);

    try {
        app(MovimientoPersonalStateService::class)
            ->transicionar($movimiento->fresh(), EstadoAccionPersonal::SUSCRITA, []);
        $this->fail('Se esperaba que la suscripción fuera rechazada.');
    } catch (ReglaNegocioException $e) {
        expect($e->getMessage())
            ->toContain('510512')
            ->toContain('510513')
            ->toContain('Dirección Financiera');
    }
});

test('un encargo sin su partida tampoco se suscribe', function () {
    $subrogante = ($this->servidorCon)($this->puestoAsistente);

    $movimiento = ($this->registrar)($subrogante, null)->movimientoPersonal;
    $movimiento->update(['dictamen_presupuestario_ref' => 'DICT-2026-001']);

    expect(fn () => app(MovimientoPersonalStateService::class)->transicionar(
        $movimiento->fresh(), EstadoAccionPersonal::SUSCRITA, []
    ))->toThrow(ReglaNegocioException::class);
});

test('con la partida en el catálogo se suscribe como siempre', function () {
    $this->seed(\Database\Seeders\PartidaPresupuestariaSeeder::class);

    $titular    = ($this->servidorCon)($this->puestoJefe);
    $subrogante = ($this->servidorCon)($this->puestoAsistente);

    $movimiento = ($this->registrar)($subrogante, $titular)->movimientoPersonal;
    $movimiento->update(['dictamen_presupuestario_ref' => 'DICT-2026-001']);

    app(MovimientoPersonalStateService::class)
        ->transicionar($movimiento->fresh(), EstadoAccionPersonal::SUSCRITA, []);

    expect($movimiento->fresh()->estado)->toBe(EstadoAccionPersonal::SUSCRITA)
        ->and($movimiento->fresh()->partidaPresupuestaria?->codigo)->toBe('510512');
});

// ── El dictamen, solo con diferencia (P3) ───────────────────────

/*
| La subrogación y el encargo pedían el dictamen presupuestario siempre, también
| cuando quien cubre ya gana lo mismo o más que el puesto. Talento Humano
| respondió el 2026-11-30 (P3) que solo hace falta cuando hay diferencia: sin
| ella no se paga nada, ni hay partida que verificar.
|
| Sin sembrar el catálogo de partidas: sin diferencia, tampoco hace falta.
*/
test('sin diferencia de remuneración, la subrogación se suscribe y se registra sin dictamen ni partida', function (float $gana) {
    $titular    = ($this->servidorCon)($this->puestoJefe);
    $subrogante = ($this->servidorCon)($this->puestoAsistente, $gana);

    $movimiento = ($this->registrar)($subrogante, $titular)->movimientoPersonal;

    expect($movimiento->exigeDictamenPresupuestario())->toBeFalse()
        ->and(MovimientoPersonalResource::make($movimiento)->resolve(request())['tiene_efecto_economico'])->toBeFalse();

    $estados = app(MovimientoPersonalStateService::class);
    $estados->transicionar($movimiento->fresh(), EstadoAccionPersonal::SUSCRITA, []);
    $estados->transicionar($movimiento->fresh(), EstadoAccionPersonal::REGISTRADA);

    expect($movimiento->fresh()->estado)->toBe(EstadoAccionPersonal::REGISTRADA)
        ->and($movimiento->fresh()->dictamen_presupuestario_ref)->toBeNull();
})->with([
    'gana lo mismo que el puesto' => 1412.00,
    'gana más que el puesto'      => 1600.00,
]);

test('con diferencia, sigue pidiendo el dictamen', function () {
    $titular    = ($this->servidorCon)($this->puestoJefe);
    $subrogante = ($this->servidorCon)($this->puestoAsistente);

    $movimiento = ($this->registrar)($subrogante, $titular)->movimientoPersonal;

    expect($movimiento->exigeDictamenPresupuestario())->toBeTrue()
        ->and(MovimientoPersonalResource::make($movimiento)->resolve(request())['tiene_efecto_economico'])->toBeTrue();

    expect(fn () => app(MovimientoPersonalStateService::class)->transicionar(
        $movimiento->fresh(), EstadoAccionPersonal::SUSCRITA, []
    ))->toThrow(ReglaNegocioException::class, 'requiere un dictamen presupuestario');
});

test('el encargo sin diferencia tampoco lo pide', function () {
    $encargado = ($this->servidorCon)($this->puestoAsistente, 1500.00);

    $movimiento = ($this->registrar)($encargado, null)->movimientoPersonal;

    app(MovimientoPersonalStateService::class)
        ->transicionar($movimiento->fresh(), EstadoAccionPersonal::SUSCRITA, []);

    expect($movimiento->fresh()->estado)->toBe(EstadoAccionPersonal::SUSCRITA);
});
