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
use App\Models\Pasantias\AsistenciaMensualPasantia;
use App\Models\Pasantias\PasantiaDocumento;
use App\Models\User;
use App\Services\Pasantias\AsistenciaPasantia;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
| Pasantías, PR 3 (docs/diseno-pasantias.md, 6.5 y 6.12): la asistencia se
| confirma por mes con la hoja de firmas escaneada y se anotan solo las
| excepciones (decisión del 2026-12-04); el porcentaje; «Mis pasantes»; y los
| estudiantes de la unidad en «Mi equipo», donde el jefe designa al tutor.
|
| Hoy es el lunes 4 de enero de 2027. La práctica va del lunes 7 de diciembre
| al viernes 26 de febrero, de lunes a viernes de 8:00 a 14:00; el 25 de
| diciembre es feriado. Diciembre tiene 18 días del horario.
*/
beforeEach(function () {
    foreach (['admin-uath', 'asistente-uath', 'auditor', 'servidor'] as $rol) {
        Role::firstOrCreate(['name' => $rol, 'guard_name' => 'sanctum']);
    }
    (require database_path('migrations/2027_01_08_000000_crear_permisos_de_pasantias.php'))->up();
    $this->travelTo(Carbon::parse('2027-01-04 10:00'));
    Storage::fake('local');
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

    // Confirmar un mes: las excepciones por fecha y, si va, la hoja escaneada.
    $this->confirmar = fn (User $quien, string $mes, array $excepciones = [], bool $conHoja = true, ?string $actividades = null) => $this
        ->actingAs($quien, 'sanctum')
        ->post("/api/v1/pasantias/{$this->pasantia->id}/asistencia/{$mes}", array_filter([
            'excepciones' => json_encode((object) $excepciones),
            'actividades' => $actividades,
            'archivo'     => $conHoja ? UploadedFile::fake()->create("hoja-{$mes}.pdf", 120, 'application/pdf') : null,
        ]), ['Accept' => 'application/json']);
});

// ── La asistencia del mes ──────────────────────────────────────

it('se confirma el mes con la hoja: los días del horario cuentan como asistidos', function () {
    $datos = ($this->confirmar)($this->jefe, '2026-12', [], true, 'Levantamiento de procesos.')->assertOk()->json('datos');

    expect($datos['resumen'])->toMatchArray([
        'horas' => 108, 'dias_programados' => 18, 'dias_asistidos' => 18, 'faltas_justificadas' => 0,
        'porcentaje' => 100, 'alcanza_minimo' => true,
        'meses_total' => 3, 'meses_confirmados' => 1, 'meses_pendientes' => 0,
    ])->and($datos['editable'])->toBeTrue()
        ->and($datos['horas_diarias'])->toEqual(6);

    $diciembre = $datos['meses'][0];
    expect($diciembre)->toMatchArray(['mes' => '2026-12', 'etiqueta' => 'diciembre de 2026', 'confirmado' => true, 'desde' => '2026-12-07'])
        ->and($diciembre['hoja']['nombre'])->toBe('hoja-2026-12.pdf')
        ->and(collect($diciembre['dias'])->firstWhere('fecha', '2026-12-25'))->toMatchArray(['feriado' => true, 'programado' => false, 'horas' => null]);

    // La hoja queda también entre los documentos de la pasantía.
    $hoja = PasantiaDocumento::sole();
    expect($hoja->tipo->value)->toBe('hoja_asistencia')
        ->and($hoja->observacion)->toBe('Hoja de diciembre de 2026')
        ->and(AsistenciaMensualPasantia::sole()->confirmado_por)->toBe($this->jefe->id);
});

it('se anotan solo las excepciones: faltas, otras horas y la jornada diferenciada', function () {
    $resumen = ($this->confirmar)($this->jefe, '2026-12', [
        '2026-12-09' => ['falta' => 'justificada'],
        '2026-12-10' => ['falta' => 'injustificada'],
        '2026-12-11' => ['horas' => 4],
        // Un sábado: suma horas, no días.
        '2026-12-12' => ['horas' => 3],
    ])->assertOk()->json('datos.resumen');

    // 16 asistidos de 18, menos la justificada: 16 ÷ 17.
    expect($resumen)->toMatchArray([
        'horas' => 97, 'dias_programados' => 18, 'dias_asistidos' => 16,
        'faltas_justificadas' => 1, 'faltas_injustificadas' => 1, 'porcentaje' => 94.1,
    ]);
});

it('la primera confirmación pide la hoja; al corregir el mes se queda la que había', function () {
    ($this->confirmar)($this->jefe, '2026-12', [], false)->assertStatus(422)
        ->assertJsonPath('errores.archivo.0', 'Suba la hoja de control firmada del mes, escaneada: es el respaldo de la confirmación.');

    ($this->confirmar)($this->jefe, '2026-12')->assertOk();
    $hoja = AsistenciaMensualPasantia::sole()->documento_id;

    ($this->confirmar)($this->jefe, '2026-12', ['2026-12-09' => ['falta' => 'justificada']], false)->assertOk();
    expect(AsistenciaMensualPasantia::sole())->documento_id->toBe($hoja)->faltas_justificadas->toBe(1);
});

it('el mes se confirma cuando termina, y solo los de la pasantía', function () {
    // Enero acaba en domingo: su último día del horario es el viernes 29.
    ($this->confirmar)($this->jefe, '2027-01')->assertStatus(422)
        ->assertJsonPath('errores.mes.0', 'El mes se confirma cuando termina: el 29/01/2027 desde las 14:00.');
    ($this->confirmar)($this->jefe, '2026-11')->assertStatus(422)
        ->assertJsonPath('errores.mes.0', 'Ese mes está fuera de la pasantía.');

    expect(AsistenciaMensualPasantia::count())->toBe(0)->and(PasantiaDocumento::count())->toBe(0);
});

it('cada excepción mal anotada vuelve a su día, y no se guarda nada', function () {
    ($this->confirmar)($this->jefe, '2026-12', [
        '2026-12-05' => ['horas' => 6],
        '2026-12-08' => ['horas' => 6, 'falta' => 'justificada'],
        '2026-12-13' => ['falta' => 'injustificada'],
        '2026-12-14' => ['horas' => 20],
    ])->assertStatus(422)->assertJsonPath('errores', fn (array $e) => $e === [
        'excepciones.2026-12-05' => ['Ese día no es de este mes de la pasantía.'],
        'excepciones.2026-12-08' => ['Anote otras horas o la falta.'],
        'excepciones.2026-12-13' => ['No le tocaba ese día: no hay falta que anotar.'],
        'excepciones.2026-12-14' => ['Más de 0 y hasta 16 horas.'],
    ]);

    expect(AsistenciaMensualPasantia::count())->toBe(0);
});

it('un mes que terminó sin confirmar queda pendiente', function () {
    $datos = $this->actingAs($this->jefe, 'sanctum')->getJson("/api/v1/pasantias/{$this->pasantia->id}/asistencia")->assertOk()->json('datos');

    expect($datos['resumen'])->toMatchArray(['meses_pendientes' => 1, 'porcentaje' => null])
        ->and(array_column($datos['meses'], 'pendiente'))->toBe([true, false, false])
        // Sin confirmar, enseña cómo quedaría.
        ->and($datos['meses'][0]['dias_asistidos'])->toBe(18);
});

it('la hoja que respalda un mes no se quita', function () {
    ($this->confirmar)($this->jefe, '2026-12')->assertOk();
    $hoja = PasantiaDocumento::sole();

    $this->actingAs($this->th, 'sanctum')->deleteJson("/api/v1/pasantias/{$this->pasantia->id}/documentos/{$hoja->id}")
        ->assertStatus(422)
        ->assertJsonPath('mensaje', 'Esta hoja respalda la asistencia de diciembre de 2026: para cambiarla, vuelva a confirmar ese mes con la hoja correcta.');
});

it('una pasantía anulada ya no cambia su asistencia', function () {
    $this->pasantia->update(['estado' => 'anulada', 'motivo_anulacion' => 'Error.', 'anulada_en' => now()]);

    ($this->confirmar)($this->th, '2026-12')->assertStatus(422)
        ->assertJsonPath('mensaje', 'Esta pasantía está anulada: su asistencia ya no se cambia.');
});

// ── Quién ve y quién confirma ──────────────────────────────────

it('confirman el tutor y Talento Humano; el jefe y el auditor solo ven; los demás, nada', function () {
    $this->pasantia->update(['tutor_servidor_id' => $this->analista->servidor_id]);
    $auditor = User::factory()->create();
    $auditor->assignRole('auditor');
    $ver = fn (User $quien) => $this->actingAs($quien, 'sanctum')->getJson("/api/v1/pasantias/{$this->pasantia->id}/asistencia");

    ($this->confirmar)($this->analista, '2026-12')->assertOk();
    ($this->confirmar)($this->th, '2026-12')->assertOk();
    ($this->confirmar)($this->jefe, '2026-12')->assertForbidden();
    ($this->confirmar)($auditor, '2026-12')->assertForbidden();
    ($this->confirmar)($this->ajeno, '2026-12')->assertForbidden();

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
        ->and($lista[0]['avance']['meses_pendientes'])->toBe(1);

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

// ── Revisión del #764 (2026-12-07): el avance en vivo ──────────

it('el último día, el mes se confirma desde la hora de salida', function () {
    $this->travelTo(Carbon::parse('2026-12-31 10:00'));
    ($this->confirmar)($this->jefe, '2026-12')->assertStatus(422)
        ->assertJsonPath('errores.mes.0', 'El mes se confirma cuando termina: el 31/12/2026 desde las 14:00.');

    $this->travelTo(Carbon::parse('2026-12-31 14:30'));
    ($this->confirmar)($this->jefe, '2026-12')->assertOk();
});

it('ampliar el plazo deja por completar el mes que ya estaba confirmado', function () {
    // La práctica iba a terminar el viernes 12 de febrero, y febrero se confirmó ese día.
    $this->pasantia->update(['fecha_fin_prevista' => '2027-02-12']);
    $this->travelTo(Carbon::parse('2027-02-12 15:00'));
    ($this->confirmar)($this->jefe, '2027-02')->assertOk();

    // Se amplía hasta el 26: febrero gana diez días del horario que nadie confirmó.
    $this->pasantia->update(['fecha_fin_prevista' => '2027-02-26']);
    $this->travelTo(Carbon::parse('2027-02-26 15:00'));
    $datos = $this->actingAs($this->jefe, 'sanctum')->getJson("/api/v1/pasantias/{$this->pasantia->id}/asistencia")->json('datos');

    expect(collect($datos['meses'])->firstWhere('mes', '2027-02'))->toMatchArray([
        'confirmado' => false, 'incompleto' => true, 'pendiente' => true, 'confirmado_hasta' => '2027-02-12',
        'dias_programados' => 10, 'horas_total' => 60,
    ])->and($datos['resumen'])->toMatchArray(['horas' => 60, 'dias_programados' => 10, 'meses_confirmados' => 0]);

    // Completarlo pide la hoja del mes entero.
    ($this->confirmar)($this->jefe, '2027-02', [], false)->assertStatus(422)
        ->assertJsonPath('errores.archivo.0', 'Suba la hoja de control del mes completo: la que hay cubre hasta el 12/02/2027.');
    expect(($this->confirmar)($this->jefe, '2027-02')->assertOk()->json('datos.resumen'))
        ->toMatchArray(['horas' => 120, 'dias_programados' => 20, 'meses_confirmados' => 1]);
});

it('ampliar hasta un fin de semana no deja el mes por completar', function () {
    $this->travelTo(Carbon::parse('2027-02-26 15:00'));
    ($this->confirmar)($this->jefe, '2027-02')->assertOk();

    // El 27 y el 28 son sábado y domingo: no hay día del horario sin confirmar.
    $this->pasantia->update(['fecha_fin_prevista' => '2027-02-28']);
    $febrero = collect($this->actingAs($this->jefe, 'sanctum')->getJson("/api/v1/pasantias/{$this->pasantia->id}/asistencia")->json('datos.meses'))
        ->firstWhere('mes', '2027-02');

    expect($febrero)->toMatchArray(['confirmado' => true, 'incompleto' => false]);
});

it('corregir el horario o registrar un feriado después de confirmar cambia el avance', function () {
    ($this->confirmar)($this->jefe, '2026-12')->assertOk();
    $avance = fn () => $this->actingAs($this->jefe, 'sanctum')->getJson("/api/v1/pasantias/{$this->pasantia->id}/asistencia")->json('datos.resumen');

    // De 8:00 a 13:00: cinco horas por día en vez de seis.
    $this->pasantia->update(['hora_salida' => '13:00']);
    expect($avance())->toMatchArray(['horas' => 90, 'dias_programados' => 18]);

    // El 24 de diciembre pasa a ser feriado: deja de ser un día del horario.
    // Se mira con un servicio nuevo: dentro de una prueba, el controlador de
    // las peticiones anteriores ya tiene los feriados en memoria.
    FeriadoInstitucional::create(['mes' => 12, 'dia' => 24, 'descripcion' => 'Nochebuena', 'es_nacional' => false, 'es_movil' => false]);
    expect(app(AsistenciaPasantia::class)->resumen($this->pasantia->fresh('meses')))
        ->toMatchArray(['horas' => 85, 'dias_programados' => 17, 'dias_asistidos' => 17]);
});

it('un mes confirmado que queda fuera del período ya no cuenta', function () {
    ($this->confirmar)($this->jefe, '2026-12')->assertOk();

    // Se corrige el inicio al 4 de enero: diciembre ya no es de la pasantía.
    $this->pasantia->update(['fecha_inicio' => '2027-01-04']);
    $resumen = $this->actingAs($this->jefe, 'sanctum')->getJson("/api/v1/pasantias/{$this->pasantia->id}/asistencia")->json('datos.resumen');

    expect($resumen)->toMatchArray(['horas' => 0, 'dias_programados' => 0, 'meses_total' => 2, 'meses_confirmados' => 0]);
});

// ── Segunda revisión del #764 (2026-12-08) ─────────────────────

it('un mes sin días del horario no se pide, pero se confirma si hubo jornada diferenciada', function () {
    // Termina el sábado 1 de mayo: mayo no tiene ningún día del horario.
    $this->pasantia->update(['fecha_fin_prevista' => '2027-05-01']);
    $this->travelTo(Carbon::parse('2027-05-03 10:00'));
    foreach (['2026-12', '2027-01', '2027-02', '2027-03', '2027-04'] as $mes) {
        ($this->confirmar)($this->jefe, $mes)->assertOk();
    }

    $datos = $this->actingAs($this->th, 'sanctum')->getJson("/api/v1/pasantias/{$this->pasantia->id}/asistencia")->assertOk()->json('datos');
    expect(collect($datos['meses'])->firstWhere('mes', '2027-05'))->toMatchArray(['sin_jornada' => true, 'pendiente' => false, 'confirmado' => false])
        ->and($datos['resumen'])->toMatchArray(['meses_total' => 5, 'meses_confirmados' => 5, 'meses_pendientes' => 0])
        // Ya no frena el cierre ni la constancia.
        ->and(app(AsistenciaPasantia::class)->mesesSinConfirmar($this->pasantia->fresh('meses')))->toBe([]);

    // Si vino ese sábado, se anota como jornada diferenciada.
    ($this->confirmar)($this->jefe, '2027-05', ['2027-05-01' => ['horas' => 4]])->assertOk()
        ->assertJsonPath('datos.resumen.meses_total', 6)
        ->assertJsonPath('datos.resumen.meses_confirmados', 6);
});

it('un mes que acaba en fin de semana se confirma desde la salida del viernes', function () {
    $this->travelTo(Carbon::parse('2027-01-29 13:59'));
    ($this->confirmar)($this->jefe, '2027-01')->assertStatus(422)
        ->assertJsonPath('errores.mes.0', 'El mes se confirma cuando termina: el 29/01/2027 desde las 14:00.');

    $this->travelTo(Carbon::parse('2027-01-29 14:00'));
    ($this->confirmar)($this->jefe, '2027-01')->assertOk();
});

// Decidido con el usuario: pierde el acceso y se avisa; nada se reasigna solo.
it('el tutor que deja la institución pierde el acceso, y la ficha y «Mi equipo» lo avisan', function () {
    $this->pasantia->update(['tutor_servidor_id' => $this->analista->servidor_id]);
    $this->actingAs($this->analista, 'sanctum')->getJson("/api/v1/pasantias/{$this->pasantia->id}/asistencia")->assertOk();

    ContratoServidor::where('servidor_id', $this->analista->servidor_id)->update(['estado' => 'terminado']);

    $this->actingAs($this->analista, 'sanctum')->getJson("/api/v1/pasantias/{$this->pasantia->id}/asistencia")->assertForbidden();
    ($this->confirmar)($this->analista, '2026-12')->assertForbidden();
    $this->actingAs($this->analista, 'sanctum')->getJson('/api/v1/autoservicio/mis-pasantes')->assertOk()->assertJsonCount(0, 'datos');
    $this->actingAs($this->analista, 'sanctum')->getJson('/api/v1/auth/perfil')->assertOk()->assertJsonPath('datos.servidor.tutorias', 0);

    $this->actingAs($this->jefe, 'sanctum')->getJson('/api/v1/autoservicio/mi-equipo/estudiantes')->assertOk()
        ->assertJsonPath('datos.0.tutor', 'Analista Ana')
        ->assertJsonPath('datos.0.tutor_sin_vinculo', true);

    $this->actingAs($this->th, 'sanctum')->getJson("/api/v1/pasantias/{$this->pasantia->id}")->assertOk()
        ->assertJsonPath('datos.advertencias', fn (array $avisos) => in_array(
            'Su tutor, Analista Ana, ya no tiene vínculo vigente: designe a otro.', $avisos, true,
        ));
});

it('«Mis pasantes» lee los feriados las mismas veces con una pasantía que con tres', function () {
    $lecturasDeFeriados = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($this->jefe, 'sanctum')->getJson('/api/v1/autoservicio/mis-pasantes')->assertOk();

        return collect(DB::getQueryLog())->filter(fn (array $q) => str_contains($q['query'], 'feriados_institucionales'))->count();
    };
    $conUna = $lecturasDeFeriados();

    // Dos estudiantes más con el mismo tutor.
    foreach (['0802222222', '0803333333'] as $documento) {
        $otro = $this->pasantia->pasante->replicate()->fill(['numero_documento' => $documento]);
        $otro->save();
        $this->pasantia->replicate()->fill(['pasante_id' => $otro->id])->save();
    }

    expect($lecturasDeFeriados())->toBe($conUna)->and($conUna)->toBeGreaterThan(0);
});
