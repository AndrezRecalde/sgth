<?php

namespace Tests\Feature\Pasantias;

use App\Enums\RegimenLaboral;
use App\Models\Asistencia\FeriadoInstitucional;
use App\Models\Expediente\ContratoServidor;
use App\Models\Expediente\Servidor;
use App\Models\Pasantias\EmisionCertificadoPasantia;
use App\Models\Pasantias\InstitucionEducativa;
use App\Models\Pasantias\Pasante;
use App\Models\Pasantias\Pasantia;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
| Pasantías, PR 5 (docs/diseno-pasantias.md, 6.7): el certificado de
| culminación (con el 80 % de asistencia) o la constancia de horas (con menos,
| o si terminó antes de tiempo, salvo por incumplimiento), firmados por quien
| dirige Talento Humano y verificables por su código sin sesión.
|
| La práctica es la del PR 4: del lunes 7 de diciembre de 2026 al viernes 26
| de febrero de 2027, de lunes a viernes de 8:00 a 14:00, con el 25 de
| diciembre feriado: 59 días y 354 horas.
*/
beforeEach(function () {
    foreach (['admin-uath', 'asistente-uath', 'auditor', 'servidor'] as $rol) {
        Role::firstOrCreate(['name' => $rol, 'guard_name' => 'sanctum']);
    }
    (require database_path('migrations/2027_01_08_000000_crear_permisos_de_pasantias.php'))->up();
    Storage::fake('local');
    FeriadoInstitucional::create(['mes' => 12, 'dia' => 25, 'descripcion' => 'Navidad', 'es_nacional' => true, 'es_movil' => false]);

    $cedula = 1700000300;
    $persona = function (string $nombre, string $apellido, $unidad, $puesto) use (&$cedula) {
        $servidor = Servidor::create([
            'cedula' => (string) (++$cedula), 'nombre' => $nombre, 'apellido' => $apellido, 'regimen_laboral' => RegimenLaboral::LOSEP,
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

    // Quien dirige Talento Humano firma (D8).
    $talentoHumano = unidadDePrueba(['nombre' => 'Dirección de Talento Humano', 'es_unidad_talento_humano' => true]);
    $this->directora = $persona('Rosa', 'Valencia', $talentoHumano, puestoJefeDePrueba($talentoHumano, 'Director de Talento Humano'));

    $unidad = unidadDePrueba(['nombre' => 'Dirección de Planificación']);
    $this->tutor = $persona('Ana', 'Tutora', $unidad, puestoDePrueba($unidad));
    $this->th = User::factory()->create();
    $this->th->assignRole('asistente-uath');
    $this->auditor = User::factory()->create();
    $this->auditor->assignRole('auditor');

    $institucion = InstitucionEducativa::create(['nombre' => 'Universidad Técnica de Prueba', 'siglas' => 'UTP', 'tipo' => 'universidad']);
    $this->pasante = Pasante::create([
        'tipo_documento' => 'cedula', 'numero_documento' => '0801234567', 'nombres' => 'María José',
        'apellidos' => 'Quiñónez Cortez', 'genero' => 'femenino', 'fecha_nacimiento' => '2003-05-20', 'tiene_discapacidad' => false,
    ]);
    $this->pasantia = Pasantia::create([
        'pasante_id' => $this->pasante->id, 'modalidad' => 'practica_laboral', 'institucion_educativa_id' => $institucion->id,
        'oficio_institucion_numero' => 'UTP-450', 'oficio_institucion_fecha' => '2026-11-25',
        'oficio_institucion_firmante' => 'Carlos Mina', 'oficio_institucion_cargo' => 'Decano',
        'carrera' => 'Ingeniería en Sistemas', 'nivel' => 'Octavo semestre', 'unidad_administrativa_id' => $unidad->id,
        'tutor_servidor_id' => $this->tutor->servidor_id,
        'fecha_inicio' => '2026-12-07', 'fecha_fin_prevista' => '2027-02-26',
        'dias_jornada' => [1, 2, 3, 4, 5], 'hora_entrada' => '08:00', 'hora_salida' => '14:00',
        'horas_requeridas' => 240, 'actividades_planificadas' => 'Levantamiento de procesos.', 'estado' => 'registrada',
    ]);

    $url = "/api/v1/pasantias/{$this->pasantia->id}";
    $this->confirmar = fn (string $mes, array $excepciones = []) => $this->actingAs($this->tutor, 'sanctum')
        ->post("{$url}/asistencia/{$mes}", [
            'excepciones' => json_encode((object) $excepciones),
            'archivo'     => UploadedFile::fake()->create("hoja-{$mes}.pdf", 100, 'application/pdf'),
        ], ['Accept' => 'application/json']);
    // Evaluada, con los tres meses confirmados y cerrada el último día.
    $this->cerrar = function (array $enero = []) use ($url) {
        $this->travelTo(Carbon::parse('2027-02-26 16:00'));
        $this->actingAs($this->tutor, 'sanctum')->putJson("{$url}/evaluacion", [
            'criterios' => ['puntualidad' => 5, 'responsabilidad' => 5, 'conocimientos' => 4, 'calidad' => 5,
                'iniciativa' => 4, 'equipo' => 5, 'trato' => 5],
            'resultado' => 'favorable', 'fortalezas' => 'Ordenada y puntual.',
        ])->assertOk();
        ($this->confirmar)('2026-12')->assertOk();
        ($this->confirmar)('2027-01', $enero)->assertOk();
        ($this->confirmar)('2027-02')->assertOk();
        $this->actingAs($this->th, 'sanctum')->postJson("{$url}/cerrar")->assertOk();
    };
    $this->terminar = fn (string $fecha, string $motivo) => $this->actingAs($this->th, 'sanctum')
        ->postJson("{$url}/terminar", ['fecha_fin_real' => $fecha, 'motivo' => $motivo, 'detalle' => 'Se fue antes de tiempo.'])
        ->assertOk();
    $this->certificado = fn (?User $quien = null) => $this->actingAs($quien ?? $this->th, 'sanctum')->getJson("{$url}/certificado");
    $this->emitir = fn (string $actividades = 'Levantó los procesos de la unidad y apoyó el plan operativo.', ?User $quien = null) => $this
        ->actingAs($quien ?? $this->th, 'sanctum')->postJson("{$url}/certificado", ['actividades' => $actividades]);
    $this->verificar = fn (string $codigo) => $this->getJson("/api/v1/certificados/verificar/{$codigo}");
});

it('con el 80 % se emite el certificado, firmado por Talento Humano y con los datos sellados', function () {
    ($this->cerrar)();

    $datos = ($this->certificado)()->assertOk()->json('datos');
    expect($datos)->toMatchArray([
        'tipo'                  => 'certificado',
        'titulo'                => 'Certificado de culminación',
        'motivo'                => 'Cumplió la pasantía con el 100 % de asistencia.',
        'actividades_sugeridas' => 'Levantamiento de procesos.',
        'firmante'              => ['nombre' => 'Valencia Rosa', 'cargo' => 'Director de Talento Humano', 'motivo' => null],
        'emisiones'             => [],
    ]);

    $emision = ($this->emitir)()->assertOk()->json('datos.emision');
    expect($emision['codigo'])->toMatch('/^PP-[A-Z0-9]{4}-[A-Z0-9]{4}-[A-Z0-9]{4}$/')
        ->and($emision)->toMatchArray(['tipo' => 'certificado', 'firmante_nombre' => 'Valencia Rosa', 'horas' => 354.0])
        ->and(EmisionCertificadoPasantia::find($emision['id'])->datos)->toMatchArray([
            'nombre_completo'  => 'Quiñónez Cortez María José',
            'numero_documento' => '0801234567',
            'desde'            => '2026-12-07',
            'hasta'            => '2027-02-26',
            'horas'            => 354,
            'actividades'      => 'Levantó los procesos de la unidad y apoyó el plan operativo.',
        ]);

    $pdf = $this->actingAs($this->th, 'sanctum')->get("/api/v1/pasantias/{$this->pasantia->id}/certificado/{$emision['id']}")->assertOk();
    expect($pdf->headers->get('content-type'))->toBe('application/pdf')
        ->and($pdf->headers->get('content-disposition'))->toContain("certificado-culminacion_0801234567_{$emision['codigo']}.pdf");
});

it('con menos del 80 % se emite la constancia de horas', function () {
    // Faltó todo enero sin justificar: 64,4 %.
    $enero = collect(Carbon::parse('2027-01-01')->daysUntil('2027-01-31'))
        ->filter(fn (Carbon $d) => $d->isWeekday())->mapWithKeys(fn (Carbon $d) => [$d->toDateString() => ['falta' => 'injustificada']])->all();
    ($this->cerrar)($enero);

    expect(($this->certificado)()->json('datos'))->toMatchArray([
        'tipo'   => 'constancia',
        'motivo' => 'La asistencia fue del 64.4 %: no llega al 80 %, así que se entrega la constancia de horas y no el certificado.',
    ]);

    $emision = ($this->emitir)()->assertOk()->assertJsonPath('mensaje', fn (string $m) => str_starts_with($m, 'Constancia de horas cumplidas emitida con el código PP-'))
        ->json('datos.emision');
    expect($emision['tipo'])->toBe('constancia')
        ->and($emision['horas'])->toEqual(228);

    $pdf = $this->actingAs($this->th, 'sanctum')->get("/api/v1/pasantias/{$this->pasantia->id}/certificado/{$emision['id']}")->assertOk();
    expect($pdf->headers->get('content-disposition'))->toContain('constancia-horas_0801234567_');
});

it('la terminada antes de tiempo recibe la constancia cuando confirma sus meses', function () {
    $this->travelTo(Carbon::parse('2027-01-20 10:00'));
    ($this->confirmar)('2026-12')->assertOk();
    ($this->terminar)('2027-01-15', 'renuncia');

    expect(($this->certificado)()->json('datos'))->toMatchArray(['tipo' => null, 'motivo' => 'Falta confirmar la asistencia de enero de 2027.']);
    ($this->emitir)()->assertStatus(422)->assertJsonPath('mensaje', 'Falta confirmar la asistencia de enero de 2027.');

    ($this->confirmar)('2027-01')->assertOk();
    expect(($this->certificado)()->json('datos'))->toMatchArray([
        'tipo'   => 'constancia',
        'motivo' => 'Terminó antes de tiempo: se entrega la constancia de las horas que cumplió.',
    ]);

    $emision = ($this->emitir)()->assertOk()->json('datos.emision');
    expect(EmisionCertificadoPasantia::find($emision['id'])->datos['hasta'])->toBe('2027-01-15');
});

it('no se emite nada si terminó por incumplimiento, ni mientras sigue registrada', function () {
    $this->travelTo(Carbon::parse('2027-01-20 10:00'));
    expect(($this->certificado)()->json('datos'))->toMatchArray([
        'tipo'   => null,
        'motivo' => 'Se emite cuando la pasantía se cierra o se termina antes de tiempo.',
    ]);
    ($this->emitir)()->assertStatus(422);

    ($this->confirmar)('2026-12')->assertOk();
    ($this->terminar)('2027-01-15', 'incumplimiento');
    ($this->confirmar)('2027-01')->assertOk();

    expect(($this->certificado)()->json('datos.motivo'))->toBe('Terminó por incumplimiento: no se entrega la constancia de horas.');
    ($this->emitir)()->assertStatus(422)->assertJsonPath('mensaje', 'Terminó por incumplimiento: no se entrega la constancia de horas.');
    expect(EmisionCertificadoPasantia::count())->toBe(0);
});

it('la verificación pública lo reconoce sin enseñar la evaluación, y no vence', function () {
    ($this->cerrar)();
    $codigo = ($this->emitir)()->assertOk()->json('datos.emision.codigo');

    // Corregir después al estudiante no cambia lo que el papel dice.
    $this->pasante->update(['nombres' => 'María Josefa']);
    $this->travelTo(Carbon::parse('2029-06-01 10:00'));
    app('auth')->forgetGuards();

    $datos = ($this->verificar)($codigo)->assertOk()->json('datos');
    expect($datos)->toMatchArray([
        'tipo'            => 'pasantia',
        'codigo'          => $codigo,
        'documento'       => 'Certificado de culminación',
        'nombre_completo' => 'Quiñónez Cortez María José',
        'cedula'          => '••••••4567',
        'modalidad'       => 'Práctica preprofesional laboral',
        'unidad'          => 'Dirección de Planificación',
        'desde'           => '2026-12-07',
        'hasta'           => '2027-02-26',
        'horas'           => 354.0,
        'firmante'        => 'Valencia Rosa',
    ])->and($datos)->not->toHaveKeys(['puntaje', 'resultado', 'criterios', 'evaluacion', 'actividades', 'vence_en']);

    ($this->verificar)('PP-AAAA-BBBB-CCCC')->assertNotFound();
});

it('se vuelve a emitir con otro código y el anterior sigue verificando', function () {
    ($this->cerrar)();
    $primero = ($this->emitir)()->assertOk()->json('datos.emision.codigo');
    $this->travel(1)->minutes();
    $segundo = ($this->emitir)('Levantó los procesos y elaboró el manual de la unidad.')->assertOk()->json('datos.emision.codigo');

    $datos = ($this->certificado)()->json('datos');
    expect($primero)->not->toBe($segundo)
        ->and(array_column($datos['emisiones'], 'codigo'))->toBe([$segundo, $primero])
        ->and($datos['actividades_sugeridas'])->toBe('Levantó los procesos y elaboró el manual de la unidad.');

    app('auth')->forgetGuards();
    ($this->verificar)($primero)->assertOk();
    ($this->verificar)($segundo)->assertOk();
});

it('lo emite Talento Humano; el auditor lo ve y lo descarga; el tutor no', function () {
    ($this->cerrar)();
    ($this->emitir)(quien: $this->auditor)->assertForbidden();
    ($this->certificado)($this->tutor)->assertForbidden();

    $id = ($this->emitir)()->assertOk()->json('datos.emision.id');
    ($this->certificado)($this->auditor)->assertOk()->assertJsonCount(1, 'datos.emisiones');
    $this->actingAs($this->auditor, 'sanctum')->get("/api/v1/pasantias/{$this->pasantia->id}/certificado/{$id}")->assertOk();

    // La emisión de una pasantía no se descarga por la dirección de otra.
    $otra = $this->pasantia->replicate()->fill(['fecha_inicio' => '2027-04-05', 'fecha_fin_prevista' => '2027-06-25', 'estado' => 'registrada',
        'fecha_fin_real' => null, 'cerrada_por' => null, 'cerrada_en' => null]);
    $otra->save();
    $this->actingAs($this->th, 'sanctum')->getJson("/api/v1/pasantias/{$otra->id}/certificado/{$id}")->assertNotFound();
});

it('las actividades se escriben antes de emitir', function () {
    ($this->cerrar)();

    ($this->emitir)('')->assertStatus(422)->assertJsonValidationErrorFor('actividades', 'errores');
    ($this->emitir)(str_repeat('a', 3001))->assertStatus(422)->assertJsonValidationErrorFor('actividades', 'errores');
});

/*
| Revisión del #769 (2026-12-07): sin nadie al frente de Talento Humano no se
| emite; el pasaporte se nombra como pasaporte también en la verificación; y
| el horario impreso, con días sueltos o de fin de semana.
*/

it('sin nadie al frente de Talento Humano no se emite, y se dice por qué', function () {
    ($this->cerrar)();

    // La directora deja el puesto y nadie lo subroga: la jefatura queda vacante.
    ContratoServidor::where('servidor_id', $this->directora->servidor_id)->update(['estado' => 'terminado']);

    $datos = ($this->certificado)()->assertOk()->json('datos');
    expect($datos['tipo'])->toBe('certificado')
        ->and($datos['firmante'])->toBe([
            'nombre' => null,
            'cargo'  => 'Director de Talento Humano',
            'motivo' => 'La unidad no tiene un puesto de jefatura ocupado.',
        ]);

    ($this->emitir)()->assertStatus(422)->assertJsonPath(
        'mensaje',
        'Hoy no hay quien firme por Talento Humano: La unidad no tiene un puesto de jefatura ocupado. '
            .'Registre en el organigrama a quien dirige la unidad o a quien la subroga.',
    );
    expect(EmisionCertificadoPasantia::count())->toBe(0);
});

it('con pasaporte, el papel y la verificación lo nombran como pasaporte', function () {
    $this->pasante->update(['tipo_documento' => 'pasaporte', 'numero_documento' => 'AB123456']);
    ($this->cerrar)();

    // El HTML con los mismos datos que recibe el PDF: se capturan al generarlo.
    $vista = null;
    \Illuminate\Support\Facades\View::composer('pdf.pasantias.certificado', function ($v) use (&$vista) {
        $vista = $v->getData();
    });

    $emision = ($this->emitir)()->assertOk()->json('datos.emision');
    $this->actingAs($this->th, 'sanctum')->get("/api/v1/pasantias/{$this->pasantia->id}/certificado/{$emision['id']}")->assertOk();

    expect(view('pdf.pasantias.certificado', $vista)->render())->toContain('con pasaporte N.º&nbsp;AB123456');

    app('auth')->forgetGuards();
    expect(($this->verificar)($emision['codigo'])->assertOk()->json('datos'))->toMatchArray([
        'tipo_documento' => 'pasaporte',
        'cedula'         => '••••3456',
    ]);
});

it('con cédula, la verificación dice cédula', function () {
    ($this->cerrar)();
    $codigo = ($this->emitir)()->assertOk()->json('datos.emision.codigo');

    app('auth')->forgetGuards();
    expect(($this->verificar)($codigo)->json('datos.tipo_documento'))->toBe('cedula');
});

/*
| Quién certifica (revisión de los PDF, 2026-12-08). El membrete y el cuerpo
| decían «Dirección de Talento Humano» escrito a mano: ahora son la unidad
| marcada en Estructura, con el nombre que tenía al emitir.
*/

/** El HTML del certificado con lo que le pasa el servicio al descargarlo. */
function htmlDelCertificadoDescargado(Pasantia $pasantia, int $emisionId, User $quien): string
{
    $vista = null;
    \Illuminate\Support\Facades\View::composer('pdf.pasantias.certificado', function ($v) use (&$vista) {
        $vista = $v->getData();
    });

    test()->actingAs($quien, 'sanctum')->get("/api/v1/pasantias/{$pasantia->id}/certificado/{$emisionId}")->assertOk();

    return view('pdf.pasantias.certificado', $vista)->render();
}

function renombrarTalentoHumanoDelCertificado(string $nombre): void
{
    \App\Models\Estructura\UnidadAdministrativa::where('es_unidad_talento_humano', true)->firstOrFail()->update(['nombre' => $nombre]);
}

it('certifica la unidad de Talento Humano de Estructura, con el nombre que tenía al emitir', function () {
    renombrarTalentoHumanoDelCertificado('Gestión de Talento Humano y Riesgos Laborales');
    ($this->cerrar)();
    $emision = ($this->emitir)()->assertOk()->json('datos.emision');

    expect(EmisionCertificadoPasantia::find($emision['id'])->datos['dependencia'])
        ->toBe('Gestión de Talento Humano y Riesgos Laborales');

    // Si después la unidad cambia de nombre, el papel ya emitido no cambia.
    renombrarTalentoHumanoDelCertificado('Dirección de Gestión del Talento');

    expect(htmlDelCertificadoDescargado($this->pasantia, $emision['id'], $this->th))
        ->toMatch('/<td class="institucion">\s*<strong>[^<]*<\/strong>\s*Gestión de Talento Humano y Riesgos Laborales\s*<\/td>/u')
        ->toContain('La Gestión de Talento Humano y Riesgos Laborales certifica que')
        ->not->toContain('Dirección de Gestión del Talento')
        ->not->toContain('Dirección de Talento Humano');
});

it('una emisión de antes de guardar la unidad toma el nombre de hoy', function () {
    ($this->cerrar)();
    $id = ($this->emitir)()->assertOk()->json('datos.emision.id');
    $emision = EmisionCertificadoPasantia::findOrFail($id);
    $emision->update(['datos' => collect($emision->datos)->except('dependencia')->all()]);
    renombrarTalentoHumanoDelCertificado('Gestión de Talento Humano');

    expect(htmlDelCertificadoDescargado($this->pasantia, $id, $this->th))
        ->toContain('La Gestión de Talento Humano certifica que');
});

it('con un nombre que no empieza por una unidad, certifica sin artículo', function () {
    renombrarTalentoHumanoDelCertificado('Talento Humano');
    ($this->cerrar)();
    $id = ($this->emitir)()->assertOk()->json('datos.emision.id');

    // El párrafo empieza por el nombre: «La Talento Humano» sería un error, y
    // el texto viejo («La Dirección de Talento Humano») no lo dejaría ver.
    expect(htmlDelCertificadoDescargado($this->pasantia, $id, $this->th))
        ->toMatch('/<p class="parrafo cuerpo">\s*Talento Humano certifica que/u')
        ->not->toContain('La Talento Humano');
});

it('el cargo de quien firma se sella según su género', function (?string $genero, string $esperado) {
    // El catálogo trae «Director/a»: salía tal cual en un papel firmado por
    // una persona concreta (revisión de los PDF, M3; 2026-12-08).
    $directora = Servidor::findOrFail($this->directora->servidor_id);
    $directora->update(['genero' => $genero]);
    $directora->puesto->cargo->update(['nombre' => 'Director/a de Talento Humano']);
    ($this->cerrar)();

    expect(($this->certificado)()->json('datos.firmante.cargo'))->toBe($esperado);

    $emision = ($this->emitir)()->assertOk()->json('datos.emision');

    expect(EmisionCertificadoPasantia::find($emision['id'])->firmante_cargo)->toBe($esperado)
        ->and(htmlDelCertificadoDescargado($this->pasantia, $emision['id'], $this->th))->toContain($esperado);
})->with([
    'una directora'     => ['femenino', 'Directora de Talento Humano'],
    'un director'       => ['masculino', 'Director de Talento Humano'],
    'sin género'        => [null, 'Director/a de Talento Humano'],
]);

it('el horario impreso nombra los días como corresponde', function (array $dias, string $esperado) {
    expect(\App\Services\Pasantias\CertificadoPasantiaService::horario([
        'dias_jornada' => $dias, 'hora_entrada' => '08:00', 'hora_salida' => '12:00',
    ]))->toBe($esperado);
})->with([
    'de lunes a viernes'   => [[1, 2, 3, 4, 5], 'De lunes a viernes, de 08:00 a 12:00'],
    'desordenados'         => [[5, 3, 4], 'De miércoles a viernes, de 08:00 a 12:00'],
    'dos días sueltos'     => [[1, 3], 'Los lunes y miércoles, de 08:00 a 12:00'],
    'el fin de semana'     => [[6, 7], 'Los sábados y domingos, de 08:00 a 12:00'],
    'saltados'             => [[1, 3, 5], 'Los lunes, miércoles y viernes, de 08:00 a 12:00'],
    'sin días'             => [[], ''],
]);
