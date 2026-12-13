<?php

namespace Tests\Feature\Expediente;

use App\Enums\EstadoAccionPersonal;
use App\Enums\EstadoSubrogacion;
use App\Enums\InstrumentoActo;
use App\Enums\RolFirmaAccionPersonal;
use App\Enums\SubtipoMovimientoPersonal;
use App\Enums\TipoMovimientoPersonal;
use App\Enums\TipoNombramiento;
use App\Exceptions\ReglaNegocioException;
use App\Models\Comunicados\Comunicado;
use App\Models\Estructura\GrupoOcupacional;
use App\Models\Estructura\PartidaPresupuestaria;
use App\Models\Estructura\Puesto;
use App\Models\Estructura\UnidadAdministrativa;
use App\Models\Expediente\ContratoServidor;
use App\Models\Expediente\MovimientoPersonal;
use App\Models\Expediente\Servidor;
use App\Models\Expediente\Subrogacion;
use App\Models\User;
use App\Services\Expediente\AutoridadElectaService;
use App\Services\Expediente\FirmanteAccionPersonalService;
use App\Services\Expediente\MovimientoPersonalService;
use App\Services\Expediente\MovimientoPersonalStateService;
use App\Services\Expediente\ReintegroService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
| Fase 4.1b del diseño de Acciones de Personal: las ausencias de las
| autoridades electas y su reemplazo (diseño, 9.14; TH 3 y 6). La licencia que
| concede el Consejo (COOTAD Art. 47 s), la subrogación por ley del
| Viceprefecto y su asunción definitiva (COOTAD Art. 52 núm. 1), y la constancia
| impresa del acto de autoridad.
*/
beforeEach(function () {
    // La constancia y la acción las firma Talento Humano: sin jefe anclado
    // no se suscriben (hallazgo N14). La Prefectura la ancla cada prueba.
    unidadAncladaConJefeDePrueba('es_unidad_talento_humano', 'Talento Humano', 'Director/a de Talento Humano');
    Role::firstOrCreate(['name' => 'admin-uath', 'guard_name' => 'sanctum']);
    permisosDeAccionesPersonal();

    $this->director = User::factory()->create();
    $this->director->assignRole('admin-uath');
    $this->actingAs($this->director, 'sanctum');

    $this->estados = app(MovimientoPersonalStateService::class);
    $this->servicio = app(MovimientoPersonalService::class);
    $this->hoy = now()->toDateString();

    // La diferencia de la subrogación se imputa a la 510512.
    PartidaPresupuestaria::create([
        'codigo' => '510512', 'descripcion' => 'Subrogaciones',
        'grupo_gasto' => 'Gastos en Personal', 'activo' => true, 'disponible' => true,
    ]);

    $grupo = fn (string $codigo, float $rmu) => GrupoOcupacional::create([
        'grado_codigo' => $codigo, 'grado_numerico' => 10, 'grupo' => 'NJS', 'denominacion_generica' => $codigo,
        'rmu' => $rmu, 'regimen' => 'losep', 'activo' => true, 'rol_puesto' => 'dignatario',
    ]);

    $this->prefectura = UnidadAdministrativa::create([
        'codigo' => 'PREF', 'nombre' => 'Prefectura Provincial', 'nivel' => 1, 'es_maxima_autoridad' => true,
    ]);
    $this->viceprefectura = UnidadAdministrativa::create(['codigo' => 'VICE', 'nombre' => 'Viceprefectura', 'nivel' => 1]);

    $this->puestoPrefecto = Puesto::create([
        'unidad_administrativa_id' => $this->prefectura->id, 'plazas' => 1, 'es_jefe' => true,
        'grupo_ocupacional_id' => $grupo('NJS-10', 5060)->id,
    ]);
    $this->puestoVice = Puesto::create([
        'unidad_administrativa_id' => $this->viceprefectura->id, 'plazas' => 1, 'es_jefe' => true,
        'grupo_ocupacional_id' => $grupo('NJS-7', 4048)->id,
    ]);

    $this->contador = 0;
    $this->autoridad = function (Puesto $puesto, float $rmu): Servidor {
        $this->contador++;

        $servidor = Servidor::create([
            'cedula'            => str_pad((string) (8600000000 + $this->contador), 10, '0', STR_PAD_LEFT),
            'nombre'            => 'Autoridad',
            'apellido'          => 'Electa'.$this->contador,
            'regimen_laboral'   => 'losep',
            'tipo_nombramiento' => TipoNombramiento::ELECCION_POPULAR->value,
        ]);

        ContratoServidor::create([
            'servidor_id'              => $servidor->id,
            'tipo_nombramiento'        => TipoNombramiento::ELECCION_POPULAR->value,
            'numero_contrato'          => 'CNE-'.$this->contador,
            'unidad_administrativa_id' => $puesto->unidad_administrativa_id,
            'puesto_id'                => $puesto->id,
            'fecha_inicio'             => '2023-05-15',
            'fecha_fin'                => '2027-05-13',
            'remuneracion'             => $rmu,
            'estado'                   => 'vigente',
        ]);

        return $servidor->fresh('contratoVigente');
    };

    $this->prefecto = ($this->autoridad)($this->puestoPrefecto, 5060);
    $this->vice = ($this->autoridad)($this->puestoVice, 4048);

    $this->licencia = fn (Servidor $s, string $desde, string $hasta, array $extra = []) => $this->postJson(
        "/api/v1/expediente/servidores/{$s->id}/movimientos",
        [
            'clase'             => 'licencia_consejo',
            'descripcion'       => 'Licencia concedida por el Consejo Provincial',
            'fecha_efectiva'    => $desde,
            'fecha_inicio'      => $desde,
            'fecha_fin'         => $hasta,
            'con_remuneracion'  => true,
            'resolucion_numero' => 'RES-CP-2026-014',
            ...$extra,
        ]
    );

    $this->registrar = function (int $id, array $suscribir = []): MovimientoPersonal {
        $this->estados->transicionar(MovimientoPersonal::findOrFail($id), EstadoAccionPersonal::SUSCRITA, $suscribir);

        return $this->estados->transicionar(MovimientoPersonal::findOrFail($id), EstadoAccionPersonal::REGISTRADA);
    };

    $this->subrogacionDe = fn (MovimientoPersonal $origen) => MovimientoPersonal::where('movimiento_relacionado_id', $origen->id)
        ->where('tipo_movimiento', TipoMovimientoPersonal::SUBROGACION->value)
        ->first();
});

// ── La licencia del Consejo ─────────────────────────────────────

test('la licencia del Consejo es acto de autoridad, con o sin remuneración', function () {
    ($this->licencia)($this->vice, $this->hoy, now()->addDays(4)->toDateString(), ['con_remuneracion' => null])
        ->assertStatus(422)
        ->assertJsonPath('mensaje', fn (string $m) => str_contains($m, 'con o sin remuneración'));

    ($this->licencia)($this->vice, $this->hoy, now()->addDays(4)->toDateString(), ['con_remuneracion' => false])
        ->assertCreated()
        ->assertJsonPath('datos.clase', 'licencia_consejo')
        ->assertJsonPath('datos.instrumento', 'acto_autoridad')
        ->assertJsonPath('datos.con_remuneracion', false);
});

test('hasta 60 días acumulados en el año, salvo prórroga del Consejo', function () {
    ($this->licencia)($this->vice, '2026-03-01', '2026-04-19')->assertCreated(); // 50 días

    ($this->licencia)($this->vice, '2026-06-01', '2026-06-20') // 20 más: 70
        ->assertStatus(422)
        ->assertJsonPath('mensaje', fn (string $m) => str_contains($m, 'En 2026') && str_contains($m, '70 días'));

    ($this->licencia)($this->vice, '2026-06-01', '2026-06-20', ['prorroga_causa' => 'enfermedad_catastrofica'])
        ->assertCreated()
        ->assertJsonPath('datos.prorroga_causa', 'enfermedad_catastrofica');

    // El tope es del año: en el siguiente se cuenta de nuevo.
    ($this->licencia)($this->vice, '2027-01-04', '2027-02-02')->assertCreated();
});

test('no se suscribe sin el documento de origen', function () {
    $id = ($this->licencia)($this->vice, $this->hoy, now()->addDays(2)->toDateString(), ['resolucion_numero' => null])
        ->assertCreated()
        ->json('datos.id');

    expect(fn () => $this->estados->transicionar(MovimientoPersonal::findOrFail($id), EstadoAccionPersonal::SUSCRITA))
        ->toThrow(ReglaNegocioException::class, 'documento de origen');
});

test('la autoridad que vuelve antes tiene su reintegro', function () {
    $licencia = ($this->registrar)(($this->licencia)($this->vice, now()->subDays(5)->toDateString(), now()->addDays(10)->toDateString())->json('datos.id'));

    $reintegro = app(ReintegroService::class)->preparar($licencia, [
        'fecha_regreso' => $this->hoy,
        'descripcion'   => 'Vuelve antes de terminar la licencia.',
    ]);

    expect($reintegro->tipo_movimiento)->toBe(TipoMovimientoPersonal::REINTEGRO)
        ->and($reintegro->instrumento)->toBe(InstrumentoActo::ACTO_AUTORIDAD);
});

// ── La subrogación por ley del Viceprefecto ─────────────────────

test('la licencia del Prefecto de más de tres días prepara la subrogación por ley del Viceprefecto', function () {
    $corta = ($this->registrar)(($this->licencia)($this->prefecto, '2026-11-02', '2026-11-04')->json('datos.id'));
    expect(($this->subrogacionDe)($corta))->toBeNull();

    $larga = ($this->registrar)(($this->licencia)($this->prefecto, '2026-11-10', '2026-11-20')->json('datos.id'));
    $subrogacion = ($this->subrogacionDe)($larga);

    expect($subrogacion)->not->toBeNull()
        ->and($subrogacion->estado)->toBe(EstadoAccionPersonal::BORRADOR)
        ->and($subrogacion->servidor_id)->toBe($this->vice->id)
        ->and($subrogacion->instrumento)->toBe(InstrumentoActo::ACTO_AUTORIDAD)
        ->and($subrogacion->fecha_inicio->toDateString())->toBe('2026-11-10')
        ->and($subrogacion->fecha_fin->toDateString())->toBe('2026-11-20')
        ->and($subrogacion->resolucion_numero)->toBe('RES-CP-2026-014');
});

test('registrada, el Viceprefecto firma como autoridad nominadora «(S)»', function () {
    $licencia = ($this->registrar)(($this->licencia)($this->prefecto, $this->hoy, now()->addDays(10)->toDateString())->json('datos.id'));
    $acto = ($this->registrar)(($this->subrogacionDe)($licencia)->id, ['dictamen_presupuestario_ref' => 'CP-2026-031']);

    expect($acto->codigo_registro)->toStartWith('AU-')
        ->and(Subrogacion::where('movimiento_personal_id', $acto->id)->value('estado'))->toBe(EstadoSubrogacion::ACTIVA);

    $firma = app(FirmanteAccionPersonalService::class)->resolver(RolFirmaAccionPersonal::AUTORIDAD_NOMINADORA, $this->hoy);

    expect($firma['servidor']?->id)->toBe($this->vice->id)
        ->and($firma['subrogado'])->toBeTrue();
});

test('anular la licencia anula la subrogación que salió de ella, si sigue en trámite', function () {
    $licencia = ($this->registrar)(($this->licencia)($this->prefecto, '2026-11-10', '2026-11-20')->json('datos.id'));
    $subrogacion = ($this->subrogacionDe)($licencia);

    $this->estados->transicionar($licencia->fresh(), EstadoAccionPersonal::ANULADA, ['motivo_anulacion' => 'Error en las fechas.']);

    expect($subrogacion->fresh()->estado)->toBe(EstadoAccionPersonal::ANULADA)
        ->and(Subrogacion::where('movimiento_personal_id', $subrogacion->id)->value('estado'))->toBe(EstadoSubrogacion::CANCELADA);
});

test('la subrogación por ley se registra también a mano, si la ausencia pasa de tres días', function () {
    $url = '/api/v1/expediente/autoridades-electas/subrogacion-por-ley';
    $datos = ['motivo' => 'vacaciones', 'resolucion_numero' => 'OF-PREF-2026-220'];

    $this->postJson($url, [...$datos, 'fecha_inicio' => '2026-12-01', 'fecha_fin' => '2026-12-03'])
        ->assertStatus(422)
        ->assertJsonPath('mensaje', fn (string $m) => str_contains($m, 'pasa de tres días'));

    $id = $this->postJson($url, [...$datos, 'fecha_inicio' => '2026-12-01', 'fecha_fin' => '2026-12-12'])
        ->assertCreated()
        ->json('datos.movimiento_id');

    expect(MovimientoPersonal::findOrFail($id)->servidor_id)->toBe($this->vice->id);
});

/**
 * Registrada, se avisa a todos los servidores como cualquier subrogación
 * (2026-12-08), con el número AU del acto y la base del COOTAD.
 *
 * Con fechas relativas a hoy: una subrogación que ya terminó no se avisa, y
 * con las fijas (del 1 al 12 de diciembre de 2026) la prueba dejó de pasar el
 * 13, en main y en todos los PR.
 */
test('registrada la subrogación por ley, se avisa a todos con su número AU', function () {
    $id = $this->postJson('/api/v1/expediente/autoridades-electas/subrogacion-por-ley', [
        'motivo' => 'vacaciones', 'resolucion_numero' => 'OF-PREF-2026-224',
        'fecha_inicio' => now()->subDays(2)->toDateString(), 'fecha_fin' => now()->addDays(9)->toDateString(),
    ])->assertCreated()->json('datos.movimiento_id');

    $acto = ($this->registrar)($id, ['dictamen_presupuestario_ref' => 'CP-2026-033']);

    $aviso = Comunicado::where('subrogacion_id', Subrogacion::where('movimiento_personal_id', $id)->value('id'))
        ->sole();

    expect($aviso->referencia)->toBe($acto->codigo_registro)
        ->and($aviso->referencia)->toStartWith('AU-')
        ->and($aviso->cuerpo)->toContain('conforme al COOTAD, Art. 52 núm. 1')
        ->and($aviso->cuerpo)->not->toContain('vacaciones');
});

/**
 * La comisión de servicios es de los servidores (LOSEP, Art. 30): al Prefecto no
 * se le concede. Hasta el 2026-12-07 la pantalla la ofrecía como motivo de su
 * ausencia y el API la aceptaba.
 */
test('el Prefecto no se ausenta en comisión de servicios', function () {
    $this->postJson('/api/v1/expediente/autoridades-electas/subrogacion-por-ley', [
        'motivo'            => 'comision_servicios',
        'resolucion_numero' => 'OF-PREF-2026-223',
        'fecha_inicio'      => '2026-12-01',
        'fecha_fin'         => '2026-12-12',
    ])->assertStatus(422)
        ->assertJsonValidationErrors('motivo', 'errores')
        ->assertJsonPath('errores.motivo.0', fn (string $m) => str_contains($m, 'no de una autoridad electa'));

    expect(Subrogacion::where('servidor_subrogante_id', $this->vice->id)->exists())->toBeFalse();
});

// ── La asunción definitiva ──────────────────────────────────────

test('el cese anticipado del Prefecto prepara la asunción definitiva del Viceprefecto', function () {
    $cese = $this->servicio->registrar($this->prefecto->id, [
        'tipo_movimiento'    => TipoMovimientoPersonal::CESACION_FUNCIONES->value,
        'subtipo_movimiento' => SubtipoMovimientoPersonal::RENUNCIA->value,
        'descripcion'        => 'Renuncia aceptada por el Consejo',
        'fecha_efectiva'     => $this->hoy,
        'resolucion_numero'  => 'RES-CP-2026-020',
    ]);
    $cese = ($this->registrar)($cese->id);

    $asuncion = MovimientoPersonal::where('movimiento_relacionado_id', $cese->id)
        ->where('tipo_movimiento', TipoMovimientoPersonal::ASUNCION_DEFINITIVA->value)
        ->firstOrFail();

    expect($asuncion->servidor_id)->toBe($this->vice->id)
        ->and($asuncion->puesto_destino_id)->toBe($this->puestoPrefecto->id)
        ->and($asuncion->fecha_efectiva->toDateString())->toBe(now()->addDay()->toDateString())
        ->and($asuncion->instrumento)->toBe(InstrumentoActo::ACTO_AUTORIDAD);

    // Talento Humano completa la resolución del Consejo y lo registra.
    $this->servicio->actualizarBorrador($asuncion, ['resolucion_numero' => 'RES-CP-2026-021', 'fecha_efectiva' => $this->hoy]);
    ($this->registrar)($asuncion->id);

    $vigente = $this->vice->fresh('contratoVigente')->contratoVigente;

    expect($vigente->puesto_id)->toBe($this->puestoPrefecto->id)
        ->and((float) $vigente->remuneracion)->toBe(5060.0)
        ->and($vigente->fecha_fin->toDateString())->toBe('2027-05-13');

    // Ahora es el titular: firma como Prefecto, sin «(S)».
    $firma = app(FirmanteAccionPersonalService::class)->resolver(RolFirmaAccionPersonal::AUTORIDAD_NOMINADORA, $this->hoy);
    expect($firma['servidor']?->id)->toBe($this->vice->id)
        ->and($firma['subrogado'])->toBeFalse();

    // El cese no se anula con la asunción registrada; la asunción sí, y lo devuelve.
    expect(fn () => $this->estados->transicionar($cese->fresh(), EstadoAccionPersonal::ANULADA, ['motivo_anulacion' => 'x']))
        ->toThrow(ReglaNegocioException::class, 'anúlela antes');

    $this->estados->transicionar($asuncion->fresh(), EstadoAccionPersonal::ANULADA, ['motivo_anulacion' => 'Se revisa.']);

    expect($this->vice->fresh('contratoVigente')->contratoVigente->puesto_id)->toBe($this->puestoVice->id)
        ->and((float) $this->vice->fresh('contratoVigente')->contratoVigente->remuneracion)->toBe(4048.0);
});

test('la asunción pendiente se ve en la pestaña, y el aviso de que no hay Prefecto', function () {
    $cese = ($this->registrar)($this->servicio->registrar($this->prefecto->id, [
        'tipo_movimiento'    => TipoMovimientoPersonal::CESACION_FUNCIONES->value,
        'subtipo_movimiento' => SubtipoMovimientoPersonal::RENUNCIA->value,
        'descripcion'        => 'Renuncia aceptada por el Consejo',
        'fecha_efectiva'     => $this->hoy,
        'resolucion_numero'  => 'RES-CP-2026-040',
    ])->id);

    $asuncion = MovimientoPersonal::where('movimiento_relacionado_id', $cese->id)
        ->where('tipo_movimiento', TipoMovimientoPersonal::ASUNCION_DEFINITIVA->value)
        ->firstOrFail();

    $filas = collect($this->getJson('/api/v1/expediente/autoridades-electas')->assertOk()->json('datos'))
        ->keyBy('servidor.id');

    // La fila del Viceprefecto decía «—» mientras su asunción esperaba en la
    // bandeja: nadie se enteraba de que el relevo estaba a medio hacer.
    expect($filas[$this->vice->id]['asuncion']['id'])->toBe($asuncion->id)
        ->and($filas[$this->vice->id]['asuncion']['dignidad'])->toBe($this->puestoPrefecto->cargo?->nombre)
        ->and($filas[$this->vice->id]['asuncion']['fecha_efectiva'])->toBe(now()->addDay()->toDateString())
        // Y lo que lo hace urgente: ya no hay quien firme como autoridad
        // nominadora. La pantalla lo avisa a partir de esto.
        ->and($filas->every(fn (array $f) => $f['es_prefecto'] === false))->toBeTrue();

    // Cuando surte efecto deja de ser «lo que sigue»: ya es su puesto. El
    // documento no se toca: desde el #675 la asunción lo hereda del cese.
    $this->servicio->actualizarBorrador($asuncion, ['fecha_efectiva' => $this->hoy]);
    ($this->registrar)($asuncion->id);

    $filas = collect($this->getJson('/api/v1/expediente/autoridades-electas')->assertOk()->json('datos'))
        ->keyBy('servidor.id');

    expect($filas[$this->vice->id]['asuncion'])->toBeNull()
        ->and($filas[$this->vice->id]['es_prefecto'])->toBeTrue();
});

test('la asunción se suscribe con el documento que heredó, sin tocar nada más', function () {
    $cese = ($this->registrar)($this->servicio->registrar($this->prefecto->id, [
        'tipo_movimiento'    => TipoMovimientoPersonal::CESACION_FUNCIONES->value,
        'subtipo_movimiento' => SubtipoMovimientoPersonal::FALLECIMIENTO->value,
        'descripcion'        => 'Fallecimiento del Prefecto Provincial',
        'fecha_efectiva'     => $this->hoy,
        'resolucion_numero'  => 'PARTIDA-DEF-2026-0007',
    ])->id);

    $asuncion = MovimientoPersonal::where('movimiento_relacionado_id', $cese->id)
        ->where('tipo_movimiento', TipoMovimientoPersonal::ASUNCION_DEFINITIVA->value)
        ->firstOrFail();

    // Lo que importa: pasa a suscrita tal como nació. Antes reventaba aquí con
    // «no se puede suscribir sin el documento de origen» y no había dónde
    // ponerlo, así que la institución se quedaba sin Prefecto en funciones
    // —el que firma las acciones de personal de todos los demás— hasta que
    // alguien lo arreglara por base de datos.
    $suscrita = $this->estados->transicionar($asuncion, EstadoAccionPersonal::SUSCRITA);

    expect($suscrita->estado)->toBe(EstadoAccionPersonal::SUSCRITA)
        ->and($suscrita->resolucion_numero)->toBe('PARTIDA-DEF-2026-0007');
});

test('el fin del período no prepara asunción: termina también el del Viceprefecto', function () {
    ContratoServidor::where('servidor_id', $this->prefecto->id)->update(['fecha_fin' => now()->subDay()->toDateString()]);

    $this->artisan('sgth:acciones:aplicar-vigentes')->assertSuccessful();

    expect(MovimientoPersonal::where('tipo_movimiento', TipoMovimientoPersonal::ASUNCION_DEFINITIVA->value)->exists())->toBeFalse();
});

// ── La designación del Consejo ──────────────────────────────────
//
// Cuando falta el Viceprefecto —asumió la Prefectura, renunció—, el Consejo
// Provincial designa al nuevo por resolución, de una terna del Prefecto
// (COOTAD Art. 47 n; TH, 2026-10-19). No firma acta de posesión.

test('al Viceprefecto que designa el Consejo lo respalda la resolución, y termina con el Prefecto', function () {
    // La Viceprefectura queda vacante.
    $this->vice->contratoVigente->update(['estado' => 'terminado', 'fecha_fin' => now()->subDay()->toDateString()]);
    $designado = Servidor::create([
        'cedula' => '8699999999', 'nombre' => 'Designado', 'apellido' => 'Por el Consejo', 'regimen_laboral' => 'losep',
    ]);

    $designar = fn (array $extra = []) => $this->postJson("/api/v1/expediente/servidores/{$designado->id}/movimientos", [
        'clase'             => 'inicio_periodo',
        'causal'            => 'designacion_del_consejo',
        'descripcion'       => 'Designación del Viceprefecto por el Consejo Provincial',
        'fecha_efectiva'    => $this->hoy,
        'unidad_destino_id' => $this->viceprefectura->id,
        'puesto_destino_id' => $this->puestoVice->id,
        ...$extra,
    ]);

    // Sin la resolución no empieza: la credencial del CNE no se le pide.
    $designar()->assertStatus(422)
        ->assertJsonPath('mensaje', fn (string $m) => str_contains($m, 'resolución del Consejo Provincial'));

    $id = $designar([
        'acto_origen_tipo'    => 'resolucion',
        'acto_origen_numero'  => 'RES-CP-2026-031',
        'acto_origen_fecha'   => now()->subDays(3)->toDateString(),
        'acta_posesion_numero' => 'ACTA-NO-VA',
        // El fin que se mande no cuenta: termina con el período del Prefecto.
        'fecha_fin_propuesta' => now()->addYears(3)->toDateString(),
    ])->assertCreated()->json('datos.id');

    $acto = MovimientoPersonal::findOrFail($id);
    expect($acto->subtipoEfectivo())->toBe(SubtipoMovimientoPersonal::DESIGNACION_DEL_CONSEJO)
        ->and($acto->instrumento)->toBe(InstrumentoActo::ACTO_AUTORIDAD)
        ->and($acto->fecha_fin_propuesta->toDateString())->toBe('2027-05-13')
        ->and($acto->credencial_cne_numero)->toBeNull()
        ->and($acto->acta_posesion_numero)->toBeNull();

    ($this->registrar)($id);

    // Es una autoridad más: la subrogación por ley y la asunción lo encuentran.
    $vinculo = $designado->fresh('contratoVigente')->contratoVigente;
    expect($vinculo->tipo_nombramiento)->toBe(TipoNombramiento::ELECCION_POPULAR)
        ->and($vinculo->numero_contrato)->toBe('RES-CP-2026-031')
        ->and($vinculo->fecha_fin->toDateString())->toBe('2027-05-13')
        ->and(app(AutoridadElectaService::class)->viceprefecto()?->id)->toBe($vinculo->id);

    $fila = collect($this->getJson('/api/v1/expediente/autoridades-electas')->assertOk()->json('datos'))
        ->firstWhere('servidor.id', $designado->id);
    expect($fila['designacion'])->toBe('RES-CP-2026-031')
        ->and($fila['credencial'])->toBeNull();

    $html = view('pdf.expediente.constancia-autoridad', [
        'movimiento'         => $acto->fresh(),
        'anulada'            => false,
        'servidor'           => $designado,
        'firmaTalentoHumano' => ['rotulo' => RolFirmaAccionPersonal::RESPONSABLE_TALENTO_HUMANO->rotuloDocumento(), 'nombre' => null, 'cargo' => 'Director/a de Talento Humano'],
        'logo'               => public_path('images/logo-gadpe.png'),
    ])->render();

    expect($html)->toContain('Resolución del Consejo Provincial N.º RES-CP-2026-031')
        ->toContain('COOTAD, Art. 47 literal n')
        ->not->toContain('Credencial del CNE');
});

test('sin un Prefecto en funciones, no hay con quién terminar', function () {
    $this->prefecto->contratoVigente->update(['estado' => 'terminado']);
    $designado = Servidor::create([
        'cedula' => '8699999998', 'nombre' => 'Designado', 'apellido' => 'Sin Prefecto', 'regimen_laboral' => 'losep',
    ]);

    $this->postJson("/api/v1/expediente/servidores/{$designado->id}/movimientos", [
        'clase'              => 'inicio_periodo',
        'causal'             => 'designacion_del_consejo',
        'descripcion'        => 'Designación del Viceprefecto por el Consejo Provincial',
        'fecha_efectiva'     => $this->hoy,
        'unidad_destino_id'  => $this->viceprefectura->id,
        'puesto_destino_id'  => $this->puestoVice->id,
        'acto_origen_tipo'   => 'resolucion',
        'acto_origen_numero' => 'RES-CP-2026-032',
        'acto_origen_fecha'  => $this->hoy,
    ])->assertStatus(422)
        ->assertJsonPath('mensaje', fn (string $m) => str_contains($m, 'No hay un Prefecto en funciones'));
});

test('los inicios de antes quedaron como elección', function () {
    $migracion = require database_path('migrations/2026_11_13_000000_causales_del_inicio_del_periodo.php');
    $migracion->down();

    $antiguo = MovimientoPersonal::create([
        'servidor_id' => $this->vice->id, 'tipo_movimiento' => 'inicio_periodo', 'estado' => 'registrada',
        'categoria' => \App\Enums\CategoriaEventoVinculo::ACCION_DE_PERSONAL,
        'descripcion' => 'Posesión de antes de la causal', 'fecha_efectiva' => '2023-05-15',
        'codigo_registro' => 'AU-2023-0001', 'autorizado_por' => $this->director->id,
    ]);

    $migracion->up();

    expect($antiguo->fresh()->subtipoEfectivo())->toBe(SubtipoMovimientoPersonal::ELECCION);
});

// ── Constancia, pantalla y catálogo ─────────────────────────────

test('la constancia del acto de autoridad lleva su número AU y la firma de Talento Humano', function () {
    $licencia = ($this->registrar)(($this->licencia)($this->vice, $this->hoy, now()->addDays(2)->toDateString())->json('datos.id'));

    expect($licencia->fecha_suscripcion)->not->toBeNull()
        ->and($licencia->firmante_autoridad_nombre)->toBeNull();

    // El nombre del archivo va en la cabecera y dice qué documento es: a una
    // autoridad electa no se le emite acción de personal (hallazgo N1).
    $this->get("/api/v1/expediente/movimientos/{$licencia->id}/accion-personal-pdf")
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf')
        ->assertHeader('content-disposition', 'inline; filename="constancia_'.$licencia->codigo_registro.'.pdf"');

    $html = view('pdf.expediente.constancia-autoridad', [
        'movimiento'         => $licencia->fresh(),
        'anulada'            => false,
        'servidor'           => $this->vice,
        'firmaTalentoHumano' => ['rotulo' => RolFirmaAccionPersonal::RESPONSABLE_TALENTO_HUMANO->rotuloDocumento(), 'nombre' => null, 'cargo' => 'Director/a de Talento Humano'],
        'logo'               => public_path('images/logo-gadpe.png'),
    ])->render();

    expect($html)->toContain('Acto de autoridad electa')
        ->toContain($licencia->codigo_registro)
        ->toContain('Con remuneración')
        ->toContain('RES-CP-2026-014');
});

test('la pantalla enseña la licencia en curso y quién subroga', function () {
    $licencia = ($this->registrar)(($this->licencia)($this->prefecto, $this->hoy, now()->addDays(10)->toDateString())->json('datos.id'));
    ($this->registrar)(($this->subrogacionDe)($licencia)->id, ['dictamen_presupuestario_ref' => 'CP-2026-032']);

    $filas = collect($this->getJson('/api/v1/expediente/autoridades-electas')->assertOk()->json('datos'))->keyBy('servidor.id');

    expect($filas[$this->prefecto->id]['es_prefecto'])->toBeTrue()
        ->and($filas[$this->prefecto->id]['ausencia']['id'])->toBe($licencia->id)
        ->and($filas[$this->prefecto->id]['subrogacion']['rol'])->toBe('subrogado')
        ->and($filas[$this->vice->id]['subrogacion']['rol'])->toBe('subrogante');
});

test('el catálogo trae la licencia del Consejo para la autoridad, y la «según su régimen» ya no', function () {
    $clases = collect($this->getJson('/api/v1/expediente/acciones-personal/catalogo')->assertOk()->json('datos.clases'))
        ->keyBy('codigo');

    expect($clases['licencia_consejo']['nombramientos_elegibles'])->toBe(['eleccion_popular'])
        ->and($clases['licencia_consejo']['pide_datos_de_licencia_del_consejo'])->toBeTrue()
        ->and($clases['licencia_consejo']['pide_periodo'])->toBeTrue()
        ->and($clases['asuncion_definitiva']['se_crea_desde_formulario'])->toBeFalse()
        ->and($clases['licencia_sin_remuneracion']['nombramientos_elegibles'])->not->toContain('eleccion_popular');
});

// ── La cita del COOTAD (hallazgo N4) ───────────────────────────

/*
| El Art. 51 solo dice que al Prefecto lo subroga el Viceprefecto «en los casos
| expresamente señalados en la ley»: no señala ninguno. Los dos casos que el
| sistema aplica —la ausencia mayor a tres días y el asumir hasta terminar el
| período— están en el Art. 52, atribuciones del viceprefecto, numeral 1, que
| es la base legal que el #680 ya dejó impresa en la constancia.
|
| Estas dos citas no son comentarios: se guardan en el acto y salen en el papel.
*/

test('la subrogación por ley registrada a mano cita el Art. 52 núm. 1', function () {
    // Por este camino la cita es la observación por defecto del servicio. La
    // que prepara sola la licencia trae la suya —«Preparada al registrarse la
    // licencia…»—, así que no pasa por aquí.
    $this->postJson('/api/v1/expediente/autoridades-electas/subrogacion-por-ley', [
        'motivo'            => 'vacaciones',
        'resolucion_numero' => 'OF-PREF-2026-221',
        'fecha_inicio'      => '2026-12-01',
        'fecha_fin'         => '2026-12-12',
    ])->assertCreated();

    // La cita va en la fila de la subrogación, que es la que enseña
    // «Ausencias y reemplazos»; el movimiento no la lleva.
    $observacion = Subrogacion::where('servidor_subrogante_id', $this->vice->id)
        ->latest('id')->firstOrFail()->observacion;

    expect($observacion)->toContain('COOTAD Art. 52 núm. 1')
        ->and($observacion)->not->toContain('Art. 51');
});

test('el rechazo por ausencia corta cita el Art. 52 núm. 1', function () {
    $this->postJson('/api/v1/expediente/autoridades-electas/subrogacion-por-ley', [
        'motivo'            => 'vacaciones',
        'resolucion_numero' => 'OF-PREF-2026-222',
        'fecha_inicio'      => '2026-12-01',
        'fecha_fin'         => '2026-12-03',
    ])->assertStatus(422)
        ->assertJsonPath('mensaje', fn (string $m) => str_contains($m, 'COOTAD Art. 52 núm. 1')
            && ! str_contains($m, 'Art. 51'));
});

test('la descripción de la asunción definitiva cita el Art. 52 núm. 1', function () {
    $cese = ($this->registrar)($this->servicio->registrar($this->prefecto->id, [
        'tipo_movimiento'    => TipoMovimientoPersonal::CESACION_FUNCIONES->value,
        'subtipo_movimiento' => SubtipoMovimientoPersonal::RENUNCIA->value,
        'descripcion'        => 'Renuncia aceptada por el Consejo',
        'fecha_efectiva'     => $this->hoy,
        'resolucion_numero'  => 'RES-CP-2026-021',
    ])->id);

    $asuncion = MovimientoPersonal::where('movimiento_relacionado_id', $cese->id)
        ->where('tipo_movimiento', TipoMovimientoPersonal::ASUNCION_DEFINITIVA->value)
        ->firstOrFail();

    // Hasta aquí el mismo expediente llevaba la cita buena en la base legal
    // —«COOTAD Arts. 52 núm. 1 y 336»— y la mala en esta descripción.
    expect($asuncion->descripcion)->toContain('Art. 52 núm. 1 del COOTAD')
        ->and($asuncion->descripcion)->not->toContain('Art. 51');
});

// ── La designación es solo de la Viceprefectura (hallazgo N15) ──

/*
| El COOTAD Art. 47 n le da al Consejo designar al Viceprefecto cuando esa
| dignidad queda vacante. La regla estaba escrita en la línea de ayuda del
| formulario y en ninguna parte más: el selector ofrecía las dos dignidades y
| `completarDesignacion()` no miraba cuál se había elegido.
|
| No se colaba de milagro —la paraban guardas ajenos—, pero con mensajes que
| hablan de otra cosa: «El período termina después de empezar», sobre una fecha
| de fin que este formulario ni siquiera enseña.
*/

test('el Consejo no designa a la Prefectura, y lo dice por su nombre', function () {
    $designado = Servidor::create([
        'cedula' => '8698888888', 'nombre' => 'Designado', 'apellido' => 'A la Prefectura', 'regimen_laboral' => 'losep',
    ]);

    $respuesta = $this->postJson("/api/v1/expediente/servidores/{$designado->id}/movimientos", [
        'clase'             => 'inicio_periodo',
        'causal'            => 'designacion_del_consejo',
        'descripcion'       => 'Designación por el Consejo Provincial',
        'fecha_efectiva'    => $this->hoy,
        'unidad_destino_id' => $this->prefectura->id,
        'puesto_destino_id' => $this->puestoPrefecto->id,
        'acto_origen_tipo'   => 'resolucion',
        'acto_origen_numero' => 'RES-CP-2026-040',
        'acto_origen_fecha'  => now()->subDays(3)->toDateString(),
    ])->assertStatus(422);

    $mensaje = $respuesta->json('mensaje');

    expect($mensaje)->toContain('la Prefectura no se designa')
        ->and($mensaje)->toContain('COOTAD Art. 47 n')
        // Dice qué corresponde en su lugar, no solo que está mal.
        ->and($mensaje)->toContain('asunción definitiva')
        // Y ya no es el guarda de la duración hablando de un campo invisible.
        ->and($mensaje)->not->toContain('termina después de empezar');
});

test('el formulario sabe cuál de las dos dignidades es la Prefectura', function () {
    $dignidades = collect(app(AutoridadElectaService::class)->dignidades());

    $prefectura = $dignidades->firstWhere('puesto_id', $this->puestoPrefecto->id);
    $viceprefectura = $dignidades->firstWhere('puesto_id', $this->puestoVice->id);

    // De aquí sale el filtro del selector: sin esto la pantalla no puede
    // saber cuál no ofrecer.
    expect($prefectura['es_prefectura'])->toBeTrue()
        ->and($viceprefectura['es_prefectura'])->toBeFalse();
});

// ── La ausencia es la de este período (hallazgo N17) ────────────

/*
| `ausenciaEnCurso()` recibía el contrato y consultaba solo por `servidor_id`:
| nunca miraba de qué vínculo era la licencia. Con la Prefecta ya en un período
| nuevo, la pestaña le mostraba una licencia del período anterior —el que
| terminó con su renuncia— como si estuviera ausente ahora.
*/

test('la licencia del período anterior no sale en el período nuevo', function () {
    $licencia = ($this->registrar)(($this->licencia)(
        $this->prefecto, now()->addDays(3)->toDateString(), now()->addDays(20)->toDateString()
    )->json('datos.id'));

    $filas = fn () => collect($this->getJson('/api/v1/expediente/autoridades-electas')->assertOk()->json('datos'))
        ->keyBy('servidor.id');

    // Con el vínculo de ahora, la licencia es suya y se ve.
    expect(($filas())[$this->prefecto->id]['ausencia']['id'])->toBe($licencia->id);

    // Termina ese período y empieza otro, posterior a la licencia.
    $anterior = $this->prefecto->contratoVigente;
    $anterior->update(['estado' => 'terminado', 'fecha_fin' => now()->addDays(25)->toDateString()]);

    $nuevo = $anterior->replicate();
    $nuevo->fill([
        'estado'       => 'vigente',
        'fecha_inicio' => now()->addDays(26)->toDateString(),
        'fecha_fin'    => now()->addYears(4)->toDateString(),
    ])->save();

    // La licencia empieza antes de este vínculo: no es de este período. Antes
    // salía igual, porque la consulta solo miraba al servidor.
    expect(($filas())[$this->prefecto->id]['ausencia'])->toBeNull()
        // Y la licencia sigue ahí: no se tocó nada, solo dejó de atribuirse.
        ->and($licencia->fresh()->estado->value)->not->toBe('anulada');
});

/*
| La licencia del Consejo de una autoridad que ya cesó se aplicaba igual el día
| en que empezaba (hallazgo T5 de la tercera prueba). El cese se simula
| cerrando el vínculo: el de una autoridad tiene su propio trámite, y lo que
| se prueba es qué hace la licencia después.
*/
test('la licencia del Consejo que empieza después del cese no se aplica', function () {
    $licencia = ($this->registrar)(($this->licencia)($this->vice, now()->addWeek()->toDateString(), now()->addWeeks(2)->toDateString())->json('datos.id'));

    $this->vice->contratoVigente->update(['estado' => 'terminado', 'fecha_fin' => now()->toDateString()]);

    $resultado = $this->estados->aplicarVigentes(now()->addWeek()->toDateString(), $this->vice->id);

    expect(collect($resultado['fallidas'])->pluck('id')->all())->toBe([$licencia->id])
        ->and($resultado['fallidas'][0]['motivo'])->toContain('antes de que empezara la licencia')
        ->and($licencia->fresh()->efecto_aplicado_en)->toBeNull()
        ->and($licencia->fresh()->finEfectivo()->toDateString())->toBe(now()->toDateString());
});
