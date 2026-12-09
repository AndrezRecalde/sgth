<?php

namespace Tests\Feature\Expediente;

use App\Enums\EstadoAccionPersonal;
use App\Enums\InstrumentoActo;
use App\Enums\SubtipoMovimientoPersonal;
use App\Enums\TipoMovimientoPersonal;
use App\Enums\TipoNombramiento;
use App\Models\Estructura\Cargo;
use App\Models\Estructura\Puesto;
use App\Models\Estructura\UnidadAdministrativa;
use App\Models\Expediente\ContratoServidor;
use App\Models\Expediente\MovimientoPersonal;
use App\Models\Expediente\Servidor;
use App\Models\User;
use App\Services\Expediente\AccionPersonalPdfService;
use App\Services\Expediente\MovimientoPersonalService;
use App\Services\Expediente\MovimientoPersonalStateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
| Fase 6.1 del diseño de Acciones de Personal (6.5): el documento con el
| formato del Ministerio. La fecha de emisión es la de suscripción; el acto que
| la origina, en su casilla; la rejilla de las 23 casillas con la de la acción
| marcada; la base legal en la explicación; la modalidad del vínculo; el período
| en las temporales; el bloque de registro; y en la segunda página, a quién
| reemplaza, la posesión solo donde va y la notificación.
|
| Hoy es el lunes 12 de octubre de 2026.
*/
beforeEach(function () {
    // Sin quien firme no se suscribe: la máxima autoridad y Talento Humano,
    // ancladas y ocupadas, como en producción (hallazgo N14).
    organigramaDeFirmantesDePrueba();
    Role::firstOrCreate(['name' => 'admin-uath', 'guard_name' => 'sanctum']);
    permisosDeAccionesPersonal();
    $this->travelTo(Carbon::parse('2026-10-12 10:00'));

    $this->user = User::factory()->create();
    $this->user->assignRole('admin-uath');
    $this->actingAs($this->user, 'sanctum');

    $this->unidad = UnidadAdministrativa::create(['codigo' => 'DOC-MDT', 'nombre' => 'Dirección Administrativa', 'nivel' => 2]);
    $this->puesto = Puesto::create([
        'unidad_administrativa_id' => $this->unidad->id, 'plazas' => 1, 'activo' => true,
        'cargo_id' => Cargo::firstOrCreate(['nombre' => 'Analista Administrativo'])->id,
    ]);

    $this->contador = 0;
    $this->servidor = function (string $apellido, bool $conVinculo = true): Servidor {
        $this->contador++;
        $servidor = Servidor::create([
            'cedula' => str_pad((string) (6300000000 + $this->contador), 10, '0', STR_PAD_LEFT),
            'nombre' => 'Servidor', 'apellido' => $apellido, 'regimen_laboral' => 'losep',
        ]);
        if ($conVinculo) {
            ContratoServidor::create([
                'servidor_id' => $servidor->id, 'tipo_nombramiento' => TipoNombramiento::PERMANENTE->value,
                'unidad_administrativa_id' => $this->unidad->id, 'puesto_id' => $this->puesto->id,
                'fecha_inicio' => '2018-01-02', 'estado' => 'vigente',
            ]);
        }

        return $servidor->fresh();
    };

    /** Una acción ya registrada, con su número. */
    $this->accion = fn (Servidor $servidor, array $datos) => MovimientoPersonal::create([
        'servidor_id' => $servidor->id, 'estado' => EstadoAccionPersonal::REGISTRADA,
        'codigo_registro' => 'AP-2026-'.str_pad((string) (++$this->contador), 4, '0', STR_PAD_LEFT),
        'descripcion' => 'Explicación de Talento Humano.', 'fecha_efectiva' => '2026-11-01',
        'fecha_suscripcion' => '2026-10-12', 'fecha_registro' => '2026-10-13',
        'unidad_origen_id' => $this->unidad->id, 'puesto_origen_id' => $this->puesto->id,
        ...$datos,
    ]);

    $this->html = function (MovimientoPersonal $m): string {
        ['vista' => $vista, 'datos' => $datos] = app(AccionPersonalPdfService::class)->documento($m->id);

        return view($vista, $datos)->render();
    };

    /** El texto de la casilla marcada en la rejilla, sin el marcado. */
    $this->marcada = function (string $html): array {
        preg_match_all('/<td class="marcada"[^>]*>(.*?)<\/td>/s', $html, $m);

        return array_map(fn ($c) => trim(preg_replace('/\s+/', ' ', strip_tags(str_replace('</span>', '</span> ', $c)))), $m[1]);
    };
});

test('la emisión es la de suscripción, el acto de origen sale en su casilla y la cesación marca su causal', function () {
    $renuncia = ($this->accion)(($this->servidor)('Renunciante'), [
        'tipo_movimiento' => TipoMovimientoPersonal::CESACION_FUNCIONES->value,
        'subtipo_movimiento' => SubtipoMovimientoPersonal::RENUNCIA->value,
        'acto_origen_tipo' => 'resolucion', 'acto_origen_numero' => 'RES-GADPE-2026-015', 'acto_origen_fecha' => '2026-10-10',
    ]);
    $html = ($this->html)($renuncia);

    // La fecha de emisión va en el recuadro del encabezado (2026-12-09); la de
    // vigencia, escrita, en la ficha.
    expect($html)->toMatch('/<td class="l">Fecha<\/td>\s*<td class="v">12\/10\/2026<\/td>/')
        ->and($html)->not->toContain('<td class="v">01/11/2026</td>')
        ->and($html)->toContain('RES-GADPE-2026-015')
        ->and($html)->toContain('10/10/2026')
        // La acción de antes de la 6.1, sin base guardada, imprime la de su causal.
        ->and($html)->toContain('LOSEP Art. 47 a; Reglamento Art. 102')
        ->and(($this->marcada)($html))->toBe(['X Renuncia'])
        // Registro y control.
        ->and($html)->toContain('Registro y control')
        ->and($html)->toContain('13/10/2026')
        // La cesación no lleva posesión, y sí notificación.
        ->and($html)->not->toContain('Posesión del cargo')
        ->and($html)->toContain('Razón de la negativa');

    // La casilla del acto de origen marcada es la de la resolución.
    expect($html)->toMatch('/<span class="caja">X<\/span>Resolución/');
});

test('la sanción y la cesación sin casilla propia van en «Otro» con su nombre', function () {
    $multa = ($this->accion)(($this->servidor)('Sancionado'), [
        'tipo_movimiento' => TipoMovimientoPersonal::REGIMEN_DISCIPLINARIO->value,
        'subtipo_movimiento' => SubtipoMovimientoPersonal::SANCION_PECUNIARIA->value,
    ]);
    expect(($this->marcada)(($this->html)($multa)))->toBe(['X Otro: Sanción Disciplinaria: sanción pecuniaria administrativa']);

    $fallecimiento = ($this->accion)(($this->servidor)('Fallecido'), [
        'tipo_movimiento' => TipoMovimientoPersonal::CESACION_FUNCIONES->value,
        'subtipo_movimiento' => SubtipoMovimientoPersonal::FALLECIMIENTO->value,
    ]);
    expect(($this->marcada)(($this->html)($fallecimiento)))->toBe(['X Otro: Cesación de Funciones: fallecimiento']);
});

test('el ingreso lleva la posesión y dice a quién reemplaza en el puesto', function () {
    $anterior = ($this->servidor)('Saliente');
    ($this->accion)($anterior, [
        'tipo_movimiento' => TipoMovimientoPersonal::CESACION_FUNCIONES->value,
        'subtipo_movimiento' => SubtipoMovimientoPersonal::RENUNCIA->value,
        'codigo_registro' => 'AP-2026-0100', 'fecha_efectiva' => '2026-09-30',
    ]);

    $ingreso = ($this->accion)(($this->servidor)('Entrante', false), [
        'tipo_movimiento' => TipoMovimientoPersonal::INGRESO->value,
        'unidad_origen_id' => null, 'puesto_origen_id' => null,
        'unidad_destino_id' => $this->unidad->id, 'puesto_destino_id' => $this->puesto->id,
        'tipo_nombramiento_propuesto' => TipoNombramiento::PERMANENTE->value,
    ]);
    $html = ($this->html)($ingreso);

    expect(($this->marcada)($html))->toBe(['X Ingreso'])
        ->and($html)->toContain('Posesión del cargo')
        ->and($html)->toContain('Reemplaza a')
        ->and($html)->toContain('Saliente Servidor')
        ->and($html)->toContain('Quien cesó por')
        ->and($html)->toContain('AP-2026-0100')
        // La modalidad propuesta.
        ->and($html)->toContain('Nombramiento Permanente')
        ->and($html)->toContain('LOSEP Arts. 16 a 18; Reglamento a la LOSEP Art. 19');
});

// ── La modalidad de origen (T13) ────────────────────────────────

/*
| El documento buscaba la modalidad de origen en los contratos al imprimir: el
| de fecha de inicio estrictamente anterior, así que el traslado del mismo día
| del ingreso salía con «Modalidad —» en las dos columnas; y como el definitivo
| cambia el contrato en el sitio, su reimpresión decía la modalidad de después
| (hallazgo T13 de la tercera prueba). Ahora se congela en la acción.
*/
test('el traslado del mismo día del ingreso dice la modalidad', function () {
    $servidor = ($this->servidor)('Mismo día', false);
    ContratoServidor::create([
        'servidor_id' => $servidor->id, 'tipo_nombramiento' => TipoNombramiento::PERMANENTE->value,
        'unidad_administrativa_id' => $this->unidad->id, 'puesto_id' => $this->puesto->id,
        'fecha_inicio' => '2026-11-01', 'estado' => 'vigente',
    ]);

    // Una acción de antes de la columna, sin la modalidad congelada. El
    // traslado de un permanente se guarda como el traspaso de siempre.
    $traslado = ($this->accion)($servidor, [
        'tipo_movimiento' => TipoMovimientoPersonal::CAMBIO_ADMINISTRATIVO->value,
        'subtipo_movimiento' => SubtipoMovimientoPersonal::TRASPASO->value,
        'clase' => 'traslado',
        'unidad_destino_id' => $this->unidad->id, 'puesto_destino_id' => $this->puesto->id,
    ]);

    expect(substr_count(($this->html)($traslado), 'Nombramiento Permanente'))->toBe(2);
});

test('la acción congela la modalidad de origen, y la reimpresión la respeta', function () {
    $servidor = ($this->servidor)('Provisional', false);
    $contrato = ContratoServidor::create([
        'servidor_id' => $servidor->id, 'tipo_nombramiento' => TipoNombramiento::PROVISIONAL->value,
        'unidad_administrativa_id' => $this->unidad->id, 'puesto_id' => $this->puesto->id,
        'fecha_inicio' => '2026-01-05', 'estado' => 'vigente',
    ]);

    $renuncia = app(MovimientoPersonalService::class)->registrar($servidor->id, [
        'tipo_movimiento'    => TipoMovimientoPersonal::CESACION_FUNCIONES->value,
        'subtipo_movimiento' => SubtipoMovimientoPersonal::RENUNCIA->value,
        'descripcion'        => 'Renuncia voluntaria',
        'fecha_efectiva'     => '2026-11-01',
    ]);

    expect($renuncia->tipo_nombramiento_origen)->toBe(TipoNombramiento::PROVISIONAL);

    // El definitivo cambia el contrato en el sitio: la acción sigue diciendo
    // de dónde partía.
    $contrato->update(['tipo_nombramiento' => TipoNombramiento::PERMANENTE->value]);
    $definitivo = ($this->accion)($servidor, [
        'tipo_movimiento' => TipoMovimientoPersonal::NOMBRAMIENTO_DEFINITIVO->value,
        'tipo_nombramiento_origen' => TipoNombramiento::PROVISIONAL->value,
        'tipo_nombramiento_propuesto' => TipoNombramiento::PERMANENTE->value,
    ]);
    $html = ($this->html)($definitivo);

    expect($html)->toContain('Nombramiento Provisional')
        ->and($html)->toContain('Nombramiento Permanente');
});

test('la comisión dice el período y la institución en vez de la situación propuesta', function () {
    $comision = ($this->accion)(($this->servidor)('Comisionado'), [
        'tipo_movimiento' => TipoMovimientoPersonal::CAMBIO_ADMINISTRATIVO->value,
        'subtipo_movimiento' => SubtipoMovimientoPersonal::COMISION_CON_REMUNERACION->value,
        'fecha_inicio' => '2026-11-01', 'fecha_fin' => '2027-01-31', 'institucion_destino' => 'Ministerio de Salud Pública',
    ]);
    $html = ($this->html)($comision);

    expect(($this->marcada)($html))->toBe(['X Comisión de servicios'])
        ->and($html)->toContain('>Período<')
        ->and($html)->not->toContain('Situación propuesta')
        ->and($html)->toContain('Institución de destino')
        ->and($html)->toContain('Ministerio de Salud Pública')
        ->and($html)->toContain('31/01/2027')
        // La modalidad del vínculo que tenía.
        ->and($html)->toContain('Nombramiento Permanente')
        ->and($html)->toContain('LOSEP Art. 30')
        ->and($html)->not->toContain('Posesión del cargo');
});

/*
| El registro del contrato ocasional citaba los Arts. 16 a 18, que son los
| nombramientos: su base es el Art. 58 (hallazgo T15 de la tercera prueba).
*/
test('el registro del contrato ocasional cita el Art. 58; el ingreso por nombramiento, los Arts. 16 a 18', function () {
    $ocasional = ($this->accion)(($this->servidor)('Ocasional', false), [
        'tipo_movimiento' => TipoMovimientoPersonal::INGRESO->value,
        'tipo_nombramiento_propuesto' => TipoNombramiento::SERVICIOS_OCASIONALES->value,
        'instrumento' => InstrumentoActo::REGISTRO_CONTRATO->value,
    ]);
    $permanente = ($this->accion)(($this->servidor)('Permanente', false), [
        'tipo_movimiento' => TipoMovimientoPersonal::INGRESO->value,
        'tipo_nombramiento_propuesto' => TipoNombramiento::PERMANENTE->value,
    ]);

    expect($ocasional->fresh()->baseLegalImpresa())->toBe('LOSEP Art. 58')
        ->and($permanente->fresh()->baseLegalImpresa())->toBe('LOSEP Arts. 16 a 18; Reglamento a la LOSEP Art. 19');
});

test('la base legal se propone, se corrige en el borrador y se congela al suscribir', function () {
    $estados = app(MovimientoPersonalStateService::class);
    $borrador = fn (array $extra = []) => MovimientoPersonal::create([
        'servidor_id' => ($this->servidor)('Borrador')->id, 'estado' => EstadoAccionPersonal::BORRADOR,
        'tipo_movimiento' => TipoMovimientoPersonal::CESACION_FUNCIONES->value,
        'subtipo_movimiento' => SubtipoMovimientoPersonal::RENUNCIA->value,
        'descripcion' => 'Renuncia voluntaria.', 'fecha_efectiva' => '2026-11-01',
        'unidad_origen_id' => $this->unidad->id, 'puesto_origen_id' => $this->puesto->id,
        ...$extra,
    ]);

    $vacia = $borrador();
    expect($vacia->base_legal)->toBeNull()
        ->and($vacia->baseLegalDeLaClase())->toBe('LOSEP Art. 47 a; Reglamento Art. 102');
    $estados->transicionar($vacia, EstadoAccionPersonal::SUSCRITA, ['dictamen_presupuestario_ref' => 'DP-2026-010']);
    expect($vacia->fresh()->base_legal)->toBe('LOSEP Art. 47 a; Reglamento Art. 102');

    $corregida = $borrador(['base_legal' => 'LOSEP Art. 47 a; Reglamento Art. 102; Memorando GADPE-TH-2026-300']);
    $estados->transicionar($corregida, EstadoAccionPersonal::SUSCRITA, ['dictamen_presupuestario_ref' => 'DP-2026-011']);
    expect($corregida->fresh()->base_legal)->toBe('LOSEP Art. 47 a; Reglamento Art. 102; Memorando GADPE-TH-2026-300');
});

test('el formulario recibe la base de cada clase, y el acto de origen va con su número', function () {
    $clases = collect($this->getJson('/api/v1/expediente/acciones-personal/catalogo')->assertOk()->json('datos.clases'))
        ->keyBy('codigo');

    expect($clases['traslado']['base_legal'])->toBe('LOSEP Arts. 35 y 36')
        ->and($clases['encargo']['base_legal'])->toBe('LOSEP Art. 127; Reglamento a la LOSEP Art. 271');

    $servidor = ($this->servidor)('Formulario');
    $this->postJson("/api/v1/expediente/servidores/{$servidor->id}/movimientos", [
        'clase' => 'cesacion', 'causal' => 'renuncia', 'descripcion' => 'Renuncia.', 'fecha_efectiva' => '2026-11-01',
        'acto_origen_tipo' => 'resolucion',
    ])->assertStatus(422)->assertJsonValidationErrors(['acto_origen_numero'], 'errores');
});

// ── El estilo de casa (revisión de los PDF, 2026-12-08) ─────────

/*
| La revisión de los PDF encontró el membrete con el nombre de la dirección
| escrito a mano (A2), el rótulo «RECURSOS HUMANOS» sobre la firma de Talento
| Humano (M2), los cargos de las firmas con «/a» (M3), la toma de posesión con
| «Funcionario» para todos (M4), la fecha con «del» y el cero a la izquierda
| (M1) y la sentencia de la restitución coja si faltaba un dato (B5).
*/
test('el membrete dice la unidad de Talento Humano de Estructura, y la firma, «TALENTO HUMANO»', function () {
    UnidadAdministrativa::where('es_unidad_talento_humano', true)
        ->update(['nombre' => 'Gestión de Talento Humano y Riesgos Laborales']);

    $html = ($this->html)(($this->accion)(($this->servidor)('Membrete'), [
        'tipo_movimiento' => TipoMovimientoPersonal::CESACION_FUNCIONES->value,
        'subtipo_movimiento' => SubtipoMovimientoPersonal::RENUNCIA->value,
    ]));

    expect($html)->toContain('Gestión de Talento Humano y Riesgos Laborales')
        ->and($html)->not->toContain('Dirección de Gestión de Talento Humano')
        ->and($html)->toContain('<div class="firma-rotulo">TALENTO HUMANO</div>')
        ->and($html)->not->toContain('RECURSOS HUMANOS');
});

test('el cargo de cada firma se escribe con el género de quien firmó', function () {
    $firmantes = organigramaDeFirmantesDePrueba();
    $firmantes['autoridad']->update(['genero' => 'femenino']);
    $firmantes['talento_humano']->update(['genero' => 'femenino']);

    $accion = ($this->accion)(($this->servidor)('Firmado'), [
        'tipo_movimiento' => TipoMovimientoPersonal::CESACION_FUNCIONES->value,
        'subtipo_movimiento' => SubtipoMovimientoPersonal::RENUNCIA->value,
        'firmante_autoridad_id' => $firmantes['autoridad']->id,
        'firmante_autoridad_nombre' => 'Quiñónez Marcela', 'firmante_autoridad_cargo' => 'Prefecto/a Provincial',
        'firmante_th_id' => $firmantes['talento_humano']->id,
        'firmante_th_nombre' => 'Valencia Rosa', 'firmante_th_cargo' => 'Director/a de Talento Humano (S)',
    ]);
    $html = ($this->html)($accion);

    expect($html)->toContain('<p class="firma-cargo">Prefecta Provincial</p>')
        ->and($html)->toContain('<p class="firma-cargo">Directora de Talento Humano (S)</p>')
        // El dato sellado no cambia: se escribe al imprimir.
        ->and($accion->fresh()->firmante_th_cargo)->toBe('Director/a de Talento Humano (S)');

    // Sin género registrado, como está.
    $firmantes['autoridad']->update(['genero' => null]);

    expect(($this->html)($accion))->toContain('<p class="firma-cargo">Prefecto/a Provincial</p>');
});

test('la servidora toma posesión como «Funcionaria»', function () {
    $servidora = ($this->servidor)('Entrante', false);
    $servidora->update(['genero' => 'femenino']);

    $ingreso = ($this->accion)($servidora, [
        'tipo_movimiento' => TipoMovimientoPersonal::INGRESO->value,
        'unidad_origen_id' => null, 'puesto_origen_id' => null,
        'unidad_destino_id' => $this->unidad->id, 'puesto_destino_id' => $this->puesto->id,
        'tipo_nombramiento_propuesto' => TipoNombramiento::PERMANENTE->value,
    ]);

    expect(($this->html)($ingreso))->toContain('<p class="firma-cargo">Funcionaria</p>');

    // Sin género, la forma de siempre.
    $servidora->update(['genero' => null]);

    expect(($this->html)($ingreso))->toContain('<p class="firma-cargo">Funcionario</p>');
});

test('la sentencia de la restitución se arma con los datos que hay', function () {
    $restitucion = ($this->accion)(($this->servidor)('Restituido', false), [
        'tipo_movimiento' => TipoMovimientoPersonal::RESTITUCION->value,
        'unidad_origen_id' => null, 'puesto_origen_id' => null,
        'unidad_destino_id' => $this->unidad->id, 'puesto_destino_id' => $this->puesto->id,
        'causa_judicial_numero' => '08371-2026-00456', 'unidad_judicial' => null,
        'fecha_sentencia' => '2026-09-01', 'fecha_ejecutoria' => null,
    ]);
    $html = preg_replace('/\s+/', ' ', ($this->html)($restitucion));

    expect($html)->toContain('causa N.º 08371-2026-00456; dictada el 01/09/2026 (LOSEP Art. 46).')
        ->and($html)->not->toContain('ejecutoriada el (')
        ->and($html)->not->toContain(', ;');
});

// ── El encabezado del formato y los bordes (2026-12-09) ─────────

/*
| El usuario revisó una acción y eligió, con demostraciones, el encabezado en
| recuadro y la ficha del servidor de otro formato en uso, con bordes en todo
| el documento. El recuadro dice «ACCIÓN DE PERSONAL», así que no hay título:
| el tipo lo marca la rejilla, y la causal va en su casilla. «Reemplazo» sale
| solo con datos, y la notificación sin registrar dice que se llena a mano.
*/
test('el encabezado es un recuadro con el documento, su número y su fecha, en las dos hojas y sin título', function () {
    UnidadAdministrativa::where('es_unidad_talento_humano', true)
        ->update(['nombre' => 'Gestión de Talento Humano y Riesgos Laborales']);

    $accion = ($this->accion)(($this->servidor)('Encabezado'), [
        'tipo_movimiento' => TipoMovimientoPersonal::CESACION_FUNCIONES->value,
        'subtipo_movimiento' => SubtipoMovimientoPersonal::RENUNCIA->value,
    ]);
    $html = ($this->html)($accion);

    expect($html)->toContain('<td class="nombre-ap" colspan="2">ACCIÓN DE PERSONAL</td>')
        ->and($html)->toMatch('/<td class="l"[^>]*>N\.º<\/td>\s*<td class="v">'.$accion->codigo_registro.'<\/td>/')
        ->and($html)->toContain('Gestión de Talento Humano y Riesgos Laborales')
        // Se repite al empezar la segunda hoja.
        ->and(substr_count($html, 'ACCIÓN DE PERSONAL</td>'))->toBe(2)
        // El recuadro hace las veces del membrete y del título.
        ->and($html)->not->toContain('<div class="membrete">')
        ->and($html)->not->toContain('<h1>')
        ->and($html)->not->toContain('Comp. de votación');
});

test('la ficha del servidor dice apellidos, nombres, cédula y desde cuándo rige; la temporal, hasta cuándo', function () {
    $servidor = ($this->servidor)('Castillo');
    $html = ($this->html)(($this->accion)($servidor, [
        'tipo_movimiento' => TipoMovimientoPersonal::CAMBIO_ADMINISTRATIVO->value,
        'subtipo_movimiento' => SubtipoMovimientoPersonal::COMISION_CON_REMUNERACION->value,
        'fecha_inicio' => '2026-11-01', 'fecha_fin' => '2027-01-31', 'institucion_destino' => 'Ministerio de Salud Pública',
    ]));

    expect($html)->toMatch('/<td class="valor" colspan="3">CASTILLO<\/td>\s*<td class="valor" colspan="3">SERVIDOR<\/td>/')
        ->and($html)->toContain('<td class="rotulo" colspan="3">Apellidos</td>')
        ->and($html)->toContain('<td class="rotulo" colspan="3">Nombres</td>')
        ->and($html)->toContain('<td class="valor" colspan="3">'.$servidor->cedula.'</td>')
        ->and($html)->toContain('<td class="rotulo-sup" colspan="3">Rige a partir de:</td>')
        ->and($html)->toContain('1 de noviembre de 2026')
        ->and($html)->toContain('hasta 31 de enero de 2027');
});

test('el acto de origen vacío sale igual, con sus casillas y sin datos', function () {
    $html = ($this->html)(($this->accion)(($this->servidor)('SinActo'), [
        'tipo_movimiento' => TipoMovimientoPersonal::CESACION_FUNCIONES->value,
        'subtipo_movimiento' => SubtipoMovimientoPersonal::RENUNCIA->value,
    ]));

    preg_match('/<table class="ficha acto-origen">(.*?)<\/table>/s', $html, $fila);

    expect($fila)->not->toBeEmpty()
        ->and($fila[1])->toContain('Decreto')
        ->and($fila[1])->toContain('Acuerdo')
        ->and($fila[1])->toContain('Resolución')
        ->and($fila[1])->not->toContain('<span class="caja">X</span>')
        ->and(substr_count($fila[1], '<span class="vacio">—</span>'))->toBe(2);
});

test('«Reemplazo» sale solo cuando hay a quién', function () {
    // Un ingreso a un puesto que nadie ocupó antes: sin cesación previa.
    $html = ($this->html)(($this->accion)(($this->servidor)('PrimerOcupante', false), [
        'tipo_movimiento' => TipoMovimientoPersonal::INGRESO->value,
        'unidad_origen_id' => null, 'puesto_origen_id' => null,
        'unidad_destino_id' => $this->unidad->id, 'puesto_destino_id' => $this->puesto->id,
        'tipo_nombramiento_propuesto' => TipoNombramiento::PERMANENTE->value,
    ]));

    expect($html)->toContain('Posesión del cargo')
        ->and($html)->not->toContain('<div class="bloque-titulo">Reemplazo</div>')
        ->and($html)->not->toContain('Reemplaza a');
});

test('la casilla marcada lleva la causal cuando no la dice', function () {
    $licencia = ($this->accion)(($this->servidor)('Licenciado'), [
        'tipo_movimiento' => TipoMovimientoPersonal::LICENCIA_SIN_REMUNERACION->value,
        'subtipo_movimiento' => SubtipoMovimientoPersonal::ESTUDIOS_POSGRADO->value,
        'fecha_inicio' => '2026-11-01', 'fecha_fin' => '2027-10-31',
    ]);
    expect(($this->marcada)(($this->html)($licencia)))->toBe(['X Licencia: estudios de posgrado']);

    // La renuncia marca «Renuncia»: no se repite.
    $renuncia = ($this->accion)(($this->servidor)('Renunciante'), [
        'tipo_movimiento' => TipoMovimientoPersonal::CESACION_FUNCIONES->value,
        'subtipo_movimiento' => SubtipoMovimientoPersonal::RENUNCIA->value,
    ]);
    expect(($this->marcada)(($this->html)($renuncia)))->toBe(['X Renuncia']);
});

test('sin el id sellado del firmante, el cargo se escribe con el género que dice su cédula', function () {
    // Hay acciones con el nombre y la cédula sellados y sin el id: su cargo
    // salía con el «/a» del catálogo.
    $firmantes = organigramaDeFirmantesDePrueba();
    $firmantes['autoridad']->update(['genero' => 'femenino']);

    $html = ($this->html)(($this->accion)(($this->servidor)('SinId'), [
        'tipo_movimiento' => TipoMovimientoPersonal::CESACION_FUNCIONES->value,
        'subtipo_movimiento' => SubtipoMovimientoPersonal::RENUNCIA->value,
        'firmante_autoridad_id' => null,
        'firmante_autoridad_nombre' => 'Quiñónez Marcela', 'firmante_autoridad_cargo' => 'Prefecto/a Provincial',
        'firmante_autoridad_cedula' => $firmantes['autoridad']->cedula,
    ]));

    expect($html)->toContain('<p class="firma-cargo">Prefecta Provincial</p>');
});

test('la notificación en persona sin registrar dice que se llena al entregarla; registrada, ya no', function () {
    $accion = ($this->accion)(($this->servidor)('Notificado'), [
        'tipo_movimiento' => TipoMovimientoPersonal::CESACION_FUNCIONES->value,
        'subtipo_movimiento' => SubtipoMovimientoPersonal::RENUNCIA->value,
    ]);

    expect(($this->html)($accion))->toContain('Se llena al entregar la acción en persona');

    // Los datos del paso no son asignables en masa.
    $accion->forceFill([
        'estado' => EstadoAccionPersonal::NOTIFICADA, 'notificacion_medio' => 'personal',
        'notificacion_resultado' => 'recibida', 'fecha_notificacion' => '2026-10-14',
    ])->save();

    expect(($this->html)($accion->fresh()))->not->toContain('Se llena al entregar la acción en persona')
        ->and(($this->html)($accion->fresh()))->toContain('14/10/2026');
});
