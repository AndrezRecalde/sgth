<?php

namespace Tests\Feature\Pasantias;

use App\Enums\RegimenLaboral;
use App\Models\Asistencia\FeriadoInstitucional;
use App\Models\Estructura\Puesto;
use App\Models\Estructura\UnidadAdministrativa;
use App\Models\Expediente\ContratoServidor;
use App\Models\Expediente\Servidor;
use App\Models\Pasantias\InstitucionEducativa;
use App\Models\Pasantias\Pasante;
use App\Models\Pasantias\Pasantia;
use App\Models\Pasantias\RegistroSemanalPasantia;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
| Pasantías, PR 3 (docs/diseno-pasantias.md, 6.5 y 6.12): el tutor pasa la
| hoja de firmas por semanas, el porcentaje de asistencia, «Mis pasantes» y
| los estudiantes de la unidad en «Mi equipo», donde el jefe designa al tutor.
|
| Hoy es el lunes 28 de diciembre de 2026. La práctica va del lunes 7 de
| diciembre al viernes 26 de febrero, de lunes a viernes de 8:00 a 14:00; el
| 25 de diciembre es feriado.
*/
beforeEach(function () {
    foreach (['admin-uath', 'asistente-uath', 'auditor', 'servidor'] as $rol) {
        Role::firstOrCreate(['name' => $rol, 'guard_name' => 'sanctum']);
    }
    (require database_path('migrations/2027_01_08_000000_crear_permisos_de_pasantias.php'))->up();
    $this->travelTo(Carbon::parse('2026-12-28 10:00'));
    FeriadoInstitucional::create(['mes' => 12, 'dia' => 25, 'descripcion' => 'Navidad', 'es_nacional' => true, 'es_movil' => false]);

    $this->planificacion = unidadDePrueba(['nombre' => 'Dirección de Planificación']);
    $this->estudios = unidadDePrueba(['nombre' => 'Jefatura de Estudios', 'nivel' => 2, 'unidad_padre_id' => $this->planificacion->id]);
    $this->financiero = unidadDePrueba(['nombre' => 'Dirección Financiera']);

    $cedula = 1700000100;
    // Un servidor con vínculo vigente y su cuenta.
    $this->persona = function (string $apellido, UnidadAdministrativa $unidad, Puesto $puesto) use (&$cedula) {
        $servidor = Servidor::create([
            'cedula' => (string) (++$cedula), 'nombre' => 'Ana', 'apellido' => $apellido,
            'regimen_laboral' => RegimenLaboral::LOSEP, 'estado' => true,
            'puesto_id' => $puesto->id, 'unidad_administrativa_id' => $unidad->id,
        ]);
        ContratoServidor::create([
            'servidor_id' => $servidor->id, 'tipo_nombramiento' => 'nombramiento_permanente',
            'unidad_administrativa_id' => $unidad->id, 'puesto_id' => $puesto->id,
            'fecha_inicio' => '2024-01-02', 'estado' => 'vigente', 'remuneracion' => 1000,
        ]);
        $usuario = User::factory()->create(['servidor_id' => $servidor->id]);
        $usuario->assignRole('servidor');

        return $usuario;
    };

    $this->jefe = ($this->persona)('Jefe', $this->planificacion, puestoJefeDePrueba($this->planificacion, 'Director de Planificación'));
    $this->analista = ($this->persona)('Analista', $this->estudios, puestoDePrueba($this->estudios));
    $this->ajeno = ($this->persona)('Ajeno', $this->financiero, puestoDePrueba($this->financiero));
    $this->th = User::factory()->create();
    $this->th->assignRole('asistente-uath');

    $institucion = InstitucionEducativa::create(['nombre' => 'Universidad Técnica de Prueba', 'siglas' => 'UTP', 'tipo' => 'universidad']);
    $pasante = Pasante::create([
        'tipo_documento' => 'cedula', 'numero_documento' => '0801234567', 'nombres' => 'María José',
        'apellidos' => 'Quiñónez Cortez', 'genero' => 'femenino', 'fecha_nacimiento' => '2003-05-20',
        'tiene_discapacidad' => true, 'tipo_discapacidad' => 'fisica', 'porcentaje_discapacidad' => 40,
    ]);
    $this->pasantia = Pasantia::create([
        'pasante_id' => $pasante->id, 'modalidad' => 'practica_laboral', 'institucion_educativa_id' => $institucion->id,
        'oficio_institucion_numero' => 'UTP-450', 'oficio_institucion_fecha' => '2026-11-25',
        'oficio_institucion_firmante' => 'Carlos Mina', 'oficio_institucion_cargo' => 'Decano',
        'carrera' => 'Ingeniería en Sistemas', 'unidad_administrativa_id' => $this->planificacion->id,
        'tutor_servidor_id' => $this->jefe->servidor_id,
        'fecha_inicio' => '2026-12-07', 'fecha_fin_prevista' => '2027-02-26',
        'dias_jornada' => [1, 2, 3, 4, 5], 'hora_entrada' => '08:00', 'hora_salida' => '14:00',
        'horas_requeridas' => 240, 'actividades_planificadas' => 'Levantamiento de procesos.', 'estado' => 'registrada',
    ]);

    // Una semana: las horas o la falta de cada día, de lunes a domingo.
    $this->semana = fn (string $lunes, array $dias, ?string $actividades = 'Levantamiento de procesos.') => [
        'semana' => $lunes,
        'dias' => collect($dias)->mapWithKeys(fn ($valor, $i) => [$i + 1 => is_string($valor) ? ['falta' => $valor] : ['horas' => $valor]])->all(),
        'actividades' => $actividades,
    ];
    $this->guardar = fn (User $quien, array $semanas) => $this->actingAs($quien, 'sanctum')
        ->putJson("/api/v1/pasantias/{$this->pasantia->id}/asistencia", ['semanas' => $semanas]);
});

// ── La asistencia ──────────────────────────────────────────────

it('el tutor pasa varias semanas de una vez y sale el porcentaje', function () {
    $datos = ($this->guardar)($this->jefe, [
        ($this->semana)('2026-12-07', [6, 6, 6, 6, 6, null, null]),
        ($this->semana)('2026-12-14', [6, 'justificada', 'injustificada', 6, 6, null, null]),
        // El viernes 25 es feriado: no se anota nada.
        ($this->semana)('2026-12-21', [6, 6, 6, 6, null, null, null]),
    ])->assertOk()->json('datos');

    // 12 asistidos de 14 programados, menos la justificada: 12 ÷ 13.
    expect($datos['resumen'])->toMatchArray([
        'horas' => 72, 'dias_programados' => 14, 'dias_asistidos' => 12,
        'faltas_justificadas' => 1, 'faltas_injustificadas' => 1,
        'porcentaje' => 92.3, 'alcanza_minimo' => true,
        'semanas_total' => 12, 'semanas_registradas' => 3, 'semanas_pendientes' => 0,
    ])->and($datos['editable'])->toBeTrue();

    $navidad = collect($datos['semanas'][2]['dias'])->firstWhere('dia', 5);
    expect($navidad)->toMatchArray(['fecha' => '2026-12-25', 'feriado' => true, 'programado' => false]);
    expect(RegistroSemanalPasantia::count())->toBe(3)
        ->and(RegistroSemanalPasantia::first()->registrado_por)->toBe($this->jefe->id);
});

it('las semanas que ya pasaron sin registrar quedan pendientes', function () {
    $datos = $this->actingAs($this->jefe, 'sanctum')->getJson("/api/v1/pasantias/{$this->pasantia->id}/asistencia")->assertOk()->json('datos');

    expect($datos['resumen']['semanas_pendientes'])->toBe(3)
        ->and($datos['resumen']['porcentaje'])->toBeNull()
        ->and(array_column($datos['semanas'], 'pendiente'))->toBe([true, true, true, ...array_fill(0, 9, false)]);
});

it('un sábado con horas es jornada diferenciada: suma horas, no porcentaje', function () {
    $resumen = ($this->guardar)($this->jefe, [($this->semana)('2026-12-07', [6, 6, 6, 6, 'injustificada', 4, null])])
        ->assertOk()->json('datos.resumen');

    expect($resumen)->toMatchArray(['horas' => 28, 'dias_asistidos' => 4, 'dias_programados' => 5, 'porcentaje' => 80]);
});

it('se corrige una semana: no se duplica', function () {
    ($this->guardar)($this->jefe, [($this->semana)('2026-12-07', [6, 6, 6, 6, 6, null, null])])->assertOk();
    ($this->guardar)($this->jefe, [($this->semana)('2026-12-07', [6, 6, 6, 6, 'justificada', null, null])])->assertOk();

    expect(RegistroSemanalPasantia::count())->toBe(1)
        ->and(RegistroSemanalPasantia::first()->faltas_justificadas)->toBe(1);
});

it('cada error vuelve a su semana y su día, y no se guarda ninguna', function () {
    ($this->guardar)($this->jefe, [
        ($this->semana)('2026-12-07', [6, 6, null, 6, 6, 'justificada', null]),
        ($this->semana)('2026-12-28', [20, null, null, null, null, null, null], null),
    ])->assertStatus(422)->assertJsonPath('errores', fn (array $e) => $e === [
        'semanas.0.dias.3'        => ['Anote las horas o la falta del miércoles 09/12.'],
        'semanas.0.dias.6'        => ['No le tocaba el sábado 12/12: no hay falta que anotar.'],
        'semanas.1.dias.1'        => ['Más de 0 y hasta 16 horas.'],
        'semanas.1.actividades'   => ['Escriba las actividades de la semana.'],
    ]);

    expect(RegistroSemanalPasantia::count())->toBe(0);
});

it('no se anota lo que todavía no llega ni lo que está fuera de la pasantía', function () {
    ($this->guardar)($this->jefe, [($this->semana)('2026-12-28', [6, 6, null, null, null, null, null])])
        ->assertStatus(422)->assertJsonPath('errores', fn (array $e) => $e['semanas.0.dias.2'][0] === 'El martes 29/12 todavía no llega.');

    ($this->guardar)($this->jefe, [($this->semana)('2026-11-30', [6, null, null, null, null, null, null])])
        ->assertStatus(422)->assertJsonPath('errores', fn (array $e) => $e['semanas.0.semana'][0] === 'Esa semana está fuera de la pasantía.');

    ($this->guardar)($this->jefe, [($this->semana)('2026-12-08', [6, null, null, null, null, null, null])])
        ->assertStatus(422)->assertJsonPath('errores', fn (array $e) => $e['semanas.0.semana'][0] === 'La semana se identifica por su lunes.');
});

it('una pasantía anulada ya no cambia su asistencia', function () {
    $this->pasantia->update(['estado' => 'anulada', 'motivo_anulacion' => 'Error.', 'anulada_en' => now()]);

    ($this->guardar)($this->th, [($this->semana)('2026-12-07', [6, 6, 6, 6, 6, null, null])])
        ->assertStatus(422)->assertJsonPath('mensaje', 'Esta pasantía está anulada: su asistencia ya no se cambia.');
});

// ── Quién ve y quién registra ──────────────────────────────────

it('registran el tutor y Talento Humano; el jefe y el auditor solo ven; los demás, nada', function () {
    $semana = [($this->semana)('2026-12-07', [6, 6, 6, 6, 6, null, null])];
    $this->pasantia->update(['tutor_servidor_id' => $this->analista->servidor_id]);
    $auditor = User::factory()->create();
    $auditor->assignRole('auditor');
    $ver = fn (User $quien) => $this->actingAs($quien, 'sanctum')->getJson("/api/v1/pasantias/{$this->pasantia->id}/asistencia");

    ($this->guardar)($this->analista, $semana)->assertOk();
    ($this->guardar)($this->th, $semana)->assertOk();
    ($this->guardar)($this->jefe, $semana)->assertForbidden();
    ($this->guardar)($auditor, $semana)->assertForbidden();
    ($this->guardar)($this->ajeno, $semana)->assertForbidden();

    $ver($this->jefe)->assertOk()->assertJsonPath('datos.editable', false);
    $ver($auditor)->assertOk()->assertJsonPath('datos.editable', false);
    $ver($this->analista)->assertOk()->assertJsonPath('datos.editable', true);
    $ver($this->ajeno)->assertForbidden();
});

// ── «Mis pasantes» ─────────────────────────────────────────────

it('el tutor ve en «Mis pasantes» las suyas, sin los datos personales del estudiante', function () {
    $lista = $this->actingAs($this->jefe, 'sanctum')->getJson('/api/v1/autoservicio/mis-pasantes')->assertOk()->json('datos');

    expect($lista)->toHaveCount(1)
        ->and($lista[0])->toMatchArray(['estudiante' => 'Quiñónez Cortez María José', 'institucion' => 'UTP', 'situacion' => 'en_curso'])
        ->and($lista[0])->not->toHaveKeys(['pasante', 'tipo_discapacidad'])
        ->and($lista[0]['avance']['semanas_pendientes'])->toBe(3);

    $this->getJson("/api/v1/autoservicio/mis-pasantes/{$this->pasantia->id}")->assertOk()
        ->assertJsonPath('datos.actividades_planificadas', 'Levantamiento de procesos.');

    $this->actingAs($this->ajeno, 'sanctum')->getJson('/api/v1/autoservicio/mis-pasantes')->assertOk()->assertJsonCount(0, 'datos');
    $this->getJson("/api/v1/autoservicio/mis-pasantes/{$this->pasantia->id}")->assertForbidden();
});

it('la sesión cuenta las tutorías, para el menú del Portal', function () {
    $this->actingAs($this->jefe, 'sanctum')->getJson('/api/v1/auth/perfil')->assertOk()->assertJsonPath('datos.servidor.tutorias', 1);
    $this->actingAs($this->ajeno, 'sanctum')->getJson('/api/v1/auth/perfil')->assertOk()->assertJsonPath('datos.servidor.tutorias', 0);
});

// ── «Mi equipo»: el jefe designa al tutor ──────────────────────

it('el jefe ve a los estudiantes de su unidad y designa al tutor entre los suyos', function () {
    $this->actingAs($this->jefe, 'sanctum')->getJson('/api/v1/autoservicio/mi-equipo/estudiantes')
        ->assertOk()->assertJsonCount(1, 'datos')->assertJsonPath('datos.0.tutor', 'Jefe Ana');

    expect(array_column($this->getJson("/api/v1/autoservicio/mi-equipo/estudiantes/{$this->pasantia->id}/tutores")->json('datos'), 'nombre'))
        ->toBe(['Analista Ana', 'Jefe Ana']);

    $this->patchJson("/api/v1/autoservicio/mi-equipo/estudiantes/{$this->pasantia->id}/tutor", ['tutor_servidor_id' => $this->ajeno->servidor_id])
        ->assertStatus(422)->assertJsonValidationErrorFor('tutor_servidor_id', 'errores');

    $this->patchJson("/api/v1/autoservicio/mi-equipo/estudiantes/{$this->pasantia->id}/tutor", ['tutor_servidor_id' => $this->analista->servidor_id])
        ->assertOk()->assertJsonPath('datos.tutor', 'Analista Ana');
    expect($this->pasantia->fresh()->tutor_designado_por)->toBe($this->jefe->id);

    // El nuevo tutor la ve en «Mis pasantes».
    $this->actingAs($this->analista, 'sanctum')->getJson('/api/v1/autoservicio/mis-pasantes')->assertJsonCount(1, 'datos');
});

it('quien no dirige la unidad no ve sus estudiantes ni designa', function () {
    $this->actingAs($this->ajeno, 'sanctum')->getJson('/api/v1/autoservicio/mi-equipo/estudiantes')->assertOk()->assertJsonCount(0, 'datos');
    $this->getJson("/api/v1/autoservicio/mi-equipo/estudiantes/{$this->pasantia->id}/tutores")->assertForbidden();
    $this->patchJson("/api/v1/autoservicio/mi-equipo/estudiantes/{$this->pasantia->id}/tutor", ['tutor_servidor_id' => $this->ajeno->servidor_id])
        ->assertForbidden();
});
