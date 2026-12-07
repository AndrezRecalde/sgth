<?php

namespace Tests\Feature\Expediente;

use App\Enums\EstadoAccionPersonal;
use App\Enums\EstadoSubrogacion;
use App\Enums\TipoNombramiento;
use App\Exceptions\ReglaNegocioException;
use App\Models\Estructura\Cargo;
use App\Models\Estructura\GrupoOcupacional;
use App\Models\Estructura\PartidaPresupuestaria;
use App\Models\Estructura\Puesto;
use App\Models\Estructura\UnidadAdministrativa;
use App\Models\Expediente\ContratoServidor;
use App\Models\Expediente\MovimientoPersonal;
use App\Models\Expediente\Servidor;
use App\Models\Expediente\Subrogacion;
use App\Models\User;
use App\Services\Expediente\MovimientoPersonalStateService;
use App\Services\Expediente\SubrogacionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
| Fase 5.2 del diseño de Acciones de Personal (9.5): subrogación y encargo, cada
| uno con su regla. La subrogación es de un puesto del nivel jerárquico
| superior (LOSEP, Art. 126); el encargo, de una jefatura vacante del régimen
| LOSEP, y dura hasta la designación del titular (Art. 127). En las dos, quien
| cubre es un servidor LOSEP en funciones (hallazgo T1 de la tercera prueba). Al
| Prefecto lo subroga el Viceprefecto por ley, no este módulo.
|
| Hoy es el lunes 12 de octubre de 2026.
*/
beforeEach(function () {
    // Sin quien firme no se suscribe: la máxima autoridad y Talento Humano,
    // ancladas y ocupadas, como en producción (hallazgo N14).
    [$this->prefecto] = array_values(organigramaDeFirmantesDePrueba());
    Role::firstOrCreate(['name' => 'admin-uath', 'guard_name' => 'sanctum']);
    permisosDeAccionesPersonal();
    $this->travelTo(Carbon::parse('2026-10-12 10:00'));

    $this->user = User::factory()->create();
    $this->user->assignRole('admin-uath');
    $this->actingAs($this->user, 'sanctum');

    $this->unidad = UnidadAdministrativa::create(['codigo' => 'DF-NJS', 'nombre' => 'Dirección Financiera', 'nivel' => 2]);

    foreach (['510512' => 'Subrogaciones', '510513' => 'Encargos'] as $codigo => $descripcion) {
        PartidaPresupuestaria::create([
            'codigo' => $codigo, 'descripcion' => $descripcion,
            'grupo_gasto' => 'Gastos en Personal', 'activo' => true, 'disponible' => true,
        ]);
    }

    $puesto = fn (string $cargo, bool $njs) => Puesto::create([
        'unidad_administrativa_id' => $this->unidad->id, 'plazas' => 1, 'activo' => true,
        'cargo_id' => Cargo::firstOrCreate(['nombre' => $cargo])->id,
        'grupo_ocupacional_id' => $njs ? grupoNjsDePrueba()->id : null,
        'es_jefe' => $njs,
    ]);
    $this->director = $puesto('Director/a Financiero', true);
    $this->analista = $puesto('Analista Financiero', false);

    $this->contador = 0;
    $this->servidor = function (?Puesto $en = null): Servidor {
        $this->contador++;
        $servidor = Servidor::create([
            'cedula' => str_pad((string) (6100000000 + $this->contador), 10, '0', STR_PAD_LEFT),
            'nombre' => 'Servidor', 'apellido' => 'Njs'.$this->contador, 'regimen_laboral' => 'losep',
        ]);
        if ($en) {
            ContratoServidor::create([
                'servidor_id' => $servidor->id, 'tipo_nombramiento' => TipoNombramiento::PERMANENTE->value,
                'unidad_administrativa_id' => $this->unidad->id, 'puesto_id' => $en->id,
                'fecha_inicio' => '2018-01-02', 'estado' => 'vigente',
            ]);
        }

        return $servidor->fresh();
    };

    // Quien subroga o queda encargado es un servidor LOSEP en funciones, con
    // su propio puesto (hallazgo T1).
    $this->quienCubre = function (): Servidor {
        $servidor = ($this->servidor)();
        vinculoLosepDePrueba($servidor, $this->unidad);

        return $servidor->fresh();
    };

    $this->service = app(SubrogacionService::class);
    $this->estados = app(MovimientoPersonalStateService::class);

    $this->subrogar = fn (Puesto $puesto, Servidor $titular, array $extra = []) => $this->service->registrar([
        'tipo' => 'subrogacion', 'servidor_subrogante_id' => ($this->quienCubre)()->id,
        'servidor_subrogado_id' => $titular->id, 'unidad_administrativa_id' => $this->unidad->id,
        'puesto_subrogado_id' => $puesto->id, 'fecha_inicio' => '2026-10-19', 'fecha_fin' => '2026-10-30',
        ...ausenciaOtraDePrueba(),
        ...$extra,
    ]);

    $this->encargar = fn (Puesto $puesto, array $extra = []) => $this->service->registrar([
        'tipo' => 'encargo', 'servidor_subrogante_id' => ($this->quienCubre)()->id,
        'unidad_administrativa_id' => $this->unidad->id, 'puesto_subrogado_id' => $puesto->id,
        'fecha_inicio' => '2026-10-12',
        ...$extra,
    ]);

    $this->registrarAccion = function (MovimientoPersonal $m): MovimientoPersonal {
        $this->estados->transicionar($m->fresh(), EstadoAccionPersonal::SUSCRITA, ['dictamen_presupuestario_ref' => 'DP-2026-001']);

        return $this->estados->transicionar($m->fresh(), EstadoAccionPersonal::REGISTRADA);
    };

    // El grado de una dignidad de elección popular, como lo siembra la escala.
    $this->gradoDeDignidad = fn (string $codigo, string $denominacion): GrupoOcupacional => GrupoOcupacional::create([
        'grado_codigo' => $codigo, 'grado_numerico' => (int) substr($codigo, 4), 'grupo' => 'NJS',
        'denominacion_generica' => $denominacion, 'rmu' => 5060, 'regimen' => 'losep', 'activo' => true,
        'rol_puesto' => 'dignatario',
    ]);
});

// ── El nivel jerárquico superior ────────────────────────────────

test('la subrogación es de un puesto del nivel jerárquico superior', function () {
    expect(fn () => ($this->subrogar)($this->analista, ($this->servidor)($this->analista)))
        ->toThrow(ReglaNegocioException::class, 'nivel jerárquico superior (LOSEP, Art. 126)');

    expect(($this->subrogar)($this->director, ($this->servidor)($this->director))->estado)
        ->toBe(EstadoSubrogacion::PENDIENTE);
});

test('el encargo es de una jefatura vacante, y sin fecha de fin', function () {
    $encargo = ($this->encargar)($this->director);

    expect($encargo->fecha_fin)->toBeNull()
        ->and($encargo->movimientoPersonal->descripcion)->toContain('hasta la designación del titular del puesto')
        ->and($encargo->motivo->value)->toBe('encargo_vacante');

    // La subrogación, en cambio, tiene fin.
    expect(fn () => ($this->subrogar)($this->director, ($this->servidor)($this->director), ['fecha_fin' => null]))
        ->toThrow(ReglaNegocioException::class, 'tiene fecha de fin');
});

test('el encargo sin fin no vence, y se cruza con cualquiera que empiece después', function () {
    $encargo = ($this->encargar)($this->director);
    ($this->registrarAccion)($encargo->movimientoPersonal);

    expect($this->service->caducarVencidas('2027-06-01')['caducadas'])->toBe(0)
        ->and(Subrogacion::activaEnFecha('2027-06-01')->pluck('id')->all())->toBe([$encargo->id]);

    expect(fn () => ($this->encargar)($this->director, ['fecha_inicio' => '2027-03-01', 'fecha_fin' => '2027-03-31']))
        ->toThrow(ReglaNegocioException::class, 'sin fecha de fin');
});

test('llega el titular al puesto y el encargo termina la víspera', function () {
    $encargo = ($this->encargar)($this->director);
    ($this->registrarAccion)($encargo->movimientoPersonal);

    // Un ingreso al puesto, registrado: rige el 1 de noviembre. De libre
    // nombramiento, como un director: un ocasional ya no entra a un puesto de
    // plantilla (P9 del diseño del Manual de Puestos).
    $nuevo = ($this->servidor)();
    $id = $this->postJson("/api/v1/expediente/servidores/{$nuevo->id}/movimientos", [
        'clase' => 'ingreso', 'descripcion' => 'Designación del titular', 'fecha_efectiva' => '2026-11-01',
        'lugar_trabajo' => 'Edificio Central',
        'tipo_nombramiento_propuesto' => TipoNombramiento::LIBRE_NOMBRAMIENTO->value,
        'unidad_destino_id' => $this->unidad->id, 'puesto_destino_id' => $this->director->id,
        'numero_contrato' => 'LNR-2026-077', 'remuneracion_propuesta' => 2500,
        'requiere_dictamen_medico' => false,
    ])->assertCreated()->json('datos.id');

    $this->travelTo(Carbon::parse('2026-11-01 09:00'));
    $ingreso = ($this->registrarAccion)(MovimientoPersonal::findOrFail($id));

    expect($ingreso->efecto_aplicado_en)->not->toBeNull()
        ->and($encargo->fresh()->fecha_fin->toDateString())->toBe('2026-10-31')
        ->and($encargo->fresh()->estado)->toBe(EstadoSubrogacion::FINALIZADA)
        ->and($encargo->fresh()->observacion)->toContain('llegó el titular del puesto');
});

test('finalizar un encargo sin fin le pone la fecha de hoy', function () {
    $encargo = ($this->encargar)($this->director);
    ($this->registrarAccion)($encargo->movimientoPersonal);

    $this->service->finalizar($encargo->id);

    expect($encargo->fresh()->fecha_fin->toDateString())->toBe('2026-10-12')
        ->and($encargo->fresh()->estado)->toBe(EstadoSubrogacion::FINALIZADA);
});

// ── Qué se encarga y quién cubre (hallazgo T1) ──────────────────

/**
 * El encargo aceptaba cualquier puesto vacante: en la tercera prueba se encargó
 * uno de obreros del Código del Trabajo, a un servidor sin mirar su vínculo.
 * Talento Humano confirmó el 2026-11-30 que es solo de jefaturas.
 */
test('un puesto que no es de jefatura no se encarga', function () {
    expect(fn () => ($this->encargar)($this->analista))
        ->toThrow(ReglaNegocioException::class, 'el de Analista Financiero no es de jefatura');
});

test('un puesto de obreros no se encarga, aunque sea de jefatura', function () {
    $cuadrilla = puestoDeObreroDePrueba(unidadDePrueba(['nombre' => 'Mantenimiento Vial']), 'Jefe de Cuadrilla', ['es_jefe' => true]);

    expect(fn () => ($this->encargar)($cuadrilla, ['unidad_administrativa_id' => $cuadrilla->unidad_administrativa_id]))
        ->toThrow(ReglaNegocioException::class, 'El puesto de Jefe de Cuadrilla no es del régimen LOSEP');
});

test('quien queda encargado tiene un vínculo vigente', function () {
    $sinVinculo = ($this->servidor)();

    expect(fn () => ($this->encargar)($this->director, ['servidor_subrogante_id' => $sinVinculo->id]))
        ->toThrow(ReglaNegocioException::class, 'no tiene un vínculo vigente con la institución: el encargo');
});

test('un obrero no queda encargado ni subroga', function () {
    $obrero = ($this->servidor)();
    ContratoServidor::create([
        'servidor_id' => $obrero->id, 'tipo_nombramiento' => TipoNombramiento::CODIGO_TRABAJO->value,
        'unidad_administrativa_id' => $this->unidad->id, 'puesto_id' => puestoDeObreroDePrueba($this->unidad)->id,
        'fecha_inicio' => '2018-01-02', 'estado' => 'vigente',
    ]);

    expect(fn () => ($this->encargar)($this->director, ['servidor_subrogante_id' => $obrero->id]))
        ->toThrow(ReglaNegocioException::class, 'está vinculado por Código del Trabajo: el encargo es de los servidores del régimen LOSEP');

    $titular = ($this->servidor)($this->director);

    expect(fn () => ($this->subrogar)($this->director, $titular, ['servidor_subrogante_id' => $obrero->id]))
        ->toThrow(ReglaNegocioException::class, 'está vinculado por Código del Trabajo: la subrogación');
});

// ── El Prefecto ─────────────────────────────────────────────────

test('al Prefecto no se le subroga desde aquí: lo hace el Viceprefecto por ley', function () {
    // La Prefectura es la que ancló el organigrama: solo hay una.
    $prefecto = $this->prefecto;
    $puestoPrefecto = Puesto::findOrFail($prefecto->puesto_id);
    $prefectura = UnidadAdministrativa::findOrFail($puestoPrefecto->unidad_administrativa_id);
    $puestoPrefecto->update(['grupo_ocupacional_id' => grupoNjsDePrueba()->id]);

    expect(fn () => $this->service->registrar([
        'tipo' => 'subrogacion', 'servidor_subrogante_id' => ($this->servidor)()->id,
        'servidor_subrogado_id' => $prefecto->id, 'unidad_administrativa_id' => $prefectura->id,
        'puesto_subrogado_id' => $puestoPrefecto->id, 'fecha_inicio' => '2026-10-19', 'fecha_fin' => '2026-10-30',
        ...ausenciaOtraDePrueba(),
    ]))->toThrow(ReglaNegocioException::class, 'Subrogación por ley');
});

/**
 * Hasta el 2026-12-07 la guarda miraba el puesto del Prefecto EN FUNCIONES. Con
 * la Prefectura vacante —entre el cese de uno y la asunción del otro— no había a
 * quién mirar, y el puesto se encargaba a un director, que pasaba a firmar como
 * autoridad nominadora. Ahora decide el grado de dignatario, que el puesto
 * conserva aunque nadie lo ocupe.
 */
test('con la Prefectura vacante su puesto tampoco se encarga', function () {
    $puestoPrefecto = Puesto::findOrFail($this->prefecto->puesto_id);
    $puestoPrefecto->update(['grupo_ocupacional_id' => ($this->gradoDeDignidad)('NJS-10', 'Prefecto/a')->id]);
    // El Prefecto cesó y su vínculo se cerró: el puesto queda vacante.
    ContratoServidor::where('puesto_id', $puestoPrefecto->id)->update(['estado' => 'terminado', 'fecha_fin' => '2026-10-11']);

    expect(fn () => ($this->encargar)($puestoPrefecto, ['unidad_administrativa_id' => $puestoPrefecto->unidad_administrativa_id]))
        ->toThrow(ReglaNegocioException::class, 'Si el Prefecto cesó, el Viceprefecto asume hasta terminar el período');

    expect(Subrogacion::count())->toBe(0);
});

test('la Viceprefectura no se subroga ni se encarga: es una dignidad de elección popular', function () {
    $viceprefectura = unidadDePrueba(['nombre' => 'Viceprefectura']);
    $puesto = Puesto::create([
        'unidad_administrativa_id' => $viceprefectura->id, 'plazas' => 1, 'activo' => true, 'es_jefe' => true,
        'regimen_laboral' => 'losep',
        'cargo_id' => Cargo::firstOrCreate(['nombre' => 'Viceprefecto/a Provincial'])->id,
        'grupo_ocupacional_id' => ($this->gradoDeDignidad)('NJS-7', 'Viceprefecto/a')->id,
    ]);

    // Vacante: se encargaría.
    expect(fn () => ($this->encargar)($puesto, ['unidad_administrativa_id' => $viceprefectura->id]))
        ->toThrow(ReglaNegocioException::class, 'El puesto de Viceprefecto/a Provincial es una dignidad de elección popular');

    // Ocupada: se subrogaría al Viceprefecto, porque su grado es NJS.
    $vice = ($this->servidor)($puesto);
    expect(fn () => ($this->subrogar)($puesto, $vice, ['unidad_administrativa_id' => $viceprefectura->id]))
        ->toThrow(ReglaNegocioException::class, 'no se subroga ni se encarga');
});

test('el encargo es por vacante aunque la petición diga otro motivo', function () {
    $encargo = ($this->encargar)($this->director, ['motivo' => 'vacaciones']);

    expect($encargo->motivo->value)->toBe('encargo_vacante');
});
