<?php

namespace Tests\Feature\Pasantias;

use App\Enums\RegimenLaboral;
use App\Models\Estructura\Puesto;
use App\Models\Estructura\UnidadAdministrativa;
use App\Models\Expediente\ContratoServidor;
use App\Models\Expediente\SalarioBasico;
use App\Models\Expediente\Servidor;
use App\Models\Expediente\Subrogacion;
use App\Models\Pasantias\ConvenioInstitucionEducativa;
use App\Models\Pasantias\InstitucionEducativa;
use App\Models\Pasantias\Modalidad;
use App\Models\Pasantias\Pasante;
use App\Models\Pasantias\Pasantia;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
| Pasantías y prácticas preprofesionales, PR 2 (docs/diseno-pasantias.md, 6.3
| y 6.4): el registro del estudiante y su pasantía, el tutor por omisión (el
| jefe de la unidad, D13), la ficha, los documentos, ampliar y anular.
|
| Hoy es el jueves 3 de diciembre de 2026. La práctica de base va del lunes 7
| de diciembre al viernes 26 de febrero, de lunes a viernes de 8:00 a 14:00.
*/
beforeEach(function () {
    foreach (['admin-uath', 'asistente-uath', 'auditor', 'servidor'] as $rol) {
        Role::firstOrCreate(['name' => $rol, 'guard_name' => 'sanctum']);
    }
    (require database_path('migrations/2027_01_08_000000_crear_permisos_de_pasantias.php'))->up();
    $this->travelTo(Carbon::parse('2026-12-03 10:00'));
    Storage::fake('local');

    $this->th = User::factory()->create();
    $this->th->assignRole('asistente-uath');
    $this->actingAs($this->th, 'sanctum');

    // Planificación, con una jefatura que depende de ella, y Financiero aparte.
    $this->planificacion = unidadDePrueba(['nombre' => 'Dirección de Planificación']);
    $this->estudios = unidadDePrueba(['nombre' => 'Jefatura de Estudios', 'nivel' => 2, 'unidad_padre_id' => $this->planificacion->id]);
    $this->financiero = unidadDePrueba(['nombre' => 'Dirección Financiera']);

    $cedula = 1700000000;
    $this->servidor = function (string $apellido, UnidadAdministrativa $unidad, Puesto $puesto, ?string $estadoContrato = 'vigente') use (&$cedula) {
        $servidor = Servidor::create([
            'cedula' => (string) (++$cedula), 'nombre' => 'Ana', 'apellido' => $apellido,
            'regimen_laboral' => RegimenLaboral::LOSEP, 'estado' => true,
            'puesto_id' => $puesto->id, 'unidad_administrativa_id' => $unidad->id,
        ]);
        if ($estadoContrato) {
            ContratoServidor::create([
                'servidor_id' => $servidor->id, 'tipo_nombramiento' => 'nombramiento_permanente',
                'unidad_administrativa_id' => $unidad->id, 'puesto_id' => $puesto->id,
                'fecha_inicio' => '2024-01-02', 'estado' => $estadoContrato, 'remuneracion' => 1000,
            ]);
        }

        return $servidor;
    };

    $this->jefe = ($this->servidor)('Jefe', $this->planificacion, puestoJefeDePrueba($this->planificacion, 'Director de Planificación'));
    $this->analista = ($this->servidor)('Analista', $this->estudios, puestoDePrueba($this->estudios));
    $this->ajeno = ($this->servidor)('Ajeno', $this->financiero, puestoDePrueba($this->financiero));

    $this->institucion = InstitucionEducativa::create(['nombre' => 'Universidad Técnica de Prueba', 'siglas' => 'UTP', 'tipo' => 'universidad']);
    $this->convenio = ConvenioInstitucionEducativa::create([
        'institucion_educativa_id' => $this->institucion->id, 'numero' => 'GADPE-UTP-001',
        'modalidades' => ['practica_laboral', 'pasantia'], 'vigente_desde' => '2026-01-15', 'vigente_hasta' => '2028-01-14',
    ]);
    SalarioBasico::create(['anio' => 2026, 'monto' => 482]);

    $this->estudiante = fn (array $extra = []) => [
        'tipo_documento' => 'cedula', 'numero_documento' => '0801234567',
        'nombres' => 'María José', 'apellidos' => 'Quiñónez Cortez', 'genero' => 'femenino',
        'fecha_nacimiento' => '2003-05-20', 'correo' => 'maria@example.com', 'telefono' => '0991234567',
        'tiene_discapacidad' => false, 'autoidentificacion_etnica' => 'afroecuatoriano',
        ...$extra,
    ];
    $this->practica = fn (array $extra = []) => [
        'modalidad' => 'practica_laboral', 'institucion_educativa_id' => $this->institucion->id,
        'convenio_id' => $this->convenio->id,
        'oficio_institucion_numero' => 'UTP-FCI-2026-0450', 'oficio_institucion_fecha' => '2026-11-25',
        'oficio_institucion_firmante' => 'Carlos Mina', 'oficio_institucion_cargo' => 'Decano',
        'carrera' => 'Ingeniería en Sistemas', 'nivel' => 'Octavo semestre',
        'unidad_administrativa_id' => $this->planificacion->id,
        'fecha_inicio' => '2026-12-07', 'fecha_fin_prevista' => '2027-02-26',
        'dias_jornada' => [1, 2, 3, 4, 5], 'hora_entrada' => '08:00', 'hora_salida' => '14:00',
        'horas_requeridas' => 240, 'actividades_planificadas' => "Apoyo en el levantamiento de procesos.\nDigitalización de archivos.",
        ...$extra,
    ];
    // La del Ministerio del Trabajo: tres meses justos y un tercio del básico.
    $this->pasantiaMdt = fn (array $extra = []) => ($this->practica)([
        'modalidad' => 'pasantia', 'fecha_fin_prevista' => '2027-03-06', 'horas_requeridas' => null,
        'reconocimiento_mensual' => 160.67, 'certificacion_presupuestaria' => 'CP-2026-118', 'iess_entrada' => '2026-12-07',
        ...$extra,
    ]);
    $this->registrar = fn (array $practica = [], array $estudiante = []) => $this->postJson('/api/v1/pasantias', [
        'pasante' => ($this->estudiante)($estudiante), ...($this->practica)($practica),
    ]);
});

// ── El registro ─────────────────────────────────────────────────

it('registra al estudiante y su práctica, con el jefe de la unidad como tutor', function () {
    $ficha = ($this->registrar)()->assertCreated()->json('datos');

    expect($ficha['pasante']['nombre_completo'])->toBe('Quiñónez Cortez María José')
        ->and($ficha['tutor_servidor_id'])->toBe($this->jefe->id)
        ->and($ficha['tutor_designado_en'])->toBeNull()
        ->and($ficha['situacion'])->toBe('por_iniciar')
        ->and($ficha['horas_semanales'])->toEqual(30)
        ->and($ficha['dias_jornada'])->toBe([1, 2, 3, 4, 5])
        ->and($ficha['advertencias'])->toBe([])
        ->and(array_column($ficha['documentos_faltantes'], 'tipo'))->toBe(['oficio_institucion', 'cedula', 'matricula']);

    // No es un servidor: no aparece en la Plantilla ni en nada del expediente.
    expect(Servidor::count())->toBe(3);
});

it('sin jefe en la unidad, queda sin tutor y lo avisa', function () {
    $ficha = ($this->registrar)(['unidad_administrativa_id' => $this->estudios->id])->assertCreated()->json('datos');

    expect($ficha['tutor_servidor_id'])->toBeNull()
        ->and($ficha['advertencias'])->toContain('No tiene tutor: la unidad no tiene jefe. Designe a un servidor de la unidad.');
});

it('el estudiante que vuelve no se duplica: se actualizan sus datos', function () {
    ($this->registrar)()->assertCreated();
    ($this->registrar)(
        ['fecha_inicio' => '2027-03-01', 'fecha_fin_prevista' => '2027-05-28'],
        ['telefono' => '0987654321'],
    )->assertCreated();

    expect(Pasante::count())->toBe(1)
        ->and(Pasante::first()->telefono)->toBe('0987654321')
        ->and(Pasantia::count())->toBe(2);
});

it('no registra como pasante a un servidor con vínculo vigente', function () {
    ($this->registrar)([], ['numero_documento' => $this->analista->cedula])
        ->assertStatus(422)
        ->assertJsonPath('errores', fn ($e) => str_contains($e['pasante.numero_documento'][0], 'Analista Ana'));

    // Quien ya no tiene vínculo sí puede hacer su práctica.
    $exServidor = ($this->servidor)('Retirado', $this->financiero, puestoDePrueba($this->financiero), 'terminado');
    ($this->registrar)([], ['numero_documento' => $exServidor->cedula])->assertCreated();
});

it('una práctica con más de 30 horas a la semana se guarda y lo avisa', function () {
    $ficha = ($this->registrar)(['dias_jornada' => [1, 2, 3, 4, 5, 6]])->assertCreated()->json('datos');

    expect($ficha['advertencias'])->toContain('La jornada declarada suma 36 horas a la semana: más de 30.')
        ->toContain('El horario incluye sábado o domingo: es jornada diferenciada.');
});

it('en las prácticas basta el oficio, sin convenio', function () {
    ($this->registrar)(['convenio_id' => null])->assertCreated();
});

it('el convenio tiene que ser de la institución, cubrir la modalidad y regir en todas las fechas', function () {
    $otra = InstitucionEducativa::create(['nombre' => 'Instituto Superior Esmeraldas', 'tipo' => 'instituto_superior']);
    $ajeno = ConvenioInstitucionEducativa::create([
        'institucion_educativa_id' => $otra->id, 'numero' => 'ISE-1', 'modalidades' => ['practica_laboral'], 'vigente_desde' => '2026-01-01',
    ]);
    ($this->registrar)(['convenio_id' => $ajeno->id])->assertStatus(422)
        ->assertJsonPath('errores.convenio_id.0', 'El convenio es de otra institución educativa.');

    ($this->registrar)(['modalidad' => 'servicio_comunitario'])->assertStatus(422)
        ->assertJsonPath('errores.convenio_id.0', 'El convenio no cubre esta modalidad.');

    $this->convenio->update(['vigente_hasta' => '2027-01-31']);
    ($this->registrar)()->assertStatus(422)
        ->assertJsonPath('errores.convenio_id.0', 'El convenio N.º GADPE-UTP-001 no rige en todas las fechas de la pasantía.');
});

it('una modalidad apagada no se registra', function () {
    Modalidad::where('modalidad', 'servicio_comunitario')->update(['activa' => false]);

    ($this->registrar)(['modalidad' => 'servicio_comunitario', 'convenio_id' => null])
        ->assertStatus(422)
        ->assertJsonValidationErrorFor('modalidad', 'errores');
});

it('un menor de edad al empezar necesita a su representante', function () {
    $menor = ['numero_documento' => '0809876543', 'fecha_nacimiento' => '2009-01-15'];

    ($this->registrar)([], $menor)->assertStatus(422)
        ->assertJsonValidationErrorFor('pasante.representante_nombre', 'errores');

    ($this->registrar)([], [...$menor, 'representante_nombre' => 'Rosa Cortez', 'representante_documento' => '0801111111',
        'representante_parentesco' => 'Madre', 'representante_telefono' => '0990000000'])->assertCreated();
});

// Revisión del #761: registrar otra pasantía borraba el representante que
// corregir al estudiante sí protegía.
it('a quien fue menor en una pasantía anterior no se le borra el representante al registrar otra', function () {
    // Cumple 18 el 20 de diciembre: empieza la primera con 17.
    $estudiante = ['numero_documento' => '0809876543', 'fecha_nacimiento' => '2008-12-20'];
    $representante = ['representante_nombre' => 'Rosa Cortez', 'representante_documento' => '0801111111',
        'representante_parentesco' => 'Madre', 'representante_telefono' => '0990000000'];
    ($this->registrar)([], [...$estudiante, ...$representante])->assertCreated();

    $segunda = ['fecha_inicio' => '2027-03-01', 'fecha_fin_prevista' => '2027-05-28'];
    ($this->registrar)($segunda, $estudiante)
        ->assertStatus(422)
        ->assertJsonPath('errores', fn (array $e) => $e['pasante.representante_nombre'][0]
            === 'Era menor de edad al empezar su pasantía del 07/12/2026: registre a su representante.');
    expect(Pasante::sole()->representante_nombre)->toBe('Rosa Cortez');

    ($this->registrar)($segunda, [...$estudiante, ...$representante])->assertCreated();

    // Corregir sus datos aplica la misma regla, con el mismo mensaje.
    $this->putJson('/api/v1/pasantias/pasantes/'.Pasante::sole()->id, ['pasante' => ($this->estudiante)($estudiante)])
        ->assertStatus(422)
        ->assertJsonPath('errores', fn (array $e) => $e['pasante.representante_nombre'][0]
            === 'Era menor de edad al empezar su pasantía del 07/12/2026: registre a su representante.');
});

it('sin el nombre del representante, sus otros datos no se guardan sueltos', function () {
    ($this->registrar)([], ['representante_documento' => '0801111111', 'representante_telefono' => '0990000000'])->assertCreated();

    expect(Pasante::sole()->only(['representante_nombre', 'representante_documento', 'representante_parentesco', 'representante_telefono']))
        ->toBe(['representante_nombre' => null, 'representante_documento' => null, 'representante_parentesco' => null, 'representante_telefono' => null]);
});

it('con la jefatura vacante, el tutor es quien la tiene encargada', function () {
    ContratoServidor::where('servidor_id', $this->jefe->id)->update(['estado' => 'terminado']);
    $jefatura = Puesto::where('unidad_administrativa_id', $this->planificacion->id)->where('es_jefe', true)->sole();
    Subrogacion::create([
        'tipo' => 'encargo', 'servidor_subrogante_id' => $this->analista->id,
        'unidad_administrativa_id' => $this->planificacion->id, 'puesto_subrogado_id' => $jefatura->id,
        'fecha_inicio' => '2026-11-01', 'fecha_fin' => null, 'motivo' => 'encargo_vacante',
        'estado' => 'activa', 'registrado_por' => $this->th->id,
    ]);

    expect(($this->registrar)()->assertCreated()->json('datos.tutor_servidor_id'))->toBe($this->analista->id);
});

it('la misma persona no tiene dos pasantías que se crucen; una anulada no cuenta', function () {
    $id = ($this->registrar)()->assertCreated()->json('datos.id');

    ($this->registrar)(['fecha_inicio' => '2027-02-01', 'fecha_fin_prevista' => '2027-04-30'])
        ->assertStatus(422)
        ->assertJsonPath('errores.fecha_inicio.0', 'El estudiante ya tiene otra pasantía en esas fechas.');

    $this->postJson("/api/v1/pasantias/{$id}/anular", ['motivo' => 'Se registró con la institución equivocada.'])->assertOk();
    ($this->registrar)(['fecha_inicio' => '2027-02-01', 'fecha_fin_prevista' => '2027-04-30'])->assertCreated();
});

it('valida los datos: cédula de 10 dígitos, horario y días', function () {
    ($this->registrar)(['dias_jornada' => [], 'hora_salida' => '07:00'], ['numero_documento' => '12345'])
        ->assertStatus(422)
        ->assertJsonPath('errores.dias_jornada.0', 'Marque al menos un día de la jornada.')
        ->assertJsonPath('errores.hora_salida.0', 'La salida tiene que ser después de la entrada.')
        ->assertJsonPath('errores', fn (array $e) => $e['pasante.numero_documento'][0] === 'La cédula tiene 10 dígitos; el pasaporte, de 5 a 20 letras o números.');

    ($this->registrar)([], ['tipo_documento' => 'pasaporte', 'numero_documento' => 'AB123456'])->assertCreated();
});

// ── La pasantía del Ministerio del Trabajo ─────────────────────

it('la pasantía del Ministerio se registra con convenio, 3 a 6 meses y el reconocimiento mínimo', function () {
    $ficha = $this->postJson('/api/v1/pasantias', ['pasante' => ($this->estudiante)(), ...($this->pasantiaMdt)()])
        ->assertCreated()->json('datos');

    expect($ficha['es_pagada'])->toBeTrue()
        ->and($ficha['reconocimiento_mensual'])->toEqual(160.67)
        ->and($ficha['advertencias'])->toBe([])
        ->and(array_column($ficha['documentos_faltantes'], 'tipo'))
        ->toBe(['oficio_institucion', 'cedula', 'matricula', 'convenio_individual', 'aviso_entrada_iess']);
});

it('la pasantía del Ministerio no se guarda fuera de sus reglas', function (array $cambio, string $campo, string $mensaje) {
    $this->postJson('/api/v1/pasantias', ['pasante' => ($this->estudiante)(), ...($this->pasantiaMdt)($cambio)])
        ->assertStatus(422)
        ->assertJsonPath("errores.{$campo}.0", $mensaje);
})->with([
    'sin convenio'          => [['convenio_id' => null], 'convenio_id', 'La pasantía del Ministerio del Trabajo se sustenta en un convenio vigente con la institución educativa.'],
    'menos de tres meses'   => [['fecha_fin_prevista' => '2027-03-05'], 'fecha_fin_prevista', 'La pasantía del Ministerio del Trabajo dura de 3 a 6 meses: termina entre el 06/03/2027 y el 06/06/2027.'],
    'más de seis meses'     => [['fecha_fin_prevista' => '2027-06-07'], 'fecha_fin_prevista', 'La pasantía del Ministerio del Trabajo dura de 3 a 6 meses: termina entre el 06/03/2027 y el 06/06/2027.'],
    'siete horas al día'    => [['hora_salida' => '15:00'], 'hora_salida', 'La jornada es de 4 a 6 horas diarias; la declarada tiene 7 horas.'],
    'más de 30 a la semana' => [['dias_jornada' => [1, 2, 3, 4, 5, 6]], 'dias_jornada', 'Con ese horario pasa de 30 horas a la semana.'],
    'sin reconocimiento'    => [['reconocimiento_mensual' => null], 'reconocimiento_mensual', 'La pasantía del Ministerio del Trabajo lleva reconocimiento económico mensual.'],
    'menos de un tercio'    => [['reconocimiento_mensual' => 160.66], 'reconocimiento_mensual', 'Es menos de un tercio del salario básico de 2026: el mínimo es $160.67.'],
]);

it('sin el salario básico del año no bloquea el reconocimiento: lo avisa', function () {
    $ficha = $this->postJson('/api/v1/pasantias', ['pasante' => ($this->estudiante)(), ...($this->pasantiaMdt)([
        'fecha_inicio' => '2027-01-04', 'fecha_fin_prevista' => '2027-04-03', 'reconocimiento_mensual' => 10, 'iess_entrada' => null,
    ])])->assertCreated()->json('datos');

    expect($ficha['advertencias'])->toBe([
        'No está registrado el salario básico de 2027: no se comprobó el mínimo del reconocimiento.',
        'Falta la fecha del aviso de entrada al IESS.',
    ]);
});

it('en una práctica no se guarda lo del Ministerio', function () {
    $ficha = ($this->registrar)(['reconocimiento_mensual' => 300, 'iess_entrada' => '2026-12-07'])->assertCreated()->json('datos');

    expect($ficha['reconocimiento_mensual'])->toBeNull()->and($ficha['iess_entrada'])->toBeNull();
});

it('en la del Ministerio no se guardan las horas que pide la institución: manda la duración', function () {
    // El formulario esconde el campo, pero conservaba lo escrito antes de cambiar la modalidad.
    $ficha = $this->postJson('/api/v1/pasantias', ['pasante' => ($this->estudiante)(), ...($this->pasantiaMdt)(['horas_requeridas' => 400])])
        ->assertCreated()->json('datos');

    expect($ficha['horas_requeridas'])->toBeNull();
});

// ── El listado y la búsqueda ────────────────────────────────────

it('lista con filtros por situación, unidad (con sus dependencias) y texto', function () {
    ($this->registrar)()->assertCreated();
    ($this->registrar)(['unidad_administrativa_id' => $this->estudios->id, 'fecha_inicio' => '2026-11-02', 'fecha_fin_prevista' => '2027-01-29'],
        ['numero_documento' => '0802222222', 'nombres' => 'Luis', 'apellidos' => 'Bone'])->assertCreated();
    ($this->registrar)(['unidad_administrativa_id' => $this->financiero->id, 'fecha_inicio' => '2026-09-01', 'fecha_fin_prevista' => '2026-11-30'],
        ['numero_documento' => '0803333333', 'nombres' => 'Pedro', 'apellidos' => 'Arroyo'])->assertCreated();

    $lista = fn (array $filtros) => $this->getJson('/api/v1/pasantias?'.http_build_query($filtros))->assertOk();

    expect(array_column($lista([])->json('datos'), 'situacion'))->toBe(['por_iniciar', 'en_curso', 'por_cerrar'])
        ->and($lista([])->json('meta.total'))->toBe(3)
        ->and(array_column($lista(['situacion' => 'en_curso'])->json('datos'), 'carrera'))->toHaveCount(1)
        ->and($lista(['situacion' => 'por_cerrar'])->json('datos.0.pasante.nombre_completo'))->toBe('Arroyo Pedro')
        ->and($lista(['unidad_administrativa_id' => $this->planificacion->id])->json('meta.total'))->toBe(2)
        ->and($lista(['buscar' => 'luis bo'])->json('datos.0.pasante.numero_documento'))->toBe('0802222222')
        ->and($lista(['desde' => '2027-02-01'])->json('meta.total'))->toBe(1)
        // Un «_» o un «%» se buscan tal cual, no como comodines.
        ->and($lista(['buscar' => '_'])->json('meta.total'))->toBe(0)
        ->and($lista(['buscar' => '%'])->json('meta.total'))->toBe(0);
});

it('busca por documento: el estudiante, sus pasantías, o el servidor con vínculo', function () {
    ($this->registrar)()->assertCreated();

    $this->getJson('/api/v1/pasantias/pasantes/buscar?numero_documento=0801234567')->assertOk()
        ->assertJsonPath('datos.pasante.nombres', 'María José')
        ->assertJsonPath('datos.pasante.primer_inicio', '2026-12-07')
        ->assertJsonPath('datos.servidor', null)
        ->assertJsonCount(1, 'datos.pasantias');

    $this->getJson('/api/v1/pasantias/pasantes/buscar?numero_documento='.$this->jefe->cedula)->assertOk()
        ->assertJsonPath('datos.pasante', null)
        ->assertJsonPath('datos.servidor', 'Jefe Ana');
});

// ── Corregir, tutor, ampliar y anular ──────────────────────────

it('corregir la unidad devuelve el tutor al jefe de la nueva', function () {
    $id = ($this->registrar)(['unidad_administrativa_id' => $this->estudios->id])->assertCreated()->json('datos.id');
    $this->patchJson("/api/v1/pasantias/{$id}/tutor", ['tutor_servidor_id' => $this->analista->id])->assertOk();

    $ficha = $this->putJson("/api/v1/pasantias/{$id}", ($this->practica)(['carrera' => 'Ingeniería Civil']))->assertOk()->json('datos');

    expect($ficha['carrera'])->toBe('Ingeniería Civil')
        ->and($ficha['tutor_servidor_id'])->toBe($this->jefe->id)
        ->and($ficha['tutor_designado_en'])->toBeNull();
});

it('designa como tutor a un servidor de la unidad o sus dependencias, con vínculo vigente', function () {
    $id = ($this->registrar)()->assertCreated()->json('datos.id');

    expect(array_column($this->getJson("/api/v1/pasantias/{$id}/tutores")->assertOk()->json('datos'), 'nombre'))
        ->toBe(['Analista Ana', 'Jefe Ana']);

    $this->patchJson("/api/v1/pasantias/{$id}/tutor", ['tutor_servidor_id' => $this->ajeno->id])
        ->assertStatus(422)
        ->assertJsonValidationErrorFor('tutor_servidor_id', 'errores');

    $ficha = $this->patchJson("/api/v1/pasantias/{$id}/tutor", ['tutor_servidor_id' => $this->analista->id])->assertOk()->json('datos');
    expect($ficha['tutor'])->toBe('Analista Ana')->and($ficha['tutor_designado_en'])->not->toBeNull();
    expect(Pasantia::find($id)->tutor_designado_por)->toBe($this->th->id);
});

it('amplía el plazo con motivo, sin pasar los 6 meses de la del Ministerio', function () {
    $id = $this->postJson('/api/v1/pasantias', ['pasante' => ($this->estudiante)(), ...($this->pasantiaMdt)()])->json('datos.id');

    $this->postJson("/api/v1/pasantias/{$id}/ampliar", ['fecha_fin_prevista' => '2027-03-01', 'motivo' => 'Pedido de la universidad.'])
        ->assertStatus(422)->assertJsonValidationErrorFor('fecha_fin_prevista', 'errores');
    $this->postJson("/api/v1/pasantias/{$id}/ampliar", ['fecha_fin_prevista' => '2027-06-30', 'motivo' => 'Pedido de la universidad.'])
        ->assertStatus(422)->assertJsonValidationErrorFor('fecha_fin_prevista', 'errores');

    $this->postJson("/api/v1/pasantias/{$id}/ampliar", ['fecha_fin_prevista' => '2027-06-06', 'motivo' => 'Pedido de la universidad.'])
        ->assertOk()->assertJsonPath('datos.fecha_fin_prevista', '2027-06-06');

    $bitacora = Activity::where('subject_id', $id)->where('description', 'Plazo ampliado')->sole();
    expect($bitacora->properties->all())->toBe(['anterior' => '2027-03-06', 'nueva' => '2027-06-06', 'motivo' => 'Pedido de la universidad.']);
});

// Revisión del #761: el cruce caía en `fecha_inicio` y el convenio en
// `convenio_id`, que el modal de ampliar no tiene; no se veía nada.
it('ampliar responde en la fecha: otra pasantía que se cruza y el convenio que no llega', function () {
    $id = ($this->registrar)()->assertCreated()->json('datos.id');
    ($this->registrar)(['fecha_inicio' => '2027-03-15', 'fecha_fin_prevista' => '2027-05-28'])->assertCreated();
    $ampliar = fn (string $fecha) => $this->postJson("/api/v1/pasantias/{$id}/ampliar", ['fecha_fin_prevista' => $fecha, 'motivo' => 'Pedido de la universidad.']);

    $ampliar('2027-03-20')->assertStatus(422)
        ->assertJsonPath('errores.fecha_fin_prevista.0', 'El estudiante ya tiene otra pasantía en esas fechas.')
        ->assertJsonMissingPath('errores.fecha_inicio');

    $this->convenio->update(['vigente_hasta' => '2027-03-10']);
    $ampliar('2027-03-12')->assertStatus(422)
        ->assertJsonPath('errores.fecha_fin_prevista.0', 'El convenio N.º GADPE-UTP-001 no rige en todas las fechas de la pasantía.')
        ->assertJsonMissingPath('errores.convenio_id');

    expect(Pasantia::find($id)->fecha_fin_prevista->toDateString())->toBe('2027-02-26');
});

it('anula con motivo; una anulada ya no se corrige ni se anula otra vez', function () {
    $id = ($this->registrar)()->assertCreated()->json('datos.id');

    $ficha = $this->postJson("/api/v1/pasantias/{$id}/anular", ['motivo' => 'Se registró dos veces por error.'])->assertOk()->json('datos');
    expect($ficha['situacion'])->toBe('anulada')->and($ficha['motivo_anulacion'])->toBe('Se registró dos veces por error.')
        ->and($ficha['advertencias'])->toBe([]);

    $this->postJson("/api/v1/pasantias/{$id}/anular", ['motivo' => 'Otra vez, por si acaso.'])
        ->assertStatus(422)->assertJsonPath('mensaje', 'Esta pasantía está anulada: ya no se cambia.');
    $this->putJson("/api/v1/pasantias/{$id}", ($this->practica)())->assertStatus(422);
    expect(Pasantia::find($id)->anulada_por)->toBe($this->th->id);
});

it('corrige los datos del estudiante sin cambiar su documento', function () {
    ($this->registrar)()->assertCreated();
    $pasante = Pasante::first();

    $datos = ($this->estudiante)(['nombres' => 'María Josefa', 'numero_documento' => '0809999999']);
    $this->putJson("/api/v1/pasantias/pasantes/{$pasante->id}", ['pasante' => $datos])->assertOk()
        ->assertJsonPath('datos.nombres', 'María Josefa')
        ->assertJsonPath('datos.numero_documento', '0801234567');
});

// ── El convenio de sus pasantías ───────────────────────────────

// Revisión del #758, decidido con el usuario: corregir el convenio no deja fuera
// a las pasantías que lo usan; se dice cuáles. Antes se guardaba, y después
// esas pasantías ya no se podían corregir ni ampliar.
it('corregir el convenio no deja fuera a sus pasantías; lo demás sí se corrige', function () {
    $id = ($this->registrar)()->assertCreated()->json('datos.id');
    $corregir = fn (array $cambio) => $this->postJson("/api/v1/pasantias/convenios/{$this->convenio->id}", [
        'institucion_educativa_id' => $this->institucion->id, 'numero' => 'GADPE-UTP-001',
        'modalidades' => ['practica_laboral', 'pasantia'], 'vigente_desde' => '2026-01-15', 'vigente_hasta' => '2028-01-14',
        ...$cambio,
    ]);
    $fuera = 'la pasantía de Quiñónez Cortez María José (07/12/2026 – 26/02/2027): corríjala o anúlela primero.';

    $otra = InstitucionEducativa::create(['nombre' => 'Instituto Superior Esmeraldas', 'tipo' => 'instituto_superior']);
    $corregir(['institucion_educativa_id' => $otra->id])->assertStatus(422)
        ->assertJsonPath('errores.institucion_educativa_id.0', "No se cambia la institución: la usa {$fuera}");
    $corregir(['modalidades' => ['pasantia']])->assertStatus(422)
        ->assertJsonPath('errores.modalidades.0', "Sin esa modalidad queda fuera {$fuera}");
    $corregir(['vigente_desde' => '2026-12-10'])->assertStatus(422)
        ->assertJsonPath('errores.vigente_desde.0', "Con ese inicio queda fuera {$fuera}");
    $corregir(['vigente_hasta' => '2027-01-31'])->assertStatus(422)
        ->assertJsonPath('errores.vigente_hasta.0', "Con ese fin queda fuera {$fuera}");

    $corregir(['observacion' => 'Renovado por el Prefecto.', 'vigente_hasta' => '2029-01-14'])->assertOk()
        ->assertJsonPath('datos.observacion', 'Renovado por el Prefecto.');

    // Una anulada no cuenta.
    $this->postJson("/api/v1/pasantias/{$id}/anular", ['motivo' => 'Se registró con el convenio equivocado.'])->assertOk();
    $corregir(['modalidades' => ['pasantia']])->assertOk();
});

it('con el convenio terminado, la pasantía se corrige sin salir de su período, pero no se amplía', function () {
    $id = ($this->registrar)()->assertCreated()->json('datos.id');
    $this->postJson("/api/v1/pasantias/convenios/{$this->convenio->id}/terminar", [
        'terminado_en' => '2027-01-15', 'motivo' => 'La universidad cerró la carrera.',
    ])->assertOk();

    // Sus pasantías «siguen» (6.8): antes ni la carrera se le podía corregir.
    $this->putJson("/api/v1/pasantias/{$id}", ($this->practica)(['carrera' => 'Ingeniería Civil']))->assertOk()
        ->assertJsonPath('datos.carrera', 'Ingeniería Civil');

    $this->postJson("/api/v1/pasantias/{$id}/ampliar", ['fecha_fin_prevista' => '2027-03-31', 'motivo' => 'Pedido de la universidad.'])
        ->assertStatus(422)
        ->assertJsonPath('errores.fecha_fin_prevista.0', 'El convenio N.º GADPE-UTP-001 no rige en todas las fechas de la pasantía.');
});

// ── Documentos ─────────────────────────────────────────────────

it('sube, descarga y quita documentos en el disco privado', function () {
    $id = ($this->registrar)()->assertCreated()->json('datos.id');

    $this->post("/api/v1/pasantias/{$id}/documentos", [
        'tipo' => 'oficio_institucion', 'archivo' => UploadedFile::fake()->create('oficio.pdf', 200, 'application/pdf'),
    ], ['Accept' => 'application/json'])->assertCreated();

    $ficha = $this->getJson("/api/v1/pasantias/{$id}")->assertOk()->json('datos');
    $documento = $ficha['documentos'][0];
    expect($documento['nombre'])->toBe('oficio.pdf')
        ->and($documento)->not->toHaveKey('ruta')
        ->and(array_column($ficha['documentos_faltantes'], 'tipo'))->toBe(['cedula', 'matricula']);
    Storage::disk('local')->assertExists(Pasantia::find($id)->documentos()->first()->ruta);

    $this->get("/api/v1/pasantias/{$id}/documentos/{$documento['id']}")->assertOk()->assertDownload('oficio.pdf');

    // El documento de otra pasantía no se alcanza por esta.
    $otra = ($this->registrar)(['fecha_inicio' => '2027-03-01', 'fecha_fin_prevista' => '2027-05-28'])->json('datos.id');
    $this->deleteJson("/api/v1/pasantias/{$otra}/documentos/{$documento['id']}")->assertNotFound();

    $this->deleteJson("/api/v1/pasantias/{$id}/documentos/{$documento['id']}")->assertOk();
    expect(Pasantia::find($id)->documentos()->count())->toBe(0);
});

it('a una anulada no se le suben documentos', function () {
    $id = ($this->registrar)()->assertCreated()->json('datos.id');
    $this->postJson("/api/v1/pasantias/{$id}/anular", ['motivo' => 'Se registró dos veces por error.'])->assertOk();

    $this->post("/api/v1/pasantias/{$id}/documentos", [
        'tipo' => 'cedula', 'archivo' => UploadedFile::fake()->image('cedula.jpg'),
    ], ['Accept' => 'application/json'])->assertStatus(422);
});

// ── Quién entra ─────────────────────────────────────────────────

it('el auditor consulta pero no registra; un servidor no entra', function () {
    $id = ($this->registrar)()->assertCreated()->json('datos.id');

    $auditor = User::factory()->create();
    $auditor->assignRole('auditor');
    $this->actingAs($auditor, 'sanctum');
    $this->getJson('/api/v1/pasantias')->assertOk();
    $this->getJson("/api/v1/pasantias/{$id}")->assertOk();
    $this->postJson("/api/v1/pasantias/{$id}/anular", ['motivo' => 'Prueba de permisos.'])->assertForbidden();
    $this->getJson("/api/v1/pasantias/{$id}/tutores")->assertForbidden();

    $servidor = User::factory()->create();
    $servidor->assignRole('servidor');
    $this->actingAs($servidor, 'sanctum');
    $this->getJson('/api/v1/pasantias')->assertForbidden();
    $this->getJson("/api/v1/pasantias/{$id}")->assertForbidden();
});
