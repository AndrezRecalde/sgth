<?php

namespace Tests\Feature\Pasantias;

use App\Models\Expediente\Servidor;
use App\Models\Geografia\Canton;
use App\Models\Geografia\Provincia;
use App\Models\Pasantias\ConvenioInstitucionEducativa;
use App\Models\Pasantias\InstitucionEducativa;
use App\Models\Pasantias\Modalidad;
use App\Models\User;
use App\Services\Pasantias\ConvenioService;
use App\Services\Pasantias\InstitucionEducativaService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
| Pasantías y prácticas preprofesionales, PR 1 (docs/diseno-pasantias.md, 6.2
| y 6.8): las modalidades que recibe la institución, el catálogo de
| instituciones educativas y sus convenios. Lo consultan Talento Humano y el
| auditor; lo cambia solo Talento Humano.
|
| Hoy es el jueves 3 de diciembre de 2026.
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

    $esmeraldas = Provincia::create(['nombre' => 'Esmeraldas', 'codigo' => '08']);
    $this->canton = Canton::create(['provincia_id' => $esmeraldas->id, 'nombre' => 'Esmeraldas', 'codigo' => '0801']);

    $this->institucion = fn (array $datos = []) => InstitucionEducativa::create([
        'nombre' => 'Universidad Técnica de Prueba', 'siglas' => 'UTP', 'tipo' => 'universidad', ...$datos,
    ]);

    $this->datosConvenio = fn (InstitucionEducativa $institucion, array $extra = []) => [
        'institucion_educativa_id' => $institucion->id,
        'numero'                   => 'GADPE-UTP-2026-001',
        'objeto'                   => 'Prácticas preprofesionales y pasantías de sus estudiantes.',
        'modalidades'              => ['practica_laboral', 'pasantia'],
        'fecha_suscripcion'        => '2026-01-10',
        'vigente_desde'            => '2026-01-15',
        'vigente_hasta'            => '2028-01-14',
        ...$extra,
    ];
});

// ── Quién entra ─────────────────────────────────────────────────

it('el auditor consulta pero no registra', function () {
    $auditor = User::factory()->create();
    $auditor->assignRole('auditor');
    $this->actingAs($auditor, 'sanctum');

    $this->getJson('/api/v1/pasantias/convenios')->assertOk();
    $this->getJson('/api/v1/pasantias/instituciones')->assertOk();
    $this->getJson('/api/v1/pasantias/modalidades')->assertOk();

    $this->postJson('/api/v1/pasantias/instituciones', ['nombre' => 'Instituto X', 'tipo' => 'instituto_superior'])
        ->assertForbidden();
});

it('un servidor sin permisos de Talento Humano no entra', function () {
    $servidor = User::factory()->create();
    $servidor->assignRole('servidor');
    $this->actingAs($servidor, 'sanctum');

    $this->getJson('/api/v1/pasantias/convenios')->assertForbidden();
    $this->getJson('/api/v1/pasantias/instituciones')->assertForbidden();
    $this->getJson('/api/v1/pasantias/modalidades')->assertForbidden();
});

// ── Modalidades ─────────────────────────────────────────────────

it('trae las cuatro modalidades encendidas, en el orden del diseño', function () {
    $this->getJson('/api/v1/pasantias/modalidades')
        ->assertOk()
        ->assertJsonCount(4, 'datos')
        ->assertJsonPath('datos.0.modalidad', 'pasantia')
        ->assertJsonPath('datos.0.es_pagada', true)
        ->assertJsonPath('datos.1.modalidad', 'practica_laboral')
        ->assertJsonPath('datos.1.es_pagada', false)
        ->assertJsonPath('datos.3.modalidad', 'practica_bachillerato')
        ->assertJsonPath('datos.3.activa', true);
});

it('apaga y enciende una modalidad, pero no la última', function () {
    $bachillerato = Modalidad::where('modalidad', 'practica_bachillerato')->first();

    $this->patchJson("/api/v1/pasantias/modalidades/{$bachillerato->id}", ['activa' => false])
        ->assertOk()
        ->assertJsonPath('datos.activa', false);

    Modalidad::whereNot('modalidad', 'pasantia')->update(['activa' => false]);
    $pasantia = Modalidad::where('modalidad', 'pasantia')->first();

    $this->patchJson("/api/v1/pasantias/modalidades/{$pasantia->id}", ['activa' => false])
        ->assertStatus(422)
        ->assertJsonPath('mensaje', 'Tiene que quedar al menos una modalidad encendida: sin ninguna no se podría registrar a ningún estudiante.');

    expect($pasantia->fresh()->activa)->toBeTrue();
});

// ── Instituciones educativas ────────────────────────────────────

it('registra una institución, con su cantón y las siglas en mayúsculas', function () {
    $this->postJson('/api/v1/pasantias/instituciones', [
        'nombre'    => '  Instituto   Superior Tecnológico  de Prueba ',
        'siglas'    => 'istp',
        'tipo'      => 'instituto_superior',
        'canton_id' => $this->canton->id,
    ])
        ->assertCreated()
        ->assertJsonPath('datos.nombre', 'Instituto Superior Tecnológico de Prueba')
        ->assertJsonPath('datos.siglas', 'ISTP')
        ->assertJsonPath('datos.tipo_etiqueta', 'Instituto superior')
        ->assertJsonPath('datos.canton', 'Esmeraldas')
        ->assertJsonPath('datos.provincia', 'Esmeraldas')
        ->assertJsonPath('datos.pais', 'Ecuador')
        ->assertJsonPath('datos.extranjera', false)
        ->assertJsonPath('datos.activa', true);
});

it('registra una universidad extranjera con su país y sin cantón', function () {
    $this->postJson('/api/v1/pasantias/instituciones', [
        'nombre' => 'Universidad Internacional de La Rioja', 'siglas' => 'unir', 'tipo' => 'universidad', 'pais' => '  españa ',
    ])
        ->assertCreated()
        ->assertJsonPath('datos.pais', 'España')
        ->assertJsonPath('datos.extranjera', true)
        ->assertJsonPath('datos.canton', null);

    // «ecuador» en minúsculas es Ecuador, no un país extranjero.
    $this->postJson('/api/v1/pasantias/instituciones', ['nombre' => 'Colegio Nacional X', 'tipo' => 'colegio', 'pais' => 'ecuador'])
        ->assertCreated()
        ->assertJsonPath('datos.pais', 'Ecuador')
        ->assertJsonPath('datos.extranjera', false);
});

it('una institución extranjera no lleva cantón', function () {
    $this->postJson('/api/v1/pasantias/instituciones', [
        'nombre' => 'Universidad de Prueba de Colombia', 'tipo' => 'universidad', 'pais' => 'Colombia', 'canton_id' => $this->canton->id,
    ])
        ->assertStatus(422)
        ->assertJsonPath('errores.canton_id.0', 'Una institución extranjera no lleva cantón.');

    // La base lo vigila también.
    expect(fn () => InstitucionEducativa::create([
        'nombre' => 'Universidad de Prueba de Colombia', 'tipo' => 'universidad', 'pais' => 'Colombia', 'canton_id' => $this->canton->id,
    ]))->toThrow(QueryException::class);
});

it('al corregir sin mandar el país se queda el que tenía', function () {
    $institucion = ($this->institucion)(['nombre' => 'Universidad Internacional de La Rioja', 'siglas' => 'UNIR', 'pais' => 'España']);

    $this->putJson("/api/v1/pasantias/instituciones/{$institucion->id}", [
        'nombre' => 'Universidad Internacional de La Rioja', 'siglas' => 'UNIR', 'tipo' => 'universidad', 'activa' => false,
    ])
        ->assertOk()
        ->assertJsonPath('datos.pais', 'España')
        ->assertJsonPath('datos.activa', false);
});

it('no repite el nombre de una institución, aunque cambien las mayúsculas o los espacios', function () {
    ($this->institucion)();

    $this->postJson('/api/v1/pasantias/instituciones', [
        'nombre' => 'universidad  técnica de prueba', 'tipo' => 'universidad',
    ])
        ->assertStatus(422)
        ->assertJsonPath('errores.nombre.0', 'Ya hay una institución educativa con ese nombre.');
});

it('corrige y desactiva una institución sin chocar con su propio nombre', function () {
    $institucion = ($this->institucion)();

    $this->putJson("/api/v1/pasantias/instituciones/{$institucion->id}", [
        'nombre' => 'Universidad Técnica de Prueba', 'siglas' => 'UTP', 'tipo' => 'universidad', 'activa' => false,
    ])
        ->assertOk()
        ->assertJsonPath('datos.activa', false);
});

it('pide un tipo de institución válido', function () {
    $this->postJson('/api/v1/pasantias/instituciones', ['nombre' => 'Academia X', 'tipo' => 'academia'])
        ->assertStatus(422)
        ->assertJsonStructure(['errores' => ['tipo']]);
});

it('filtra las instituciones activas por nombre o siglas', function () {
    ($this->institucion)();
    ($this->institucion)(['nombre' => 'Colegio Fiscal de Prueba', 'siglas' => null, 'tipo' => 'colegio']);
    ($this->institucion)(['nombre' => 'Universidad Cerrada', 'siglas' => 'UC', 'activa' => false]);

    $this->getJson('/api/v1/pasantias/instituciones?activa=1')
        ->assertOk()
        ->assertJsonCount(2, 'datos')
        ->assertJsonPath('datos.0.nombre', 'Colegio Fiscal de Prueba');

    $this->getJson('/api/v1/pasantias/instituciones?buscar=utp')
        ->assertOk()
        ->assertJsonCount(1, 'datos')
        ->assertJsonPath('datos.0.siglas', 'UTP');
});

// ── Convenios ───────────────────────────────────────────────────

it('registra un convenio con su PDF y su administrador, sin enseñar la ruta del archivo', function () {
    $institucion = ($this->institucion)();
    $administrador = Servidor::create([
        'cedula' => '0812345678', 'nombre' => 'Ana', 'apellido' => 'Tutora', 'regimen_laboral' => 'losep', 'estado' => true,
    ]);

    $respuesta = $this->post('/api/v1/pasantias/convenios', ($this->datosConvenio)($institucion, [
        'administrador_servidor_id' => $administrador->id,
        'archivo'                   => UploadedFile::fake()->create('convenio.pdf', 200, 'application/pdf'),
    ]), ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('datos.institucion', 'Universidad Técnica de Prueba')
        ->assertJsonPath('datos.modalidades.0.modalidad', 'practica_laboral')
        ->assertJsonPath('datos.administrador', 'Tutora Ana')
        ->assertJsonPath('datos.tiene_documento', true)
        ->assertJsonPath('datos.situacion', 'vigente')
        ->assertJsonPath('datos.rige', true)
        ->assertJsonMissingPath('datos.documento_ruta');

    $convenio = ConvenioInstitucionEducativa::find($respuesta->json('datos.id'));
    Storage::disk('local')->assertExists($convenio->documento_ruta);

    $this->get("/api/v1/pasantias/convenios/{$convenio->id}/documento")->assertOk();
});

it('no repite el número de convenio dentro de la misma institución, pero sí en otra', function () {
    $una = ($this->institucion)();
    $otra = ($this->institucion)(['nombre' => 'Instituto de Prueba', 'siglas' => 'IP', 'tipo' => 'instituto_superior']);

    $this->postJson('/api/v1/pasantias/convenios', ($this->datosConvenio)($una))->assertCreated();

    $this->postJson('/api/v1/pasantias/convenios', ($this->datosConvenio)($una))
        ->assertStatus(422)
        ->assertJsonPath('errores.numero.0', 'Esa institución ya tiene un convenio con ese número.');

    $this->postJson('/api/v1/pasantias/convenios', ($this->datosConvenio)($otra))->assertCreated();
});

it('pide al menos una modalidad válida y una vigencia que no termine antes de empezar', function () {
    $institucion = ($this->institucion)();

    $this->postJson('/api/v1/pasantias/convenios', ($this->datosConvenio)($institucion, [
        'modalidades'   => [],
        'vigente_hasta' => '2025-12-31',
    ]))
        ->assertStatus(422)
        ->assertJsonPath('errores.modalidades.0', 'Marque al menos una modalidad que cubra el convenio.')
        ->assertJsonStructure(['errores' => ['vigente_hasta']]);

    $this->postJson('/api/v1/pasantias/convenios', ($this->datosConvenio)($institucion, [
        'modalidades' => ['voluntariado'],
    ]))
        ->assertStatus(422)
        ->assertJsonStructure(['errores' => ['modalidades.0']]);
});

it('no registra convenios con una institución desactivada', function () {
    $institucion = ($this->institucion)(['activa' => false]);

    $this->postJson('/api/v1/pasantias/convenios', ($this->datosConvenio)($institucion))
        ->assertStatus(422)
        ->assertJsonPath('mensaje', 'La institución educativa está desactivada: actívela antes de registrarle un convenio.');
});

it('calcula la situación por las fechas', function (?string $desde, ?string $hasta, string $situacion) {
    $institucion = ($this->institucion)();

    $this->postJson('/api/v1/pasantias/convenios', ($this->datosConvenio)($institucion, [
        'vigente_desde' => $desde, 'vigente_hasta' => $hasta,
    ]))
        ->assertCreated()
        ->assertJsonPath('datos.situacion', $situacion);
})->with([
    'sin fin'                    => ['2025-01-01', null, 'vigente'],
    'vigente'                    => ['2025-01-01', '2027-06-30', 'vigente'],
    'vence en 60 días'           => ['2025-01-01', '2027-02-01', 'por_vencer'],
    'vence mañana'               => ['2025-01-01', '2026-12-04', 'por_vencer'],
    'venció ayer'                => ['2024-01-01', '2026-12-02', 'vencido'],
    'empieza el mes que viene'   => ['2027-01-04', '2029-01-03', 'por_iniciar'],
]);

it('termina un convenio antes de su fin, y después ya no se cambia', function () {
    $institucion = ($this->institucion)();
    $id = $this->postJson('/api/v1/pasantias/convenios', ($this->datosConvenio)($institucion))->json('datos.id');

    $this->postJson("/api/v1/pasantias/convenios/{$id}/terminar", [
        'terminado_en' => '2026-12-01',
        'motivo'       => 'La universidad cerró la carrera.',
    ])
        ->assertOk()
        ->assertJsonPath('datos.situacion', 'terminado')
        ->assertJsonPath('datos.rige', false)
        ->assertJsonPath('datos.motivo_terminacion', 'La universidad cerró la carrera.');

    $this->postJson("/api/v1/pasantias/convenios/{$id}", ($this->datosConvenio)($institucion, ['objeto' => 'Otro']))
        ->assertStatus(422)
        ->assertJsonPath('mensaje', 'Este convenio ya se dio por terminado: no se puede cambiar.');

    $this->postJson("/api/v1/pasantias/convenios/{$id}/terminar", ['terminado_en' => '2026-12-02', 'motivo' => 'Otra vez'])
        ->assertStatus(422)
        ->assertJsonPath('mensaje', 'Este convenio ya se dio por terminado.');
});

it('una terminación futura deja el convenio vigente hasta ese día', function () {
    $institucion = ($this->institucion)();
    $id = $this->postJson('/api/v1/pasantias/convenios', ($this->datosConvenio)($institucion, ['vigente_hasta' => null]))
        ->json('datos.id');

    $this->postJson("/api/v1/pasantias/convenios/{$id}/terminar", [
        'terminado_en' => '2027-03-31', 'motivo' => 'Se firma uno nuevo desde abril.',
    ])->assertOk()->assertJsonPath('datos.situacion', 'vigente');

    $this->travelTo(Carbon::parse('2027-03-31 08:00'));
    expect(ConvenioInstitucionEducativa::find($id)->situacionEn()->value)->toBe('terminado');
});

// Revisión del #758: con la terminación puesta ya no se corrige, aunque la
// fecha sea futura, y «por vencer» cuenta hasta la víspera de la terminación.
it('con terminación futura avisa «por vencer» y dice que ya está terminado', function () {
    $institucion = ($this->institucion)();
    $id = $this->postJson('/api/v1/pasantias/convenios', ($this->datosConvenio)($institucion, ['vigente_hasta' => null]))
        ->json('datos.id');

    $this->postJson("/api/v1/pasantias/convenios/{$id}/terminar", [
        'terminado_en' => '2027-03-31', 'motivo' => 'Se firma uno nuevo desde abril.',
    ])->assertOk()->assertJsonPath('datos.situacion', 'vigente')->assertJsonPath('datos.terminado', true);

    // Su último día es el 30 de marzo: por vencer desde 60 días antes, el 29 de enero.
    $this->travelTo(Carbon::parse('2027-01-28 08:00'));
    expect(ConvenioInstitucionEducativa::find($id)->situacionEn()->value)->toBe('vigente');

    $this->travelTo(Carbon::parse('2027-01-29 08:00'));
    $this->getJson('/api/v1/pasantias/convenios?situacion=por_vencer')
        ->assertOk()->assertJsonCount(1, 'datos')->assertJsonPath('datos.0.situacion_etiqueta', 'Por vencer');
});

it('no termina un convenio en una fecha anterior a su inicio ni posterior a su vencimiento', function () {
    $institucion = ($this->institucion)();
    $id = $this->postJson('/api/v1/pasantias/convenios', ($this->datosConvenio)($institucion))->json('datos.id');

    $this->postJson("/api/v1/pasantias/convenios/{$id}/terminar", ['terminado_en' => '2026-01-01', 'motivo' => 'Antes de empezar'])
        ->assertStatus(422)
        ->assertJsonPath('errores.terminado_en.0', 'La terminación no puede ser anterior al inicio de la vigencia.');

    $this->postJson("/api/v1/pasantias/convenios/{$id}/terminar", ['terminado_en' => '2028-06-01', 'motivo' => 'Después de vencer'])
        ->assertStatus(422)
        ->assertJsonPath('mensaje', 'El convenio vence antes de esa fecha: no hace falta terminarlo.');
});

it('corrige un convenio y reemplaza el PDF, borrando el anterior', function () {
    $institucion = ($this->institucion)();
    $id = $this->post('/api/v1/pasantias/convenios', ($this->datosConvenio)($institucion, [
        'archivo' => UploadedFile::fake()->create('primero.pdf', 100, 'application/pdf'),
    ]), ['Accept' => 'application/json'])->json('datos.id');
    $anterior = ConvenioInstitucionEducativa::find($id)->documento_ruta;

    $this->post("/api/v1/pasantias/convenios/{$id}", ($this->datosConvenio)($institucion, [
        'vigente_hasta' => '',
        'archivo'       => UploadedFile::fake()->create('segundo.pdf', 100, 'application/pdf'),
    ]), ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonPath('datos.vigente_hasta', null)
        ->assertJsonPath('datos.documento_nombre', 'segundo.pdf');

    Storage::disk('local')->assertMissing($anterior);
});

it('filtra los convenios por situación, institución y número', function () {
    $una = ($this->institucion)();
    $otra = ($this->institucion)(['nombre' => 'Instituto de Prueba', 'siglas' => 'IP', 'tipo' => 'instituto_superior']);

    $this->postJson('/api/v1/pasantias/convenios', ($this->datosConvenio)($una))->assertCreated();
    $this->postJson('/api/v1/pasantias/convenios', ($this->datosConvenio)($otra, [
        'numero' => 'IP-2024-07', 'vigente_desde' => '2024-01-01', 'vigente_hasta' => '2025-12-31',
    ]))->assertCreated();

    $this->getJson('/api/v1/pasantias/convenios?situacion=vencido')
        ->assertOk()->assertJsonCount(1, 'datos')->assertJsonPath('datos.0.numero', 'IP-2024-07');

    $this->getJson("/api/v1/pasantias/convenios?institucion_educativa_id={$una->id}")
        ->assertOk()->assertJsonCount(1, 'datos')->assertJsonPath('datos.0.numero', 'GADPE-UTP-2026-001');

    $this->getJson('/api/v1/pasantias/convenios?buscar=ip-2024')
        ->assertOk()->assertJsonCount(1, 'datos');

    // El más nuevo primero.
    $this->getJson('/api/v1/pasantias/convenios')
        ->assertOk()->assertJsonPath('datos.0.numero', 'GADPE-UTP-2026-001');
});

// Revisión del #758: se comparaba el número tal como llegaba y se guardaba
// limpio, así que «GADPE  UTP 001» pasaba la validación y chocaba con la base.
it('el número no se repite aunque cambien los espacios o las mayúsculas', function () {
    $institucion = ($this->institucion)();
    $this->postJson('/api/v1/pasantias/convenios', ($this->datosConvenio)($institucion, ['numero' => 'GADPE UTP 001']))
        ->assertCreated();

    foreach (['GADPE  UTP 001', 'gadpe utp 001'] as $numero) {
        $this->postJson('/api/v1/pasantias/convenios', ($this->datosConvenio)($institucion, ['numero' => $numero]))
            ->assertStatus(422)
            ->assertJsonPath('errores.numero.0', 'Esa institución ya tiene un convenio con ese número.');
    }
});

it('si dos guardan a la vez el mismo número, el segundo recibe el error y su PDF no queda', function () {
    $institucion = ($this->institucion)();
    $this->postJson('/api/v1/pasantias/convenios', ($this->datosConvenio)($institucion))->assertCreated();

    // Por el servicio, que salta la validación: como si los dos la hubieran pasado juntos.
    expect(fn () => app(ConvenioService::class)->guardar(
        ($this->datosConvenio)($institucion),
        UploadedFile::fake()->create('repetido.pdf', 100, 'application/pdf'),
        null,
        $this->th->id,
    ))->toThrow(ValidationException::class, 'Esa institución ya tiene un convenio con ese número.');

    expect(Storage::disk('local')->allFiles('pasantias/convenios'))->toBe([])
        // El choque no dejó inservible la transacción que lo rodeaba.
        ->and(ConvenioInstitucionEducativa::count())->toBe(1);
});

it('si dos registran a la vez la misma institución, la segunda recibe el error de nombre', function () {
    ($this->institucion)();

    expect(fn () => app(InstitucionEducativaService::class)->guardar(
        ['nombre' => 'universidad técnica de prueba', 'tipo' => 'universidad'], null, $this->th->id,
    ))->toThrow(ValidationException::class, 'Ya hay una institución educativa con ese nombre.');

    expect(InstitucionEducativa::count())->toBe(1);
});

it('las búsquedas toman «%» y «_» como texto, no como comodines', function () {
    $institucion = ($this->institucion)();
    $this->postJson('/api/v1/pasantias/convenios', ($this->datosConvenio)($institucion))->assertCreated();

    foreach (['%', '_'] as $comodin) {
        $this->getJson('/api/v1/pasantias/convenios?buscar='.urlencode($comodin))->assertOk()->assertJsonCount(0, 'datos');
        $this->getJson('/api/v1/pasantias/instituciones?buscar='.urlencode($comodin))->assertOk()->assertJsonCount(0, 'datos');
    }
});

it('avisa si el convenio no tiene PDF', function () {
    $institucion = ($this->institucion)();
    $id = $this->postJson('/api/v1/pasantias/convenios', ($this->datosConvenio)($institucion))->json('datos.id');

    $this->getJson("/api/v1/pasantias/convenios/{$id}/documento")
        ->assertNotFound()
        ->assertJsonPath('mensaje', 'Este convenio no tiene el PDF adjunto.');
});
