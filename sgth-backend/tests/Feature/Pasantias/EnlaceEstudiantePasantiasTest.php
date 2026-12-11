<?php

namespace Tests\Feature\Pasantias;

use App\Enums\RegimenLaboral;
use App\Models\Asistencia\FeriadoInstitucional;
use App\Models\Expediente\ContratoServidor;
use App\Models\Expediente\Servidor;
use App\Models\Pasantias\InstitucionEducativa;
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
| Pasantías: el enlace personal del estudiante (docs/diseno-pasantias.md, 9.1;
| decidido el 4-12-2026). Con un código aleatorio, sin cuenta: su avance
| mientras está en curso y su certificado o su constancia al cerrar. Lo genera
| Talento Humano, que puede anularlo o cambiarlo por otro.
|
| La práctica es la del PR 4: del lunes 7 de diciembre de 2026 al viernes 26
| de febrero de 2027, de lunes a viernes de 8:00 a 14:00, con el 25 de
| diciembre feriado. Diciembre tiene 18 días del horario: 108 horas.
*/
beforeEach(function () {
    foreach (['admin-uath', 'asistente-uath', 'auditor', 'servidor'] as $rol) {
        Role::firstOrCreate(['name' => $rol, 'guard_name' => 'sanctum']);
    }
    (require database_path('migrations/2027_01_08_000000_crear_permisos_de_pasantias.php'))->up();
    Storage::fake('local');
    FeriadoInstitucional::create(['mes' => 12, 'dia' => 25, 'descripcion' => 'Navidad', 'es_nacional' => true, 'es_movil' => false]);

    $cedula = 1700000400;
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
    $this->tutor = $persona('Ana', 'Tutora', $unidad, puestoDePrueba($unidad));
    $this->th = $persona('Luis', 'Analista', $talentoHumano, puestoDePrueba($talentoHumano));
    $this->th->assignRole('asistente-uath');
    $this->auditor = User::factory()->create();
    $this->auditor->assignRole('auditor');

    $institucion = InstitucionEducativa::create(['nombre' => 'Universidad Técnica de Prueba', 'siglas' => 'UTP', 'tipo' => 'universidad']);
    $pasante = Pasante::create([
        'tipo_documento' => 'cedula', 'numero_documento' => '0801234567', 'nombres' => 'María José',
        'apellidos' => 'Quiñónez Cortez', 'genero' => 'femenino', 'fecha_nacimiento' => '2003-05-20', 'tiene_discapacidad' => false,
    ]);
    $this->pasantia = Pasantia::create([
        'pasante_id' => $pasante->id, 'modalidad' => 'practica_laboral', 'institucion_educativa_id' => $institucion->id,
        'oficio_institucion_numero' => 'UTP-450', 'oficio_institucion_fecha' => '2026-11-25',
        'oficio_institucion_firmante' => 'Carlos Mina', 'oficio_institucion_cargo' => 'Decano',
        'carrera' => 'Ingeniería en Sistemas', 'nivel' => 'Octavo semestre', 'unidad_administrativa_id' => $unidad->id,
        'tutor_servidor_id' => $this->tutor->servidor_id,
        'fecha_inicio' => '2026-12-07', 'fecha_fin_prevista' => '2027-02-26',
        'dias_jornada' => [1, 2, 3, 4, 5], 'hora_entrada' => '08:00', 'hora_salida' => '14:00',
        'horas_requeridas' => 240, 'actividades_planificadas' => 'Levantamiento de procesos.', 'estado' => 'registrada',
    ]);

    $this->url = "/api/v1/pasantias/{$this->pasantia->id}";
    $this->generar = fn (?User $quien = null) => $this->actingAs($quien ?? $this->th, 'sanctum')->postJson("{$this->url}/enlace");
    $this->codigo = fn () => basename(($this->generar)()->assertOk()->json('datos.url'));
    // Lo que ve el estudiante: sin sesión.
    $this->avance = function (string $codigo) {
        $this->app['auth']->forgetGuards();

        return $this->getJson("/api/v1/pasantias/estudiante/{$codigo}");
    };
    $this->confirmar = fn (string $mes, array $excepciones = []) => $this->actingAs($this->tutor, 'sanctum')
        ->post("{$this->url}/asistencia/{$mes}", [
            'excepciones' => json_encode((object) $excepciones),
            'archivo'     => UploadedFile::fake()->create("hoja-{$mes}.pdf", 100, 'application/pdf'),
        ], ['Accept' => 'application/json']);
});

it('Talento Humano genera el enlace; el código no sale en la ficha ni en la actividad', function () {
    $this->travelTo(Carbon::parse('2026-12-01 09:00'));
    $this->actingAs($this->th, 'sanctum')->getJson("{$this->url}/enlace")->assertOk()
        ->assertJsonPath('datos', ['url' => null, 'generado_en' => null, 'generado_por' => null]);

    $datos = ($this->generar)()->assertOk()
        ->assertJsonPath('mensaje', 'Enlace generado. Compártalo solo con el estudiante.')
        ->json('datos');
    $codigo = basename($datos['url']);

    expect($datos['url'])->toBe(rtrim(config('app.frontend_url'), '/')."/pasantia/{$codigo}")
        ->and($codigo)->toMatch('/^[a-f0-9]{40}$/')
        ->and($datos['generado_por'])->toBe('Analista Luis')
        ->and($datos['generado_en'])->toStartWith('2026-12-01');
    $this->actingAs($this->th, 'sanctum')->getJson("{$this->url}/enlace")->assertOk()->assertJsonPath('datos.url', $datos['url']);

    $ficha = $this->actingAs($this->th, 'sanctum')->getJson($this->url)->assertOk();
    expect($ficha->getContent())->not->toContain($codigo);
    $actividad = Activity::where('subject_type', Pasantia::class)->where('subject_id', $this->pasantia->id)->get();
    expect($actividad->pluck('description')->all())->toContain('Enlace del estudiante generado')
        ->and($actividad->toJson())->not->toContain($codigo);

    // Antes de empezar ya abre: el estudiante ve su horario y su tutor.
    ($this->avance)($codigo)->assertOk()->assertJsonPath('datos.situacion', 'por_iniciar');
});

it('el estudiante ve su práctica y la asistencia confirmada mes a mes, nada de la evaluación', function () {
    $codigo = ($this->codigo)();
    $this->travelTo(Carbon::parse('2027-01-10 09:00'));
    ($this->confirmar)('2026-12', ['2026-12-10' => ['falta' => 'injustificada']])->assertOk();

    $datos = ($this->avance)($codigo)->assertOk()->json('datos');
    expect($datos)->toMatchArray([
        'nombre_completo'    => 'Quiñónez Cortez María José',
        'modalidad'          => 'Práctica preprofesional laboral',
        'institucion'        => 'Universidad Técnica de Prueba',
        'carrera'            => 'Ingeniería en Sistemas',
        'unidad'             => 'Dirección de Planificación',
        'tutor'              => 'Tutora Ana',
        'desde'              => '2026-12-07',
        'hasta'              => '2027-02-26',
        'horario'            => 'De lunes a viernes, de 08:00 a 14:00',
        'situacion'          => 'en_curso',
        'situacion_etiqueta' => 'En curso',
        'horas_requeridas'   => 240,
        'porcentaje'         => 94.4,
        'minimo'             => 80,
        'meses_total'        => 3,
        'meses_confirmados'  => 1,
        'documento'          => null,
        'documento_por_emitir' => null,
    ])->and($datos['horas'])->toEqual(102)
        ->and($datos['meses'])->toEqual([
            ['mes' => '2026-12', 'etiqueta' => 'diciembre de 2026', 'estado' => 'confirmado', 'horas' => 102,
                'dias_asistidos' => 17, 'faltas_justificadas' => 0, 'faltas_injustificadas' => 1],
            ['mes' => '2027-01', 'etiqueta' => 'enero de 2027', 'estado' => 'en_curso', 'horas' => null,
                'dias_asistidos' => null, 'faltas_justificadas' => null, 'faltas_injustificadas' => null],
            ['mes' => '2027-02', 'etiqueta' => 'febrero de 2027', 'estado' => 'por_venir', 'horas' => null,
                'dias_asistidos' => null, 'faltas_justificadas' => null, 'faltas_injustificadas' => null],
        ])
        ->and($datos)->not->toHaveKeys(['evaluacion', 'numero_documento', 'documentos', 'observaciones']);

    // Enero terminó y nadie lo confirmó: no cuenta todavía.
    $this->travelTo(Carbon::parse('2027-02-03 09:00'));
    expect(($this->avance)($codigo)->json('datos.meses.1.estado'))->toBe('por_confirmar');
});

it('un mes que una ampliación dejó a medias sale por completar, con lo ya anotado', function () {
    $codigo = ($this->codigo)();
    $this->pasantia->update(['fecha_fin_prevista' => '2027-02-17']);
    $this->travelTo(Carbon::parse('2027-02-17 15:00'));
    foreach (['2026-12', '2027-01', '2027-02'] as $mes) {
        ($this->confirmar)($mes)->assertOk();
    }
    $this->actingAs($this->th, 'sanctum')
        ->postJson("{$this->url}/ampliar", ['fecha_fin_prevista' => '2027-02-26', 'motivo' => 'Pedido de la universidad.'])
        ->assertOk();

    $datos = ($this->avance)($codigo)->assertOk()->json('datos');
    expect($datos['meses'][2])->toMatchArray(['mes' => '2027-02', 'estado' => 'incompleto', 'horas' => 78])
        ->and($datos['meses_confirmados'])->toBe(2);
});

it('al cerrar baja la última emisión; antes, le dice que está por emitirse', function () {
    $codigo = ($this->codigo)();
    $this->travelTo(Carbon::parse('2027-02-26 16:00'));
    $this->actingAs($this->tutor, 'sanctum')->putJson("{$this->url}/evaluacion", [
        'criterios' => ['puntualidad' => 5, 'responsabilidad' => 5, 'conocimientos' => 4, 'calidad' => 5,
            'iniciativa' => 4, 'equipo' => 5, 'trato' => 5],
        'resultado' => 'favorable', 'fortalezas' => 'Ordenada y puntual.',
    ])->assertOk();
    foreach (['2026-12', '2027-01', '2027-02'] as $mes) {
        ($this->confirmar)($mes)->assertOk();
    }
    $this->actingAs($this->th, 'sanctum')->postJson("{$this->url}/cerrar")->assertOk();

    ($this->avance)($codigo)->assertOk()
        ->assertJsonPath('datos.situacion', 'finalizada')
        ->assertJsonPath('datos.documento', null)
        ->assertJsonPath('datos.documento_por_emitir', 'Certificado de culminación');
    $this->getJson("/api/v1/pasantias/estudiante/{$codigo}/documento")->assertNotFound()
        ->assertJsonPath('mensaje', 'Talento Humano todavía no emite su certificado ni su constancia.');

    $emitir = fn () => $this->actingAs($this->th, 'sanctum')
        ->postJson("{$this->url}/certificado", ['actividades' => 'Levantó los procesos de la unidad.'])->assertOk()->json('datos.emision.codigo');
    $emitir();
    $ultima = $emitir();

    ($this->avance)($codigo)->assertOk()
        ->assertJsonPath('datos.documento.codigo', $ultima)
        ->assertJsonPath('datos.documento.titulo', 'Certificado de culminación')
        ->assertJsonPath('datos.documento.tipo', 'certificado')
        ->assertJsonPath('datos.documento_por_emitir', null);
    $pdf = $this->get("/api/v1/pasantias/estudiante/{$codigo}/documento")->assertOk();
    expect($pdf->headers->get('content-type'))->toBe('application/pdf')
        ->and($pdf->headers->get('content-disposition'))->toContain("certificado-culminacion_0801234567_{$ultima}.pdf");
});

it('cambiado por otro, anulado o con la pasantía anulada, deja de abrir', function () {
    $primero = ($this->codigo)();
    ($this->generar)()->assertOk()->assertJsonPath('mensaje', 'Se generó otro enlace. El anterior ya no abre.');
    $segundo = basename($this->actingAs($this->th, 'sanctum')->getJson("{$this->url}/enlace")->json('datos.url'));

    expect($segundo)->not->toBe($primero);
    ($this->avance)($primero)->assertNotFound()
        ->assertJsonPath('mensaje', 'Este enlace no abre ninguna pasantía. Si se lo dio Talento Humano, pídale uno nuevo.');
    ($this->avance)($segundo)->assertOk();

    $this->actingAs($this->th, 'sanctum')->deleteJson("{$this->url}/enlace")->assertOk()
        ->assertJsonPath('mensaje', 'Enlace anulado. Ya no abre.')
        ->assertJsonPath('datos.url', null);
    ($this->avance)($segundo)->assertNotFound();
    $this->actingAs($this->th, 'sanctum')->deleteJson("{$this->url}/enlace")->assertStatus(422)
        ->assertJsonPath('mensaje', 'Esta pasantía no tiene un enlace vigente.');

    $tercero = ($this->codigo)();
    $this->actingAs($this->th, 'sanctum')->postJson("{$this->url}/anular", ['motivo' => 'Registrada por error.'])->assertOk();
    ($this->avance)($tercero)->assertNotFound();
    ($this->generar)()->assertStatus(422)->assertJsonPath('mensaje', 'Esta pasantía está anulada: no tiene enlace.');

    // Un código con otra forma ni siquiera llega al controlador.
    $this->getJson('/api/v1/pasantias/estudiante/0801234567')->assertNotFound();
    $this->getJson('/api/v1/pasantias/estudiante/'.str_repeat('a', 40))->assertNotFound();

    expect(Activity::where('subject_id', $this->pasantia->id)->where('subject_type', Pasantia::class)
        ->where('description', 'like', 'Enlace del estudiante%')->orderBy('id')->pluck('description')->all())
        ->toBe([
            'Enlace del estudiante generado',
            'Enlace del estudiante cambiado por otro',
            'Enlace del estudiante anulado',
            'Enlace del estudiante generado',
        ]);
});

it('solo Talento Humano ve y maneja el enlace', function () {
    foreach ([$this->auditor, $this->tutor] as $quien) {
        $this->actingAs($quien, 'sanctum')->getJson("{$this->url}/enlace")->assertForbidden();
        $this->actingAs($quien, 'sanctum')->postJson("{$this->url}/enlace")->assertForbidden();
        $this->actingAs($quien, 'sanctum')->deleteJson("{$this->url}/enlace")->assertForbidden();
    }
    $this->app['auth']->forgetGuards();
    $this->getJson("{$this->url}/enlace")->assertUnauthorized();
});
