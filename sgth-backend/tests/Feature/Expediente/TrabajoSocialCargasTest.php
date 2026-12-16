<?php

/*
| Trabajo Social gestiona las cargas familiares de todos, con sus
| discapacidades y enfermedades, y la condición del propio servidor; y valida
| las cargas que piden los servidores desde el Portal (decisión de Talento
| Humano del 2026-12-16). No abre el expediente: lo hace desde «Familia y
| condición».
|
| Además, desde el mismo día nadie registra ni cambia sus propias cargas ni
| su propia condición (`gestion-ajena`), y queda en la bitácora quién tocó
| cada registro, sin los datos de salud.
*/

use App\Enums\RegimenLaboral;
use App\Enums\TipoNombramiento;
use App\Models\Expediente\CargaFamiliar;
use App\Models\Expediente\ContratoServidor;
use App\Models\Expediente\DiscapacidadCargaFamiliar;
use App\Models\Expediente\DiscapacidadServidor;
use App\Models\Expediente\Servidor;
use App\Models\Expediente\SolicitudCargaFamiliar;
use App\Models\User;
use Database\Seeders\RolPermisoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    User::unguard();
    Servidor::unguard();

    $this->seed(RolPermisoSeeder::class);
    Storage::fake('local');

    $unidad = unidadDePrueba(['nombre' => 'Unidad de Trabajo Social']);
    $cedula = 800007700;
    $nuevoServidor = function (string $apellido) use ($unidad, &$cedula) {
        return Servidor::create([
            'cedula'                    => '0'.(++$cedula),
            'nombre'                    => 'Marta',
            'apellido'                  => $apellido,
            'puesto_id'                 => puestoDePrueba($unidad)->id,
            'unidad_administrativa_id'  => $unidad->id,
            'regimen_laboral'           => RegimenLaboral::LOSEP,
            'fecha_ingreso_institucion' => '2018-05-02',
            'estado'                    => true,
        ]);
    };

    $this->otro = $nuevoServidor('Otroservidor');
    $this->deTrabajoSocial = $nuevoServidor('Trabajadorasocial');
    $this->deTalentoHumano = $nuevoServidor('Analista');

    $usuarioDe = function (Servidor $servidor, string $rol) {
        $usuario = User::create([
            'email'        => uniqid('ts').'@example.com',
            'usuario_ti'   => uniqid('ts'),
            'password'     => bcrypt('123456'),
            'primer_login' => false,
            'servidor_id'  => $servidor->id,
        ]);
        $usuario->assignRole($rol);

        return $usuario;
    };

    $this->trabajoSocial = $usuarioDe($this->deTrabajoSocial, 'trabajo-social');
    $this->talentoHumano = $usuarioDe($this->deTalentoHumano, 'admin-uath');
    $this->usuarioOtro = $usuarioDe($this->otro, 'servidor');

    $this->carga = fn (Servidor $servidor, array $datos = []) => CargaFamiliar::create([
        'servidor_id'      => $servidor->id,
        'cedula'           => '0850000'.random_int(100, 999),
        'nombres'          => 'Ana',
        'apellidos'        => 'Cortez',
        'parentesco'       => 'hijo',
        'fecha_nacimiento' => '2012-01-20',
        'genero'           => 'femenino',
        'estado'           => true,
        ...$datos,
    ]);

    $this->familiar = [
        'cedula'           => '0850001234',
        'nombres'          => 'Luis Andrés',
        'apellidos'        => 'Cortez Quiñónez',
        'parentesco'       => 'hijo',
        'fecha_nacimiento' => '2015-04-10',
        'genero'           => 'masculino',
    ];

    $this->discapacidad = ['tipo_discapacidad' => 'fisica', 'porcentaje' => 40, 'numero_carnet_conadis' => '0912'];
});

// ── Lo que Trabajo Social hace ───────────────────────────────────

test('Trabajo Social registra, edita, desactiva y borra las cargas de otro servidor', function () {
    $base = "/api/v1/expediente/servidores/{$this->otro->id}/cargas-familiares";
    $this->actingAs($this->trabajoSocial, 'sanctum');

    $id = $this->postJson($base, $this->familiar)->assertCreated()->json('datos.id');
    $this->getJson($base)->assertOk()->assertJsonPath('datos.0.id', $id);

    $this->putJson("{$base}/{$id}", [...$this->familiar, 'nombres' => 'Luis Alberto'])
        ->assertOk()->assertJsonPath('datos.nombres', 'Luis Alberto');

    $this->postJson("{$base}/{$id}/toggle-estado")->assertOk()->assertJsonPath('datos.estado', false);

    $this->deleteJson("{$base}/{$id}")->assertOk();
    expect(CargaFamiliar::find($id))->toBeNull();
});

test('Trabajo Social lleva las discapacidades y enfermedades de una carga', function () {
    $hijo = ($this->carga)($this->otro);
    $base = "/api/v1/expediente/cargas-familiares/{$hijo->id}";
    $this->actingAs($this->trabajoSocial, 'sanctum');

    $disc = $this->postJson("{$base}/discapacidades", ['tipo_discapacidad' => 'intelectual', 'porcentaje' => 45])
        ->assertCreated()->json('datos.id');
    $this->putJson("{$base}/discapacidades/{$disc}", ['tipo_discapacidad' => 'intelectual', 'porcentaje' => 50])
        ->assertOk();
    $enf = $this->postJson("{$base}/enfermedades", ['tipo_enfermedad' => 'Insuficiencia renal crónica'])
        ->assertCreated()->json('datos.id');

    expect($hijo->fresh()->persona_con_discapacidad)->toBeTrue()
        ->and($hijo->fresh()->posee_enfermedad_catastrofica)->toBeTrue();

    $this->deleteJson("{$base}/discapacidades/{$disc}")->assertOk();
    $this->deleteJson("{$base}/enfermedades/{$enf}")->assertOk();
});

test('Trabajo Social lleva la condición del servidor', function () {
    $base = "/api/v1/expediente/servidores/{$this->otro->id}";
    $this->actingAs($this->trabajoSocial, 'sanctum');

    $disc = $this->postJson("{$base}/discapacidades", $this->discapacidad)->assertCreated()->json('datos.id');
    $enf = $this->postJson("{$base}/enfermedades", ['tipo_enfermedad' => 'Cáncer'])->assertCreated()->json('datos.id');

    $this->getJson("{$base}/discapacidades")->assertOk()->assertJsonCount(1, 'datos');
    $this->putJson("{$base}/discapacidades/{$disc}", [...$this->discapacidad, 'porcentaje' => 55])->assertOk();
    expect($this->otro->fresh()->tiene_discapacidad)->toBeTrue();

    $this->deleteJson("{$base}/discapacidades/{$disc}")->assertOk();
    $this->deleteJson("{$base}/enfermedades/{$enf}")->assertOk();
    expect($this->otro->fresh()->tiene_discapacidad)->toBeFalse();
});

test('Trabajo Social valida y rechaza las cargas que piden los servidores desde el Portal', function () {
    $presentar = fn (array $datos) => $this->actingAs($this->usuarioOtro, 'sanctum')
        ->postJson('/api/v1/autoservicio/mis-cargas-familiares/solicitudes', [
            'tipo'      => 'alta',
            'documento' => UploadedFile::fake()->create('partida.pdf', 120, 'application/pdf'),
            ...$this->familiar,
            ...$datos,
        ])->assertCreated()->json('datos.id');

    $aValidar = $presentar([]);
    $aRechazar = $presentar(['cedula' => '0850005678', 'nombres' => 'Pedro']);

    $this->actingAs($this->trabajoSocial, 'sanctum');
    $this->getJson('/api/v1/expediente/cargas-por-validar')->assertOk()->assertJsonCount(2, 'datos');

    $this->postJson("/api/v1/expediente/cargas-por-validar/{$aValidar}/validar")->assertOk();
    $this->postJson("/api/v1/expediente/cargas-por-validar/{$aRechazar}/rechazar", ['motivo' => 'La partida no es legible.'])
        ->assertOk();

    expect(CargaFamiliar::where('cedula', $this->familiar['cedula'])->where('servidor_id', $this->otro->id)->exists())->toBeTrue()
        ->and(SolicitudCargaFamiliar::find($aRechazar)->estado->value)->toBe('rechazada');
});

// ── Lo que Trabajo Social no abre ────────────────────────────────

test('Trabajo Social no abre el expediente ni lo que va con gestionar-expediente', function () {
    $base = "/api/v1/expediente/servidores/{$this->otro->id}";
    $this->actingAs($this->trabajoSocial, 'sanctum');

    $this->getJson('/api/v1/expediente/servidores')->assertForbidden();
    $this->getJson($base)->assertForbidden();
    $this->getJson("{$base}/historial-academico")->assertForbidden();
    $this->getJson("{$base}/declaraciones-juramentadas")->assertForbidden();
    $this->getJson("{$base}/cuentas-bancarias")->assertForbidden();

    // Busca al servidor, con lo básico, para llegar a sus cargas.
    $this->getJson("/api/v1/expediente/servidores/buscar/{$this->otro->id}")
        ->assertOk()->assertJsonPath('datos.id', $this->otro->id);
});

test('la condición del servidor va con su propio permiso, ya no con gestionar-expediente', function () {
    $base = "/api/v1/expediente/servidores/{$this->otro->id}/discapacidades";
    $conPermiso = fn (string $permiso) => tap(User::factory()->create(), fn (User $u) => $u->givePermissionTo(
        Permission::firstOrCreate(['name' => $permiso, 'guard_name' => 'sanctum'])
    ));

    $this->actingAs($conPermiso('gestionar-expediente'), 'sanctum')->getJson($base)->assertForbidden();
    $this->actingAs($conPermiso('gestionar-condicion-servidor'), 'sanctum')->getJson($base)->assertOk();
});

// ── La identificación y el contacto ──────────────────────────────

test('Trabajo Social ve la identificación, el contacto y la cabecera del servidor, sin la remuneración ni el resto de la ficha', function () {
    $this->otro->forceFill([
        'telefono_celular'    => '0991234567',
        'direccion_domicilio' => 'Barrio Las Palmas, calle 3',
        'tipo_sangre'         => 'O+',
    ])->save();
    ContratoServidor::create([
        'servidor_id'              => $this->otro->id,
        'tipo_nombramiento'        => TipoNombramiento::PERMANENTE->value,
        'unidad_administrativa_id' => $this->otro->unidad_administrativa_id,
        'puesto_id'                => $this->otro->puesto_id,
        'fecha_inicio'             => '2018-05-02',
        'estado'                   => 'vigente',
        'remuneracion'             => 1234.56,
    ]);

    $respuesta = $this->actingAs($this->trabajoSocial, 'sanctum')
        ->getJson("/api/v1/expediente/servidores/{$this->otro->id}/datos-personales")
        ->assertOk()
        ->assertJsonPath('datos.telefono_celular', '0991234567')
        ->assertJsonPath('datos.direccion_domicilio', 'Barrio Las Palmas, calle 3')
        ->assertJsonPath('datos.tipo_sangre', 'O+')
        ->assertJsonPath('datos.regimen_laboral', 'losep')
        ->assertJsonPath('datos.contrato_vigente.tipo_nombramiento', TipoNombramiento::PERMANENTE->value)
        ->assertJsonPath('datos.contrato_vigente.unidad_administrativa.nombre', 'Unidad de Trabajo Social');
    $datos = $respuesta->json('datos');

    // Lo de las dos tarjetas y lo de la cabecera; nada de la RMU, las
    // partidas, los documentos ni las marcas de condición.
    expect(array_keys($datos))->toEqualCanonicalizing([
        'id', 'cedula', 'nombre', 'segundo_nombre', 'apellido', 'segundo_apellido',
        'fecha_nacimiento', 'genero', 'estado_civil', 'tipo_sangre', 'es_extranjero',
        'nacionalidad', 'pais_origen', 'provincia_nacimiento', 'canton_nacimiento',
        'numero_papeleta_votacion', 'pasaporte_numero', 'pasaporte_vencimiento', 'codigo_medico',
        'telefono_celular', 'telefono_convencional', 'correo_personal', 'direccion_domicilio',
        'contacto_emergencia_nombre', 'contacto_emergencia_parentesco', 'contacto_emergencia_telefono',
        'regimen_laboral', 'anios_servicio', 'unidad_administrativa', 'puesto', 'contrato_vigente',
        'fotografia',
    ])
        ->and(array_keys($datos['puesto']))->toBe(['id', 'cargo'])
        ->and(array_keys($datos['contrato_vigente']))->toBe(['tipo_nombramiento', 'unidad_administrativa', 'puesto'])
        ->and($datos['anios_servicio'])->toBeInt();

    $json = $respuesta->getContent();
    expect($json)->not->toContain('remuneracion')
        ->and($json)->not->toContain('1234.56')
        ->and($json)->not->toContain('"rmu"')
        ->and($json)->not->toContain('partida');
});

test('la identificación y el contacto van con su permiso: el servidor y el auditor no los ven', function () {
    $auditor = User::factory()->create();
    $auditor->assignRole('auditor');
    $url = "/api/v1/expediente/servidores/{$this->deTrabajoSocial->id}/datos-personales";

    $this->actingAs($this->usuarioOtro, 'sanctum')->getJson($url)->assertForbidden();
    $this->actingAs($auditor, 'sanctum')->getJson($url)->assertForbidden();
    $this->actingAs($this->trabajoSocial, 'sanctum')
        ->getJson('/api/v1/expediente/servidores/999999/datos-personales')->assertNotFound();
});

test('la migración de los datos personales se los da a Trabajo Social, y vuelve atrás', function () {
    Permission::where('name', 'ver-datos-personales-servidor')->delete();
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $migracion = require database_path('migrations/2027_01_27_000000_trabajo_social_ve_datos_personales.php');
    $migracion->up();

    expect(Role::findByName('trabajo-social', 'sanctum')->fresh()->hasPermissionTo('ver-datos-personales-servidor'))->toBeTrue()
        ->and(Role::findByName('admin-uath', 'sanctum')->fresh()->hasPermissionTo('ver-datos-personales-servidor'))->toBeFalse();

    $migracion->down();

    expect(Permission::where('name', 'ver-datos-personales-servidor')->exists())->toBeFalse();
});

// ── Nadie gestiona lo suyo ───────────────────────────────────────

test('Trabajo Social no registra ni cambia sus propias cargas, pero las ve', function () {
    $propia = ($this->carga)($this->deTrabajoSocial);
    $base = "/api/v1/expediente/servidores/{$this->deTrabajoSocial->id}/cargas-familiares";
    $this->actingAs($this->trabajoSocial, 'sanctum');

    $this->getJson($base)->assertOk()->assertJsonPath('datos.0.id', $propia->id);

    $this->postJson($base, $this->familiar)
        ->assertStatus(422)
        ->assertJsonPath('mensaje', 'Las cargas de su propia familia las registra otra persona. Usted puede pedir el registro, la corrección o la baja desde «Mi perfil» del Portal.');
    $this->putJson("{$base}/{$propia->id}", [...$this->familiar, 'cedula' => $propia->cedula])->assertStatus(422);
    $this->postJson("{$base}/{$propia->id}/toggle-estado")->assertStatus(422);
    $this->deleteJson("{$base}/{$propia->id}")->assertStatus(422);
    $this->postJson("/api/v1/expediente/cargas-familiares/{$propia->id}/discapacidades", ['tipo_discapacidad' => 'fisica', 'porcentaje' => 30])
        ->assertStatus(422);

    expect($propia->fresh()->estado)->toBeTrue()
        ->and(CargaFamiliar::where('servidor_id', $this->deTrabajoSocial->id)->count())->toBe(1)
        ->and(DiscapacidadCargaFamiliar::where('carga_familiar_id', $propia->id)->exists())->toBeFalse();
});

test('nadie registra su propia condición, tampoco Talento Humano', function () {
    foreach ([[$this->trabajoSocial, $this->deTrabajoSocial], [$this->talentoHumano, $this->deTalentoHumano]] as [$usuario, $suyo]) {
        $this->actingAs($usuario, 'sanctum')
            ->postJson("/api/v1/expediente/servidores/{$suyo->id}/discapacidades", $this->discapacidad)
            ->assertStatus(422)
            ->assertJsonPath('mensaje', 'Su propia discapacidad o enfermedad catastrófica la registra otra persona de Talento Humano o de Trabajo Social.');
        $this->actingAs($usuario, 'sanctum')
            ->getJson("/api/v1/expediente/servidores/{$suyo->id}/discapacidades")
            ->assertOk();
    }

    expect(DiscapacidadServidor::count())->toBe(0);

    // Lo de otro sí.
    $this->actingAs($this->talentoHumano, 'sanctum')
        ->postJson("/api/v1/expediente/servidores/{$this->deTrabajoSocial->id}/discapacidades", $this->discapacidad)
        ->assertCreated();
});

test('Talento Humano tampoco cambia las cargas de su propia familia', function () {
    $propia = ($this->carga)($this->deTalentoHumano);

    $this->actingAs($this->talentoHumano, 'sanctum')
        ->deleteJson("/api/v1/expediente/servidores/{$this->deTalentoHumano->id}/cargas-familiares/{$propia->id}")
        ->assertStatus(422);

    expect(CargaFamiliar::find($propia->id))->not->toBeNull();
});

// ── La bitácora ──────────────────────────────────────────────────

test('la bitácora guarda quién tocó la carga y su discapacidad, sin los datos de salud ni la cédula', function () {
    $hijo = ($this->carga)($this->otro);
    $this->actingAs($this->trabajoSocial, 'sanctum');

    $this->postJson("/api/v1/expediente/servidores/{$this->otro->id}/cargas-familiares/{$hijo->id}/toggle-estado")->assertOk();
    $this->postJson("/api/v1/expediente/cargas-familiares/{$hijo->id}/discapacidades", ['tipo_discapacidad' => 'sensorial', 'porcentaje' => 60])
        ->assertCreated();

    $deLaCarga = Activity::where('subject_type', $hijo->getMorphClass())->where('subject_id', $hijo->id)
        ->where('causer_id', $this->trabajoSocial->id)->where('event', 'updated')->firstOrFail();
    expect($deLaCarga->properties['attributes'])->toHaveKey('estado')
        ->and($deLaCarga->properties['attributes'])->not->toHaveKey('cedula')
        ->and($deLaCarga->properties['attributes'])->not->toHaveKey('nombres');

    $deLaDiscapacidad = Activity::where('subject_type', (new DiscapacidadCargaFamiliar)->getMorphClass())
        ->where('causer_id', $this->trabajoSocial->id)->where('event', 'created')->firstOrFail();
    expect(array_keys($deLaDiscapacidad->properties['attributes']))->toBe(['carga_familiar_id']);
});

// ── La migración ─────────────────────────────────────────────────

test('la migración da los permisos a Trabajo Social y a Talento Humano, y vuelve atrás', function () {
    $trabajoSocial = Role::findByName('trabajo-social', 'sanctum');
    $trabajoSocial->revokePermissionTo(['gestionar-cargas-familiares', 'buscar-servidores']);
    Permission::where('name', 'gestionar-condicion-servidor')->delete();
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $migracion = require database_path('migrations/2027_01_26_000000_trabajo_social_gestiona_cargas.php');
    $migracion->up();

    foreach (['admin-uath', 'asistente-uath', 'trabajo-social'] as $rol) {
        expect(Role::findByName($rol, 'sanctum')->fresh()->hasPermissionTo('gestionar-condicion-servidor'))->toBeTrue("{$rol} debería tenerlo");
    }
    expect($trabajoSocial->fresh()->hasAllPermissions(['gestionar-cargas-familiares', 'buscar-servidores']))->toBeTrue()
        ->and($trabajoSocial->fresh()->hasPermissionTo('ver-expediente-todos'))->toBeFalse();

    $migracion->down();

    expect(Permission::where('name', 'gestionar-condicion-servidor')->exists())->toBeFalse()
        ->and($trabajoSocial->fresh()->hasPermissionTo('gestionar-cargas-familiares'))->toBeFalse()
        ->and(Role::findByName('admin-uath', 'sanctum')->fresh()->hasPermissionTo('gestionar-cargas-familiares'))->toBeTrue();
});
