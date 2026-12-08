<?php

namespace Tests\Feature\Pasantias;

use App\Enums\RegimenLaboral;
use App\Models\Asistencia\FeriadoInstitucional;
use App\Models\Expediente\ContratoServidor;
use App\Models\Expediente\Servidor;
use App\Models\Pasantias\AsistenciaMensualPasantia;
use App\Models\Pasantias\InstitucionEducativa;
use App\Models\Pasantias\Pasante;
use App\Models\Pasantias\Pasantia;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
| Pasantías, PR 4 (docs/diseno-pasantias.md, 6.3, 6.6 y 6.7): la evaluación
| final del tutor, su informe impreso, el cierre (con evaluación y todos los
| meses confirmados; con menos del 80 % se cierra igual, con constancia) y la
| terminación antes de tiempo.
|
| La práctica va del lunes 7 de diciembre de 2026 al viernes 26 de febrero de
| 2027, de lunes a viernes de 8:00 a 14:00; el 25 de diciembre es feriado.
| La evaluación se abre el 16 de febrero, diez días antes del fin.
*/
beforeEach(function () {
    foreach (['admin-uath', 'asistente-uath', 'auditor', 'servidor'] as $rol) {
        Role::firstOrCreate(['name' => $rol, 'guard_name' => 'sanctum']);
    }
    (require database_path('migrations/2027_01_08_000000_crear_permisos_de_pasantias.php'))->up();
    Storage::fake('local');
    FeriadoInstitucional::create(['mes' => 12, 'dia' => 25, 'descripcion' => 'Navidad', 'es_nacional' => true, 'es_movil' => false]);

    $unidad = unidadDePrueba(['nombre' => 'Dirección de Planificación']);
    $puestoJefe = puestoJefeDePrueba($unidad, 'Director de Planificación');
    $puesto = puestoDePrueba($unidad);
    $cedula = 1700000200;
    $persona = function (string $apellido, $puesto) use ($unidad, &$cedula) {
        $servidor = Servidor::create([
            'cedula' => (string) (++$cedula), 'nombre' => 'Ana', 'apellido' => $apellido, 'regimen_laboral' => RegimenLaboral::LOSEP,
            'estado' => true, 'puesto_id' => $puesto->id, 'unidad_administrativa_id' => $unidad->id,
        ]);
        ContratoServidor::create([
            'servidor_id' => $servidor->id, 'tipo_nombramiento' => 'nombramiento_permanente', 'unidad_administrativa_id' => $unidad->id,
            'puesto_id' => $puesto->id, 'fecha_inicio' => '2024-01-02', 'estado' => 'vigente', 'remuneracion' => 1000,
        ]);
        $usuario = User::factory()->create(['servidor_id' => $servidor->id]);
        $usuario->assignRole('servidor');

        return $usuario;
    };
    $this->jefe = $persona('Jefe', $puestoJefe);
    $this->tutor = $persona('Tutora', $puesto);
    $this->th = User::factory()->create();
    $this->th->assignRole('asistente-uath');
    $this->auditor = User::factory()->create();
    $this->auditor->assignRole('auditor');

    $this->institucion = InstitucionEducativa::create(['nombre' => 'Universidad Técnica de Prueba', 'siglas' => 'UTP', 'tipo' => 'universidad']);
    $this->pasante = Pasante::create([
        'tipo_documento' => 'cedula', 'numero_documento' => '0801234567', 'nombres' => 'María José',
        'apellidos' => 'Quiñónez Cortez', 'genero' => 'femenino', 'fecha_nacimiento' => '2003-05-20', 'tiene_discapacidad' => false,
    ]);
    $this->pasantia = Pasantia::create([
        'pasante_id' => $this->pasante->id, 'modalidad' => 'practica_laboral', 'institucion_educativa_id' => $this->institucion->id,
        'oficio_institucion_numero' => 'UTP-450', 'oficio_institucion_fecha' => '2026-11-25',
        'oficio_institucion_firmante' => 'Carlos Mina', 'oficio_institucion_cargo' => 'Decano',
        'carrera' => 'Ingeniería en Sistemas', 'unidad_administrativa_id' => $unidad->id, 'tutor_servidor_id' => $this->tutor->servidor_id,
        'fecha_inicio' => '2026-12-07', 'fecha_fin_prevista' => '2027-02-26',
        'dias_jornada' => [1, 2, 3, 4, 5], 'hora_entrada' => '08:00', 'hora_salida' => '14:00',
        'horas_requeridas' => 240, 'actividades_planificadas' => 'Levantamiento de procesos.', 'estado' => 'registrada',
    ]);

    $this->evaluacion = ['criterios' => ['puntualidad' => 5, 'responsabilidad' => 5, 'conocimientos' => 4, 'calidad' => 5,
        'iniciativa' => 4, 'equipo' => 5, 'trato' => 5], 'resultado' => 'favorable', 'fortalezas' => 'Ordenada y puntual.'];
    $this->evaluar = fn (User $quien, array $cambios = []) => $this->actingAs($quien, 'sanctum')
        ->putJson("/api/v1/pasantias/{$this->pasantia->id}/evaluacion", [...$this->evaluacion, ...$cambios]);
    $this->confirmar = fn (string $mes, array $excepciones = []) => $this->actingAs($this->tutor, 'sanctum')
        ->post("/api/v1/pasantias/{$this->pasantia->id}/asistencia/{$mes}", [
            'excepciones' => json_encode((object) $excepciones),
            'archivo'     => UploadedFile::fake()->create("hoja-{$mes}.pdf", 100, 'application/pdf'),
        ], ['Accept' => 'application/json']);
    $this->revision = fn () => $this->actingAs($this->th, 'sanctum')->getJson("/api/v1/pasantias/{$this->pasantia->id}/cierre");
});

// ── La evaluación final ────────────────────────────────────────

it('la evaluación se abre diez días antes del fin y la registra el tutor', function () {
    $this->travelTo(Carbon::parse('2027-02-15 10:00'));
    ($this->evaluar)($this->tutor)->assertStatus(422)
        ->assertJsonPath('mensaje', 'La evaluación se registra desde el 16/02/2027, diez días antes del fin de la pasantía.');

    $this->travelTo(Carbon::parse('2027-02-16 10:00'));
    $datos = ($this->evaluar)($this->tutor)->assertOk()->json('datos');

    // 33 de 35 puntos: 94,3 sobre 100.
    expect($datos['evaluacion'])->toMatchArray(['puntaje' => 94.3, 'resultado' => 'favorable', 'evaluador' => 'Tutora Ana'])
        ->and($datos['editable'])->toBeTrue()
        ->and(array_column($datos['evaluacion']['criterios'], 'valor'))->toBe([5, 5, 4, 5, 4, 5, 5]);
});

it('evalúan el tutor o Talento Humano; el jefe y el auditor la ven', function () {
    $this->travelTo(Carbon::parse('2027-02-20 10:00'));

    ($this->evaluar)($this->jefe)->assertForbidden();
    ($this->evaluar)($this->auditor)->assertForbidden();
    // Talento Humano la pasa del papel: el evaluador sigue siendo el tutor.
    ($this->evaluar)($this->th)->assertOk()->assertJsonPath('datos.evaluacion.evaluador', 'Tutora Ana');

    $this->actingAs($this->jefe, 'sanctum')->getJson("/api/v1/pasantias/{$this->pasantia->id}/evaluacion")
        ->assertOk()->assertJsonPath('datos.editable', false);
});

it('cada criterio va de 1 a 5', function () {
    $this->travelTo(Carbon::parse('2027-02-20 10:00'));

    ($this->evaluar)($this->tutor, ['criterios' => [...$this->evaluacion['criterios'], 'calidad' => 6, 'trato' => null]])
        ->assertStatus(422)
        ->assertJsonValidationErrorFor('criterios.calidad', 'errores')
        ->assertJsonValidationErrorFor('criterios.trato', 'errores');
});

it('el informe final sale en PDF cuando hay evaluación', function () {
    $this->travelTo(Carbon::parse('2027-02-20 10:00'));
    $informe = "/api/v1/pasantias/{$this->pasantia->id}/evaluacion/informe";

    $this->actingAs($this->tutor, 'sanctum')->get($informe, ['Accept' => 'application/json'])->assertNotFound();

    ($this->evaluar)($this->tutor)->assertOk();
    $respuesta = $this->actingAs($this->jefe, 'sanctum')->get($informe)->assertOk();
    expect($respuesta->headers->get('content-type'))->toBe('application/pdf')
        ->and($respuesta->headers->get('content-disposition'))->toContain('informe-final-practica-0801234567.pdf');
});

// ── El cierre ──────────────────────────────────────────────────

it('no se cierra antes del fin, sin evaluación ni con meses sin confirmar', function () {
    $this->travelTo(Carbon::parse('2027-02-20 10:00'));
    expect(($this->revision)()->assertOk()->json('datos.bloqueos'))->toBe([
        'Termina el 26/02/2027: se cierra desde ese día. Si el estudiante se va antes, use «Terminar antes de tiempo».',
        'Falta la evaluación final del tutor.',
        'Falta confirmar la asistencia de diciembre de 2026, enero de 2027 y febrero de 2027.',
    ]);

    $this->actingAs($this->th, 'sanctum')->postJson("/api/v1/pasantias/{$this->pasantia->id}/cerrar")->assertStatus(422);
    expect($this->pasantia->fresh()->estado->value)->toBe('registrada');
});

it('con todo en orden se cierra, y desde ahí no cambia', function () {
    $this->travelTo(Carbon::parse('2027-02-26 16:00'));
    ($this->evaluar)($this->tutor)->assertOk();
    foreach (['2026-12', '2027-01', '2027-02'] as $mes) {
        ($this->confirmar)($mes)->assertOk();
    }

    $revision = ($this->revision)()->json('datos');
    expect($revision)->toMatchArray(['puede_cerrar' => true, 'bloqueos' => [], 'documento' => 'certificado'])
        ->and($revision['avisos'])->toBe(['Falta el formato de evaluación de la institución educativa, escaneado.'])
        ->and($revision['resumen'])->toMatchArray(['dias_programados' => 59, 'dias_asistidos' => 59, 'porcentaje' => 100, 'horas' => 354]);

    $ficha = $this->actingAs($this->th, 'sanctum')->postJson("/api/v1/pasantias/{$this->pasantia->id}/cerrar")->assertOk()->json('datos');
    expect($ficha)->toMatchArray(['estado' => 'finalizada', 'situacion' => 'finalizada', 'fecha_fin_real' => '2027-02-26'])
        ->and($ficha['cerrada_en'])->not->toBeNull();

    ($this->confirmar)('2027-02')->assertStatus(422)->assertJsonPath('mensaje', 'Esta pasantía está finalizada: su asistencia ya no se cambia.');
    ($this->evaluar)($this->tutor)->assertStatus(422);
});

it('con menos del 80 % se cierra igual: se entregará la constancia', function () {
    $this->travelTo(Carbon::parse('2027-03-01 10:00'));
    ($this->evaluar)($this->tutor, ['resultado' => 'no_favorable'])->assertOk();
    // Faltó todo enero sin justificar.
    $enero = collect(Carbon::parse('2027-01-01')->daysUntil('2027-01-31'))
        ->filter(fn (Carbon $d) => $d->isWeekday())->mapWithKeys(fn (Carbon $d) => [$d->toDateString() => ['falta' => 'injustificada']])->all();
    ($this->confirmar)('2026-12')->assertOk();
    ($this->confirmar)('2027-01', $enero)->assertOk();
    ($this->confirmar)('2027-02')->assertOk();

    $revision = ($this->revision)()->json('datos');
    expect($revision['documento'])->toBe('constancia')
        ->and($revision['avisos'][0])->toBe('La asistencia es de 64.4 %: no llega al 80 %. Se entregará la constancia de horas cumplidas, no el certificado de culminación.')
        ->and($revision['puede_cerrar'])->toBeTrue();

    $this->actingAs($this->th, 'sanctum')->postJson("/api/v1/pasantias/{$this->pasantia->id}/cerrar")->assertOk();
});

// ── La terminación antes de tiempo ─────────────────────────────

it('se termina con el día que se fue y su motivo', function () {
    $this->travelTo(Carbon::parse('2027-01-20 10:00'));
    $terminar = fn (string $fecha, string $motivo = 'renuncia') => $this->actingAs($this->th, 'sanctum')
        ->postJson("/api/v1/pasantias/{$this->pasantia->id}/terminar", ['fecha_fin_real' => $fecha, 'motivo' => $motivo, 'detalle' => 'Consiguió trabajo.']);

    $terminar('2027-01-25')->assertStatus(422)->assertJsonPath('errores.fecha_fin_real.0', 'Anote el día que dejó de asistir: no puede ser una fecha futura.');
    $terminar('2026-12-01')->assertStatus(422)->assertJsonPath('errores.fecha_fin_real.0', 'No puede terminar antes de empezar, el 07/12/2026.');

    $ficha = $terminar('2027-01-15')->assertOk()->json('datos');
    expect($ficha)->toMatchArray([
        'estado' => 'terminada', 'fecha_fin_real' => '2027-01-15', 'motivo_terminacion' => 'renuncia',
        'motivo_terminacion_etiqueta' => 'Renuncia del estudiante', 'detalle_terminacion' => 'Consiguió trabajo.',
    ])->and($ficha['advertencias'][0])->toStartWith('Confirme la asistencia hasta el 15/01/2027');

    // Sus meses se confirman hasta ese día: enero, del 1 al 15.
    $this->actingAs($this->tutor, 'sanctum')->getJson("/api/v1/pasantias/{$this->pasantia->id}/asistencia")
        ->assertJsonPath('datos.editable', true);
    ($this->confirmar)('2026-12')->assertOk();
    $resumen = ($this->confirmar)('2027-01')->assertOk()->json('datos.resumen');
    expect($resumen)->toMatchArray(['dias_programados' => 29, 'meses_total' => 2, 'meses_pendientes' => 0]);
});

it('al terminar, el mes ya confirmado pierde los días posteriores', function () {
    $this->travelTo(Carbon::parse('2027-01-04 10:00'));
    ($this->confirmar)('2026-12', ['2026-12-28' => ['falta' => 'injustificada']])->assertOk();

    $this->actingAs($this->th, 'sanctum')->postJson("/api/v1/pasantias/{$this->pasantia->id}/terminar", [
        'fecha_fin_real' => '2026-12-18', 'motivo' => 'abandono', 'detalle' => 'Dejó de venir.',
    ])->assertOk();

    // Del 7 al 18 de diciembre: 10 días, y la falta del 28 ya no es de la pasantía.
    expect(AsistenciaMensualPasantia::sole())
        ->dias_programados->toBe(10)->dias_asistidos->toBe(10)->faltas_injustificadas->toBe(0)
        ->excepciones->toBe([])
        // Su cobertura llega hasta el día que se fue (revisión del #764).
        ->hasta->toDateString()->toBe('2026-12-18');
});

it('no se termina antes de un mes que ya está confirmado', function () {
    $this->travelTo(Carbon::parse('2027-02-05 10:00'));
    ($this->confirmar)('2027-01')->assertOk();

    $this->actingAs($this->th, 'sanctum')->postJson("/api/v1/pasantias/{$this->pasantia->id}/terminar", [
        'fecha_fin_real' => '2026-12-20', 'motivo' => 'otro', 'detalle' => 'Se cambió de institución.',
    ])->assertStatus(422)->assertJsonPath('errores.fecha_fin_real.0', 'Ya está confirmada la asistencia de enero de 2027, posterior a esa fecha.');
});

it('cerrar y terminar son de Talento Humano', function () {
    $this->travelTo(Carbon::parse('2027-01-20 10:00'));
    $datos = ['fecha_fin_real' => '2027-01-15', 'motivo' => 'renuncia', 'detalle' => 'Consiguió trabajo.'];

    foreach ([$this->tutor, $this->jefe, $this->auditor] as $quien) {
        $this->actingAs($quien, 'sanctum')->getJson("/api/v1/pasantias/{$this->pasantia->id}/cierre")->assertForbidden();
        $this->actingAs($quien, 'sanctum')->postJson("/api/v1/pasantias/{$this->pasantia->id}/terminar", $datos)->assertForbidden();
    }
});

it('«Mis pasantes» marca la evaluación pendiente desde diez días antes', function () {
    $this->travelTo(Carbon::parse('2027-02-15 10:00'));
    $this->actingAs($this->tutor, 'sanctum')->getJson('/api/v1/autoservicio/mis-pasantes')->assertJsonPath('datos.0.evaluacion_pendiente', false);

    $this->travelTo(Carbon::parse('2027-02-16 10:00'));
    $this->getJson('/api/v1/autoservicio/mis-pasantes')->assertJsonPath('datos.0.evaluacion_pendiente', true);

    ($this->evaluar)($this->tutor)->assertOk();
    $this->getJson('/api/v1/autoservicio/mis-pasantes')->assertJsonPath('datos.0.evaluacion_pendiente', false);
});

// ── Revisión del #768 (2026-12-07) ─────────────────────────────

it('el informe final dice qué meses faltan por confirmar', function () {
    // Se imprime desde que hay evaluación, y sus cifras son las de los meses confirmados.
    $this->travelTo(Carbon::parse('2027-02-20 10:00'));
    ($this->confirmar)('2026-12')->assertOk();
    ($this->evaluar)($this->tutor)->assertOk();
    $informe = "/api/v1/pasantias/{$this->pasantia->id}/evaluacion/informe";

    $vista = null;
    View::composer('pdf.pasantias.informe-final', function ($v) use (&$vista) {
        $vista = $v->getData();
    });

    $this->actingAs($this->jefe, 'sanctum')->get($informe)->assertOk();
    expect($vista['pendientes'])->toBe('enero de 2027 y febrero de 2027')
        ->and(view('pdf.pasantias.informe-final', $vista)->render())
        ->toContain('Falta confirmar la asistencia de enero de 2027 y febrero de 2027: estas cifras no la incluyen.');

    // Con todo confirmado, el papel ya no dice nada.
    $this->travelTo(Carbon::parse('2027-02-26 16:00'));
    ($this->confirmar)('2027-01')->assertOk();
    ($this->confirmar)('2027-02')->assertOk();
    $this->actingAs($this->jefe, 'sanctum')->get($informe)->assertOk();
    expect($vista['pendientes'])->toBeNull()
        ->and(view('pdf.pasantias.informe-final', $vista)->render())->not->toContain('Falta confirmar');
});

it('los cargos del tutor y del jefe se escriben según su género', function () {
    // El catálogo trae «Director/a»: salía tal cual en un papel firmado por
    // personas concretas (revisión de los PDF, M3; 2026-12-08).
    $jefe = Servidor::findOrFail($this->jefe->servidor_id);
    $jefe->update(['genero' => 'femenino']);
    $jefe->puesto->cargo->update(['nombre' => 'Director/a de Planificación']);
    $tutor = Servidor::findOrFail($this->tutor->servidor_id);
    $tutor->update(['genero' => 'masculino']);
    $tutor->puesto->cargo->update(['nombre' => 'Técnico/a de Planificación']);

    $this->travelTo(Carbon::parse('2027-02-20 10:00'));
    ($this->evaluar)($this->tutor)->assertOk();

    $vista = null;
    View::composer('pdf.pasantias.informe-final', function ($v) use (&$vista) {
        $vista = $v->getData();
    });
    $this->actingAs($this->jefe, 'sanctum')->get("/api/v1/pasantias/{$this->pasantia->id}/evaluacion/informe")->assertOk();

    expect(view('pdf.pasantias.informe-final', $vista)->render())
        ->toContain('Directora de Planificación')
        ->toContain('Técnico de Planificación')
        ->not->toContain('/a de Planificación');
});

it('la salida del IESS se anota también con la pasantía cerrada', function () {
    $this->travelTo(Carbon::parse('2027-03-03 10:00'));
    // Una pasantía del Ministerio, ya cerrada, sin el aviso de salida.
    $this->pasantia->update([
        'modalidad' => 'pasantia', 'iess_entrada' => '2026-12-07', 'estado' => 'finalizada',
        'fecha_fin_real' => '2027-02-26', 'cerrada_por' => $this->th->id, 'cerrada_en' => now(),
    ]);
    $ficha = "/api/v1/pasantias/{$this->pasantia->id}";
    $anotar = fn (User $quien, string $fecha) => $this->actingAs($quien, 'sanctum')
        ->patchJson("{$ficha}/iess-salida", ['iess_salida' => $fecha]);

    $this->actingAs($this->th, 'sanctum')->getJson($ficha)
        ->assertJsonPath('datos.advertencias', ['Falta la fecha del aviso de salida del IESS: anótela en «En el GADPE».']);

    $anotar($this->tutor, '2027-02-27')->assertForbidden();
    $anotar($this->th, '2026-12-01')->assertStatus(422)
        ->assertJsonPath('errores.iess_salida.0', 'No puede ser anterior al aviso de entrada, del 07/12/2026.');

    $anotar($this->th, '2027-02-27')->assertOk()
        ->assertJsonPath('datos.iess_salida', '2027-02-27')
        ->assertJsonPath('datos.estado', 'finalizada')
        ->assertJsonPath('datos.advertencias', []);
    expect(Activity::where('description', 'Salida del IESS anotada')->sole()->properties->all())
        ->toBe(['anterior' => null, 'nueva' => '2027-02-27']);
});

it('una práctica no pagada no tiene salida del IESS', function () {
    $this->actingAs($this->th, 'sanctum')
        ->patchJson("/api/v1/pasantias/{$this->pasantia->id}/iess-salida", ['iess_salida' => '2027-02-27'])
        ->assertStatus(422)
        ->assertJsonPath('mensaje', 'Solo la pasantía del Ministerio del Trabajo se afilia al IESS.');
});

it('«Mis pasantes» sigue mostrando la terminada mientras le falte algún mes', function () {
    $this->travelTo(Carbon::parse('2027-01-20 10:00'));
    ($this->confirmar)('2026-12')->assertOk();
    $this->actingAs($this->th, 'sanctum')->postJson("/api/v1/pasantias/{$this->pasantia->id}/terminar", [
        'fecha_fin_real' => '2027-01-15', 'motivo' => 'renuncia', 'detalle' => 'Consiguió trabajo.',
    ])->assertOk()->assertJsonPath('datos.advertencias', [
        'Confirme la asistencia hasta el 15/01/2027: la constancia de horas sale de ella. Falta confirmar enero de 2027.',
    ]);

    $this->actingAs($this->tutor, 'sanctum')->getJson('/api/v1/autoservicio/mis-pasantes')
        ->assertJsonCount(1, 'datos')->assertJsonPath('datos.0.situacion', 'terminada');
    $this->getJson('/api/v1/auth/perfil')->assertJsonPath('datos.servidor.tutorias', 1);

    // Confirmado el último mes, ya no tiene nada que hacer con ella.
    ($this->confirmar)('2027-01')->assertOk();
    $this->getJson('/api/v1/autoservicio/mis-pasantes')->assertJsonCount(0, 'datos');
    $this->getJson('/api/v1/auth/perfil')->assertJsonPath('datos.servidor.tutorias', 0);
    $this->actingAs($this->th, 'sanctum')->getJson("/api/v1/pasantias/{$this->pasantia->id}")
        ->assertJsonPath('datos.advertencias', []);
});

it('terminada por incumplimiento, no se pide su asistencia ni la ve el tutor', function () {
    // Con incumplimiento no hay constancia (D7): nada sale de esos meses.
    $this->travelTo(Carbon::parse('2027-01-20 10:00'));
    $this->actingAs($this->th, 'sanctum')->postJson("/api/v1/pasantias/{$this->pasantia->id}/terminar", [
        'fecha_fin_real' => '2027-01-15', 'motivo' => 'incumplimiento', 'detalle' => 'Faltas reiteradas sin justificar.',
    ])->assertOk()->assertJsonPath('datos.advertencias', []);

    $this->actingAs($this->tutor, 'sanctum')->getJson('/api/v1/autoservicio/mis-pasantes')->assertJsonCount(0, 'datos');
    $this->getJson('/api/v1/auth/perfil')->assertJsonPath('datos.servidor.tutorias', 0);
});
