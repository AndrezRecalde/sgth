<?php

/*
| Las reglas que el módulo decía tener y no comprobaba.
|
| El tope de 4 horas se validaba por solicitud aunque el comentario dijera «por
| día», nadie miraba si dos permisos del mismo día se pisaban, cualquier fecha
| era buena, el folio salía de un `count()` y el descuento de vacaciones no
| tenía vuelta atrás. Cada test de aquí abajo falla contra el código anterior.
*/

use App\Enums\EstadoPermiso;
use App\Enums\RegimenLaboral;
use App\Enums\TipoPermiso;
use App\Models\Asistencia\FeriadoInstitucional;
use App\Models\Asistencia\PeriodoVacacion;
use App\Models\Asistencia\PermisoServidor;
use App\Models\Estructura\Puesto;
use App\Models\Estructura\UnidadAdministrativa;
use App\Models\Expediente\Servidor;
use App\Models\User;
use App\Services\Asistencia\Feriados\CalendarioInstitucional;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    User::unguard();
    UnidadAdministrativa::unguard();
    Puesto::unguard();
    Servidor::unguard();
    PermisoServidor::unguard();

    $this->seed(\Database\Seeders\RolPermisoSeeder::class);

    $this->unidad = unidadDePrueba(['nombre' => 'Dirección de Prueba']);

    $this->servidor = Servidor::create([
        'cedula' => '0809999991',
        'nombre' => 'Ana',
        'apellido' => 'Prueba',
        'puesto_id' => puestoDePrueba($this->unidad)->id,
        'unidad_administrativa_id' => $this->unidad->id,
        'regimen_laboral' => RegimenLaboral::LOSEP,
        'estado' => true,
    ]);

    // Quien firma: un permiso sin jefe ni dirigido a Talento Humano no se admite.
    $this->jefe = Servidor::create([
        'cedula' => '0809999999',
        'nombre' => 'Julia',
        'apellido' => 'Firma',
        'puesto_id' => puestoDePrueba($this->unidad)->id,
        'unidad_administrativa_id' => $this->unidad->id,
        'regimen_laboral' => RegimenLaboral::LOSEP,
        'estado' => true,
    ]);

    $this->uath = User::create([
        'email' => 'uath@example.com', 'usuario_ti' => 'uath_u',
        'password' => bcrypt('123456'), 'primer_login' => false,
    ]);
    $this->uath->assignRole('admin-uath');

    $this->recepcion = User::create([
        'email' => 'rec@example.com', 'usuario_ti' => 'rec_u',
        'password' => bcrypt('123456'), 'primer_login' => false,
    ]);
    $this->recepcion->assignRole('recepcion');

    // Los permisos personales se pagan con vacaciones, así que casi todo lo de
    // aquí necesita un período abierto con saldo.
    $this->periodo = periodoAbiertoDePrueba($this->servidor, 15.0);
});

function periodoAbiertoDePrueba(Servidor $servidor, float $saldo): PeriodoVacacion
{
    return PeriodoVacacion::create([
        'servidor_id'          => $servidor->id,
        'anio'                 => (int) now()->format('Y'),
        'fecha_inicio_periodo' => now()->startOfYear()->toDateString(),
        'fecha_fin_periodo'    => now()->endOfYear()->toDateString(),
        'regimen'              => 'losep',
        'anios_antiguedad'     => 3,
        'dias_generados'       => $saldo,
        'dias_utilizados'      => 0,
        'dias_saldo'           => $saldo,
        'saldo_acumulado'      => $saldo,
        'estado'               => 'abierto',
    ]);
}

/** Una fecha hábil segura para un permiso planificable. */
function proximoDiaHabil(): Carbon
{
    $fecha = Carbon::today()->addDay();

    while ($fecha->isWeekend() || app(CalendarioInstitucional::class)->esFeriado($fecha)) {
        $fecha->addDay();
    }

    return $fecha;
}

function crearPermiso(array $datos = []): \Illuminate\Testing\TestResponse
{
    return test()->actingAs(test()->uath, 'sanctum')->postJson('/api/v1/asistencia/permisos', array_merge([
        'servidor_id' => test()->servidor->id,
        'jefe_id'     => test()->jefe->id,
        'tipo'        => TipoPermiso::PERSONAL->value,
        'fecha'       => proximoDiaHabil()->toDateString(),
        'hora_inicio' => '08:00',
        'hora_fin'    => '10:00',
    ], $datos));
}

// ── Tope diario y solapamiento ───────────────────────────────────────

test('el tope de 4 horas es por día y no por solicitud', function () {
    $fecha = proximoDiaHabil()->toDateString();

    crearPermiso(['fecha' => $fecha, 'hora_inicio' => '08:00', 'hora_fin' => '12:00'])
        ->assertStatus(201);

    // Cuatro horas más, en una franja que no se solapa.
    $segundo = crearPermiso([
        'fecha' => $fecha, 'hora_inicio' => '13:00', 'hora_fin' => '17:00',
    ]);

    $segundo->assertStatus(422);
    expect($segundo->json('mensaje'))->toContain('4 horas por día');
});

test('dos permisos del mismo día no pueden solaparse', function () {
    $fecha = proximoDiaHabil()->toDateString();

    crearPermiso(['fecha' => $fecha, 'hora_inicio' => '08:00', 'hora_fin' => '10:00'])
        ->assertStatus(201);

    $solapado = crearPermiso([
        'tipo' => TipoPermiso::OFICIAL->value,
        'observacion' => 'Reunión en la Prefectura',
        'fecha' => $fecha, 'hora_inicio' => '09:00', 'hora_fin' => '11:00',
    ]);

    $solapado->assertStatus(422);
    expect($solapado->json('mensaje'))->toContain('no pueden solaparse');
});

test('dos permisos del mismo día en franjas separadas sí se conceden', function () {
    $fecha = proximoDiaHabil()->toDateString();

    crearPermiso(['fecha' => $fecha, 'hora_inicio' => '08:00', 'hora_fin' => '10:00'])
        ->assertStatus(201);

    crearPermiso(['fecha' => $fecha, 'hora_inicio' => '14:00', 'hora_fin' => '16:00'])
        ->assertStatus(201);

    expect(PermisoServidor::where('servidor_id', $this->servidor->id)->count())->toBe(2);
});

test('un permiso anulado deja libre la franja que ocupaba', function () {
    $fecha = proximoDiaHabil()->toDateString();

    $primero = crearPermiso(['fecha' => $fecha, 'hora_inicio' => '08:00', 'hora_fin' => '12:00'])
        ->assertStatus(201);

    $this->actingAs($this->uath, 'sanctum')
        ->putJson("/api/v1/asistencia/permisos/{$primero->json('datos.id')}/anular", ['motivo' => 'Se registró dos veces'])
        ->assertStatus(200);

    crearPermiso(['fecha' => $fecha, 'hora_inicio' => '08:00', 'hora_fin' => '12:00'])
        ->assertStatus(201);
});

// ── Fechas ───────────────────────────────────────────────────────────

/**
 * Viaja a un jueves a media mañana y devuelve ese día.
 *
 * El día límite depende del día de la semana en que se mire: un sábado, tres
 * días hábiles atrás todavía está en plazo. Con un jueves fijo el lunes es
 * siempre el primer día vencido y el martes el último admitido.
 */
function viajarAUnJuevesDePermisos(): Carbon
{
    test()->travelTo(Carbon::today()->next(Carbon::THURSDAY)->setTime(10, 0));

    // Si el jueves cae en el año siguiente, el permiso personal necesita un
    // período de ese año del que descontar.
    if (! PeriodoVacacion::where('servidor_id', test()->servidor->id)->where('anio', now()->year)->exists()) {
        periodoAbiertoDePrueba(test()->servidor, 15.0);
    }

    return Carbon::today();
}

test('un permiso personal no se registra con el plazo de respaldo ya vencido', function () {
    $respuesta = crearPermiso(['fecha' => Carbon::today()->subDays(20)->toDateString()]);

    $respuesta->assertStatus(422);
    expect($respuesta->json('mensaje'))->toContain('nacería como falta injustificada');
});

test('una enfermedad de hace dos semanas ya no se registra: nacería como falta injustificada', function () {
    // Antes se aceptaba, con un plazo que había vencido días atrás, y a la
    // mañana siguiente VencerPermisosJob la convertía en falta injustificada.
    $respuesta = crearPermiso([
        'tipo'  => TipoPermiso::ENFERMEDAD->value,
        'fecha' => Carbon::today()->subWeeks(2)->toDateString(),
    ]);

    $respuesta->assertStatus(422);
    expect($respuesta->json('mensaje'))->toContain('nacería como falta injustificada')
        ->and(PermisoServidor::count())->toBe(0);
});

test('un jueves ya no se registra un permiso del lunes: su plazo venció a las 00:00', function (string $tipo) {
    $jueves = viajarAUnJuevesDePermisos();

    $respuesta = crearPermiso([
        'tipo'        => $tipo,
        'fecha'       => $jueves->copy()->subDays(3)->toDateString(),
        'observacion' => 'Comisión de servicio',
    ]);

    $respuesta->assertStatus(422);
    // El mensaje dice cuál es la fecha más antigua que sí se admite: el martes.
    expect($respuesta->json('mensaje'))->toContain($jueves->copy()->subDays(2)->format('d/m/Y'));
})->with(['personal', 'oficial', 'enfermedad', 'calamidad']);

test('un jueves sí se registra un permiso del martes, y no nace vencido', function (string $tipo) {
    $jueves = viajarAUnJuevesDePermisos();

    $respuesta = crearPermiso([
        'tipo'        => $tipo,
        'fecha'       => $jueves->copy()->subDays(2)->toDateString(),
        'observacion' => 'Comisión de servicio',
    ]);

    $respuesta->assertStatus(201);

    $permiso = PermisoServidor::find($respuesta->json('datos.id'));
    expect(Carbon::parse($permiso->vence_en)->greaterThan(now()))->toBeTrue();

    // El job de la mañana siguiente no tiene nada que hacer con él.
    (new \App\Jobs\Asistencia\VencerPermisosJob)->handle();
    expect($permiso->fresh()->estado)->toBe(EstadoPermiso::PENDIENTE);
})->with(['personal', 'oficial', 'enfermedad', 'calamidad']);

test('un permiso personal sí se registra dentro de la tolerancia', function () {
    // Ayer, saltando fin de semana y feriado hacia atrás.
    $ayerHabil = Carbon::today();
    do {
        $ayerHabil->subDay();
    } while ($ayerHabil->isWeekend() || app(CalendarioInstitucional::class)->esFeriado($ayerHabil));

    crearPermiso(['fecha' => $ayerHabil->toDateString()])->assertStatus(201);
});

test('un permiso por enfermedad no puede tener fecha futura', function () {
    $respuesta = crearPermiso([
        'tipo'  => TipoPermiso::ENFERMEDAD->value,
        'fecha' => Carbon::today()->addDays(5)->toDateString(),
    ]);

    $respuesta->assertStatus(422);
    expect($respuesta->json('mensaje'))->toContain('fecha futura');
});

test('un permiso por enfermedad sí se registra hacia atrás, que para eso existe el plazo', function () {
    crearPermiso([
        'tipo'  => TipoPermiso::ENFERMEDAD->value,
        'fecha' => Carbon::today()->subDays(2)->toDateString(),
    ])->assertStatus(201);
});

// ── Saldo de vacaciones como tope ────────────────────────────────────

test('sin período de vacaciones abierto no se concede un permiso personal', function () {
    $this->periodo->update(['estado' => 'cerrado']);

    $respuesta = crearPermiso();

    $respuesta->assertStatus(422);
    expect($respuesta->json('mensaje'))->toContain('período de vacaciones abierto');
});

test('con saldo insuficiente no se concede un permiso personal', function () {
    // 2 horas son 0,25 días; queda menos que eso.
    $this->periodo->update(['dias_saldo' => 0.1]);

    $respuesta = crearPermiso();

    $respuesta->assertStatus(422);
    expect($respuesta->json('mensaje'))->toContain('Saldo de vacaciones insuficiente');
});

test('un permiso oficial no mira el saldo, porque no lo descuenta', function () {
    $this->periodo->update(['dias_saldo' => 0]);

    crearPermiso([
        'tipo' => TipoPermiso::OFICIAL->value,
        'observacion' => 'Diligencia en el Ministerio',
    ])->assertStatus(201);
});

// ── Folio ────────────────────────────────────────────────────────────

test('el folio no se reutiliza después de un borrado en blando', function () {
    $primero = crearPermiso(['hora_inicio' => '08:00', 'hora_fin' => '10:00'])
        ->assertStatus(201);

    // El `count()` anterior no veía los borrados: al desaparecer una fila la
    // secuencia retrocedía y el siguiente permiso chocaba contra el índice único.
    PermisoServidor::find($primero->json('datos.id'))->delete();

    $segundo = crearPermiso(['hora_inicio' => '08:00', 'hora_fin' => '10:00'])
        ->assertStatus(201);

    expect($segundo->json('datos.folio'))->not->toBe($primero->json('datos.folio'));
});

test('el folio arranca en 00001 y sigue la secuencia del año', function () {
    $anio = now()->format('Y');

    expect(crearPermiso(['hora_inicio' => '08:00', 'hora_fin' => '09:00'])->json('datos.folio'))
        ->toBe("PER-{$anio}-00001");

    expect(crearPermiso(['hora_inicio' => '10:00', 'hora_fin' => '11:00'])->json('datos.folio'))
        ->toBe("PER-{$anio}-00002");
});

// ── Vencimiento con feriados ─────────────────────────────────────────

test('el plazo de 72 horas laborables salta los feriados', function () {
    // Un miércoles limpio, y el jueves y viernes siguientes de feriado: el
    // plazo tiene que estirarse hasta el miércoles de la semana siguiente.
    $miercoles = Carbon::today()->next(Carbon::WEDNESDAY);

    foreach ([1, 2] as $dias) {
        $feriado = $miercoles->copy()->addDays($dias);
        FeriadoInstitucional::create([
            'mes' => $feriado->month,
            'dia' => $feriado->day,
            'descripcion' => 'Feriado de prueba',
            'es_nacional' => true,
        ]);
    }

    $permiso = PermisoServidor::find(
        crearPermiso(['fecha' => $miercoles->toDateString()])->json('datos.id')
    );

    // Sin feriados habría vencido el lunes; con ellos, el miércoles siguiente.
    expect(Carbon::parse($permiso->vence_en)->toDateString())
        ->toBe($miercoles->copy()->addWeek()->toDateString());
});

// ── Confirmar, revertir y rechazar ───────────────────────────────────

test('confirmar descuenta el saldo, y revertir lo devuelve', function () {
    $folio = crearPermiso(['hora_inicio' => '08:00', 'hora_fin' => '12:00'])
        ->json('datos.folio');

    $this->actingAs($this->recepcion, 'sanctum')
        ->postJson("/api/v1/asistencia/permisos/confirmar/{$folio}")
        ->assertStatus(200);

    // 4 horas = medio día.
    expect((float) $this->periodo->fresh()->dias_saldo)->toBe(14.5);

    $permiso = PermisoServidor::where('folio', $folio)->first();

    $this->actingAs($this->uath, 'sanctum')
        ->postJson("/api/v1/asistencia/permisos/{$permiso->id}/revertir-confirmacion", [
            'motivo' => 'Recepción confirmó el folio equivocado.',
        ])->assertStatus(200);

    $permiso->refresh();

    expect((float) $this->periodo->fresh()->dias_saldo)->toBe(15.0)
        ->and($permiso->estado)->toBe(EstadoPermiso::PENDIENTE)
        ->and($permiso->confirmado_por)->toBeNull();
});

test('confirmar sin período abierto ya no concede horas en silencio', function () {
    $folio = crearPermiso()->json('datos.folio');

    $this->periodo->update(['estado' => 'cerrado']);

    $respuesta = $this->actingAs($this->recepcion, 'sanctum')
        ->postJson("/api/v1/asistencia/permisos/confirmar/{$folio}");

    $respuesta->assertStatus(422);
    expect($respuesta->json('mensaje'))->toContain('período de vacaciones abierto');
    expect(PermisoServidor::where('folio', $folio)->first()->estado)
        ->toBe(EstadoPermiso::PENDIENTE);
});

test('recepción rechaza el documento que llega mal', function () {
    $id = crearPermiso()->json('datos.id');

    $this->actingAs($this->recepcion, 'sanctum')
        ->postJson("/api/v1/asistencia/permisos/{$id}/rechazar", [
            'motivo' => 'Llegó sin la firma del jefe inmediato.',
        ])->assertStatus(200);

    $permiso = PermisoServidor::find($id);

    expect($permiso->estado)->toBe(EstadoPermiso::RECHAZADO)
        ->and($permiso->motivo_rechazo)->toBe('Llegó sin la firma del jefe inmediato.')
        ->and($permiso->rechazado_por)->toBe($this->recepcion->id);
});

test('el rechazo exige un motivo', function () {
    $id = crearPermiso()->json('datos.id');

    $this->actingAs($this->recepcion, 'sanctum')
        ->postJson("/api/v1/asistencia/permisos/{$id}/rechazar", ['motivo' => ''])
        ->assertStatus(422)
        ->assertJsonStructure(['errores' => ['motivo']]);
});

test('no se rechaza un permiso ya confirmado: para eso está revertir', function () {
    $folio = crearPermiso()->json('datos.folio');

    $this->actingAs($this->recepcion, 'sanctum')
        ->postJson("/api/v1/asistencia/permisos/confirmar/{$folio}")
        ->assertStatus(200);

    $id = PermisoServidor::where('folio', $folio)->first()->id;

    $this->actingAs($this->recepcion, 'sanctum')
        ->postJson("/api/v1/asistencia/permisos/{$id}/rechazar", [
            'motivo' => 'Me equivoqué al confirmar.',
        ])->assertStatus(422);
});

test('recepción no puede revertir una confirmación: eso devuelve saldo', function () {
    $folio = crearPermiso()->json('datos.folio');

    $this->actingAs($this->recepcion, 'sanctum')
        ->postJson("/api/v1/asistencia/permisos/confirmar/{$folio}")
        ->assertStatus(200);

    $id = PermisoServidor::where('folio', $folio)->first()->id;

    $this->actingAs($this->recepcion, 'sanctum')
        ->postJson("/api/v1/asistencia/permisos/{$id}/revertir-confirmacion", [
            'motivo' => 'Quiero deshacerlo.',
        ])->assertStatus(403);
});

// ── Consolidado ──────────────────────────────────────────────────────

test('el consolidado no cuenta las faltas injustificadas como permiso', function () {
    $folio = crearPermiso(['hora_inicio' => '08:00', 'hora_fin' => '10:00'])
        ->json('datos.folio');

    PermisoServidor::where('folio', $folio)->update([
        'estado' => EstadoPermiso::FALTA_INJUSTIFICADA->value,
    ]);

    $respuesta = $this->actingAs($this->uath, 'sanctum')->getJson(
        '/api/v1/asistencia/consolidado-permisos'
        . '?fecha_inicio=' . Carbon::today()->subMonth()->toDateString()
        . '&fecha_fin=' . Carbon::today()->addMonth()->toDateString()
    )->assertStatus(200);

    expect($respuesta->json('datos.totales.total_permisos'))->toBe(0);
});
