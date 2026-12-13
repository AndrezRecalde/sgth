<?php

namespace Tests\Feature\Pasantias;

use App\Enums\RegimenLaboral;
use App\Models\Expediente\ContratoServidor;
use App\Models\Expediente\Servidor;
use App\Models\Pasantias\ConvenioInstitucionEducativa;
use App\Models\Pasantias\InstitucionEducativa;
use App\Models\Pasantias\Pasante;
use App\Models\Pasantias\Pasantia;
use App\Models\User;
use App\Services\Pasantias\ConvenioOficioPasantia;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
| Pasantías: el convenio individual y el oficio de aceptación
| (docs/diseno-pasantias.md, 6.9; anexos A y B, que la Procuraduría Síndica
| aprobó sin cambios el 10-12-2026). Los genera Talento Humano con los datos de
| la pasantía: el convenio en PDF, para firmarlo en papel; el oficio como texto
| para Quipux y como borrador en PDF (DU6).
*/
beforeEach(function () {
    foreach (['admin-uath', 'asistente-uath', 'auditor', 'servidor'] as $rol) {
        Role::firstOrCreate(['name' => $rol, 'guard_name' => 'sanctum']);
    }
    (require database_path('migrations/2027_01_08_000000_crear_permisos_de_pasantias.php'))->up();

    $cedula = 1700000500;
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

    $talentoHumano = unidadDePrueba(['nombre' => 'Dirección de Talento Humano', 'es_unidad_talento_humano' => true]);
    $persona('Rosa', 'Valencia', $talentoHumano, puestoJefeDePrueba($talentoHumano, 'Director de Talento Humano'));

    $unidad = unidadDePrueba(['nombre' => 'Dirección de Planificación']);
    $this->tutor = $persona('Ana', 'Tutora', $unidad, puestoDePrueba($unidad, 'Analista de Planificación'));
    $this->th = $persona('Luis', 'Analista', $talentoHumano, puestoDePrueba($talentoHumano));
    $this->th->assignRole('asistente-uath');
    $this->auditor = User::factory()->create();
    $this->auditor->assignRole('auditor');

    $this->institucion = InstitucionEducativa::create(['nombre' => 'Universidad Técnica de Prueba', 'siglas' => 'UTP', 'tipo' => 'universidad']);
    $pasante = Pasante::create([
        'tipo_documento' => 'cedula', 'numero_documento' => '0801234567', 'nombres' => 'María José',
        'apellidos' => 'Quiñónez Cortez', 'genero' => 'femenino', 'fecha_nacimiento' => '2003-05-20', 'tiene_discapacidad' => false,
    ]);
    $this->pasantia = Pasantia::create([
        'pasante_id' => $pasante->id, 'modalidad' => 'practica_laboral', 'institucion_educativa_id' => $this->institucion->id,
        'oficio_institucion_numero' => 'UTP-450', 'oficio_institucion_fecha' => '2026-11-25',
        'oficio_institucion_firmante' => 'Carlos Mina', 'oficio_institucion_cargo' => 'Decano',
        'carrera' => 'Ingeniería en Sistemas', 'nivel' => 'octavo semestre', 'unidad_administrativa_id' => $unidad->id,
        'tutor_servidor_id' => $this->tutor->servidor_id,
        'fecha_inicio' => '2026-12-07', 'fecha_fin_prevista' => '2027-02-26',
        'dias_jornada' => [1, 2, 3, 4, 5], 'hora_entrada' => '08:00', 'hora_salida' => '14:00',
        'horas_requeridas' => 240, 'actividades_planificadas' => "1. Levantamiento de procesos.\n\n- Apoyo en el archivo.",
        'estado' => 'registrada',
    ]);

    $this->url = "/api/v1/pasantias/{$this->pasantia->id}";
    $this->convenio = fn (?Pasantia $p = null) => app(ConvenioOficioPasantia::class)
        ->convenio(($p ?? $this->pasantia)->fresh(), Carbon::parse('2026-12-01'));
    // El texto de una cláusula, por su número ordinal.
    $this->clausula = fn (array $convenio, string $inicio) => collect($convenio['clausulas'])
        ->first(fn (array $c) => str_starts_with($c['titulo'], $inicio));
});

it('el oficio de una práctica: el texto para Quipux, sin reconocimiento económico', function () {
    $datos = $this->actingAs($this->th, 'sanctum')->getJson("{$this->url}/convenio-y-oficio")->assertOk()->json('datos');
    $oficio = $datos['oficio'];

    expect($oficio['asunto'])->toBe('Aceptación de las prácticas preprofesionales de Quiñónez Cortez María José')
        ->and($oficio['destinatario'])->toBe(['nombre' => 'Carlos Mina', 'cargo' => 'Decano', 'institucion' => 'Universidad Técnica de Prueba'])
        ->and($oficio['numero_quipux'])->toBeNull()
        ->and($oficio['faltan'])->toBe([])
        ->and($oficio['texto'])->toBe(implode("\n\n", [
            'De mi consideración:',
            'En atención al oficio Nro. UTP-450 del 25 de noviembre de 2026, comunico a usted que el Gobierno Autónomo '
            .'Descentralizado Provincial de Esmeraldas acepta a Quiñónez Cortez María José, con cédula de ciudadanía Nro. '
            .'0801234567, estudiante de octavo semestre de la carrera de Ingeniería en Sistemas, para que realice sus '
            .'prácticas preprofesionales en la unidad Dirección de Planificación, en las siguientes condiciones:',
            "- Período: del 7 de diciembre de 2026 al 26 de febrero de 2027, para cumplir 240 horas.\n"
            ."- Horario: de lunes a viernes, de 08:00 a 14:00.\n"
            .'- Tutor institucional: Tutora Ana, Analista de Planificación.',
            'El primer día, el o la estudiante deberá presentarse en la Dirección de Talento Humano con la hoja de control '
            .'de asistencia y el formato de evaluación de su institución. Al terminar, la Dirección de Talento Humano '
            .'emitirá el certificado de culminación, siempre que cumpla al menos el ochenta por ciento de asistencia y '
            .'cuente con la evaluación de su tutor institucional.',
            'Con sentimientos de distinguida consideración.',
        ]))
        // Lo que le falta al convenio: el oficio todavía no se numera en Quipux.
        ->and($datos['convenio']['faltan'])->toBe([
            'El número de Quipux del oficio de aceptación: anótelo al corregir la práctica.',
            'El nombre del tutor académico: corríjalo en la práctica.',
        ]);

    $pdf = $this->actingAs($this->th, 'sanctum')->get("{$this->url}/oficio-aceptacion")->assertOk();
    expect($pdf->headers->get('content-type'))->toBe('application/pdf')
        ->and($pdf->headers->get('content-disposition'))->toContain('borrador-oficio-aceptacion_0801234567.pdf');
});

it('el convenio de una práctica: la variante sin pago, y rayas donde falta un dato', function () {
    $convenio = ($this->convenio)();

    expect($convenio['titulo'])->toBe('Convenio individual de prácticas preprofesionales entre el Gobierno Autónomo '
        .'Descentralizado Provincial de Esmeraldas y Quiñónez Cortez María José')
        ->and(($this->clausula)($convenio, 'Primera')['texto'])->toContain(
            'representado por Valencia Rosa, en su calidad de Director de Talento Humano, por delegación de la máxima autoridad',
            'Quiñónez Cortez María José, con cédula de ciudadanía Nro. 0801234567, estudiante de octavo semestre de la carrera '
            .'de Ingeniería en Sistemas de Universidad Técnica de Prueba, a quien en adelante se denominará «el o la estudiante». ',
        )
        ->and(($this->clausula)($convenio, 'Primera')['texto'])->not->toContain('representante')
        ->and(($this->clausula)($convenio, 'Segunda')['items'])->toBe([
            'a) El artículo 59 de la Ley Orgánica del Servicio Público permite a las instituciones del Estado celebrar '
            .'convenios de pasantía y de práctica con estudiantes, y dispone que no generan relación de dependencia.',
            'b) Los artículos 42 y 44 del Reglamento de Régimen Académico del Consejo de Educación Superior regulan las '
            .'prácticas preprofesionales.',
            'c) Mediante oficio Nro. UTP-450 del 25 de noviembre de 2026, Universidad Técnica de Prueba solicitó que el o la '
            .'estudiante realice sus prácticas en el GADPE, y la Dirección de Talento Humano lo aceptó mediante oficio Nro. '
            .'__________.',
        ])
        ->and(($this->clausula)($convenio, 'Tercera')['texto'])->toContain('realice sus prácticas preprofesionales laborales,')
        ->and(($this->clausula)($convenio, 'Cuarta')['texto'])->toBe('Las actividades se realizarán en la unidad Dirección de '
            .'Planificación del GADPE, en la ciudad de Esmeraldas.')
        // Las viñetas y números del plan se quitan: el documento pone las suyas.
        ->and(($this->clausula)($convenio, 'Quinta')['items'])->toBe(['– Levantamiento de procesos.', '– Apoyo en el archivo.'])
        ->and(($this->clausula)($convenio, 'Sexta')['texto'])->toStartWith('El o la estudiante cumplirá una jornada de 6 horas '
            .'diarias, de lunes a viernes, de 08:00 a 14:00, sin superar treinta horas a la semana.')
        ->and(($this->clausula)($convenio, 'Séptima')['texto'])->toBe('El presente convenio rige desde el 7 de diciembre de '
            .'2026 hasta el 26 de febrero de 2027, período en el que el o la estudiante deberá cumplir 240 horas, según lo '
            .'dispuesto por Universidad Técnica de Prueba. Podrá ampliarse por acuerdo escrito de las partes.')
        ->and(($this->clausula)($convenio, 'Octava')['texto'])->toStartWith('Por su naturaleza académica, las prácticas no generan')
        ->and(($this->clausula)($convenio, 'Décima.')['texto'])->toContain('El tutor institucional es Tutora Ana, Analista de '
            .'Planificación,', 'es __________.')
        ->and(($this->clausula)($convenio, 'Décima cuarta')['texto'])->toEndWith('en la ciudad de Esmeraldas, el 1 de diciembre de 2026.')
        ->and($convenio['clausulas'])->toHaveCount(14)
        ->and($convenio['firmas'])->toBe([
            ['nombre' => 'Valencia Rosa', 'detalle' => 'Director de Talento Humano', 'rotulo' => 'Por el GADPE'],
            ['nombre' => 'Quiñónez Cortez María José', 'detalle' => 'C.C. 0801234567', 'rotulo' => 'El o la estudiante'],
        ]);

    $pdf = $this->actingAs($this->th, 'sanctum')->get("{$this->url}/convenio-individual")->assertOk();
    expect($pdf->headers->get('content-type'))->toBe('application/pdf')
        ->and($pdf->headers->get('content-disposition'))->toContain('convenio-individual_0801234567.pdf');
});

it('la práctica con una universidad extranjera no cita el reglamento del CES', function () {
    $this->institucion->update(['nombre' => 'Universidad Internacional de La Rioja', 'siglas' => 'UNIR', 'pais' => 'España']);

    expect(($this->clausula)(($this->convenio)(), 'Segunda')['items'][1])
        ->toBe('b) Las prácticas forman parte de la formación que el o la estudiante cursa en Universidad Internacional '
            .'de La Rioja, de España, y se rigen por la normativa de esa institución.');
});

it('la pasantía del Ministerio del Trabajo: reconocimiento, convenio marco y el representante de un menor', function () {
    $marco = ConvenioInstitucionEducativa::create([
        'institucion_educativa_id' => $this->institucion->id, 'numero' => 'GADPE-UTP-2026-01', 'modalidades' => ['pasantia'],
        'fecha_suscripcion' => '2026-03-02', 'vigente_desde' => '2026-03-02',
    ]);
    $this->pasantia->pasante->update([
        'fecha_nacimiento' => '2009-04-10', 'representante_nombre' => 'Pedro Quiñónez', 'representante_documento' => '0807654321',
        'representante_parentesco' => 'Padre', 'representante_telefono' => '0999999999',
    ]);
    $this->pasantia->update([
        'modalidad' => 'pasantia', 'convenio_id' => $marco->id, 'oficio_aceptacion_quipux' => 'GADPE-DTH-2026-0912-O',
        'tutor_academico_nombre' => 'Lucía Bone', 'reconocimiento_mensual' => 160.67, 'certificacion_presupuestaria' => 'CP-2026-118',
        'horas_requeridas' => null,
    ]);

    $convenio = ($this->convenio)();

    expect($convenio['faltan'])->toBe([])
        ->and($convenio['titulo'])->toStartWith('Convenio individual de pasantía entre')
        ->and(($this->clausula)($convenio, 'Primera')['texto'])->toContain('a quien en adelante se denominará «el o la '
            .'estudiante», junto con su representante legal, Pedro Quiñónez, con cédula Nro. 0807654321, por ser menor de edad.')
        ->and(($this->clausula)($convenio, 'Segunda')['items'][1])->toStartWith('b) El Instructivo General de Pasantías del '
            .'Ministerio del Trabajo, expedido mediante Acuerdo Ministerial Nro. MDT-2017-0109')
        ->and(($this->clausula)($convenio, 'Segunda')['items'][2])->toBe('c) El GADPE y Universidad Técnica de Prueba '
            .'suscribieron el convenio Nro. GADPE-UTP-2026-01 el 2 de marzo de 2026. Mediante oficio Nro. UTP-450 del 25 de '
            .'noviembre de 2026, Universidad Técnica de Prueba solicitó que el o la estudiante realice su pasantía en el GADPE, '
            .'y la Dirección de Talento Humano lo aceptó mediante oficio Nro. GADPE-DTH-2026-0912-O.')
        ->and(($this->clausula)($convenio, 'Tercera')['texto'])->toContain('para que realice su pasantía,')
        ->and(($this->clausula)($convenio, 'Séptima')['texto'])->toBe('El presente convenio rige desde el 7 de diciembre de '
            .'2026 hasta el 26 de febrero de 2027. Podrá ampliarse por acuerdo escrito de las partes sin superar seis meses en total.')
        ->and(($this->clausula)($convenio, 'Octava')['texto'])->toStartWith('El GADPE reconocerá al o la estudiante USD 160.67 '
            .'mensuales, valor no menor a un tercio del salario básico unificado vigente, con cargo a la certificación '
            .'presupuestaria Nro. CP-2026-118. Además,')
        ->and(($this->clausula)($convenio, 'Décima.')['texto'])->toContain('es Lucía Bone.')
        ->and($convenio['firmas'][2])->toBe(['nombre' => 'Pedro Quiñónez', 'detalle' => 'C.C. 0807654321', 'rotulo' => 'Representante legal']);

    $oficio = $this->actingAs($this->th, 'sanctum')->getJson("{$this->url}/convenio-y-oficio")->assertOk()->json('datos.oficio');
    expect($oficio['asunto'])->toBe('Aceptación de la pasantía de Quiñónez Cortez María José')
        ->and($oficio['numero_quipux'])->toBe('GADPE-DTH-2026-0912-O')
        ->and($oficio['texto'])->toContain(
            'para que realice su pasantía en la unidad Dirección de Planificación',
            "- Período: del 7 de diciembre de 2026 al 26 de febrero de 2027.\n",
            '- Reconocimiento económico: USD 160.67 mensuales, con afiliación al Instituto Ecuatoriano de Seguridad Social desde el primer día.',
        );

    $this->actingAs($this->th, 'sanctum')->get("{$this->url}/convenio-individual")->assertOk();
});

it('sin tutor, ni certificación, ni datos del representante: lo dice y deja rayas', function () {
    $this->pasantia->pasante->update(['fecha_nacimiento' => '2009-04-10']);
    $this->pasantia->update(['modalidad' => 'pasantia', 'tutor_servidor_id' => null, 'reconocimiento_mensual' => 160.67]);

    $convenio = ($this->convenio)();

    expect($convenio['faltan'])->toBe([
        'Los datos del representante legal: el estudiante es menor de edad.',
        'El número de Quipux del oficio de aceptación: anótelo al corregir la práctica.',
        'El tutor institucional: desígnelo en la ficha.',
        'El nombre del tutor académico: corríjalo en la práctica.',
        'El número de la certificación presupuestaria: corríjalo en la práctica.',
    ])
        ->and(($this->clausula)($convenio, 'Décima.')['texto'])->toStartWith('El tutor institucional es __________, __________,')
        ->and($convenio['firmas'][2]['rotulo'])->toBe('Representante legal');

    $this->actingAs($this->th, 'sanctum')->getJson("{$this->url}/convenio-y-oficio")->assertOk()
        ->assertJsonPath('datos.oficio.faltan', ['El tutor institucional: desígnelo en la ficha.']);
});

it('la anulada no genera nada, y solo Talento Humano los genera', function () {
    foreach (['convenio-y-oficio', 'convenio-individual', 'oficio-aceptacion'] as $ruta) {
        $this->actingAs($this->auditor, 'sanctum')->getJson("{$this->url}/{$ruta}")->assertForbidden();
        $this->actingAs($this->tutor, 'sanctum')->getJson("{$this->url}/{$ruta}")->assertForbidden();
    }

    $this->pasantia->update([
        'estado' => 'anulada', 'motivo_anulacion' => 'Registro duplicado.', 'anulada_por' => $this->th->id, 'anulada_en' => now(),
    ]);
    foreach (['convenio-y-oficio', 'convenio-individual', 'oficio-aceptacion'] as $ruta) {
        $this->actingAs($this->th, 'sanctum')->getJson("{$this->url}/{$ruta}")->assertStatus(422)
            ->assertJsonPath('mensaje', 'Esta pasantía está anulada: no se generan su convenio ni su oficio de aceptación.');
    }

    $this->app['auth']->forgetGuards();
    $this->getJson("{$this->url}/convenio-y-oficio")->assertUnauthorized();
});
