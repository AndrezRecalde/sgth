<?php

/*
| La pantalla «Feriados» (docs/diseno-feriados.md, secciones 4 y 7): quién la
| consulta y quién la gestiona, y qué se puede registrar, cambiar, quitar y
| confirmar en el calendario de un año.
|
| Hoy es el 15 de junio de 2027, para que las fechas no caduquen.
*/

use App\Models\Asistencia\CalendarioFeriados;
use App\Models\Asistencia\DiaNoLaborable;
use App\Models\Asistencia\FeriadoInstitucional;
use App\Models\User;
use App\Services\Asistencia\Feriados\CalendarioInstitucional;
use Carbon\Carbon;
use Database\Seeders\FeriadoInstitucionalSeeder;
use Database\Seeders\RolPermisoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(Tests\TestCase::class, RefreshDatabase::class);

const FERIADOS = '/api/v1/asistencia/feriados';

beforeEach(function () {
    $this->travelTo(Carbon::parse('2027-06-15 10:00'));
    $this->seed(RolPermisoSeeder::class);
    $this->seed(FeriadoInstitucionalSeeder::class);

    $this->usuario = function (string $rol): User {
        $usuario = User::factory()->create(['activo' => true]);
        $usuario->assignRole(Role::findByName($rol, 'sanctum'));

        return $usuario;
    };
    $this->th = ($this->usuario)('admin-uath');

    // El seeder guarda 2026, con el día suspendido por decreto; los demás, no.
    $this->guardados = fn (): array => CalendarioFeriados::orderBy('anio')->pluck('anio')->all();
    /** Los días de la respuesta, por nombre. */
    $this->dias = fn ($respuesta) => collect($respuesta->json('datos.dias'))->keyBy('nombre');
    $this->clave = fn (string $nombre): string => 'f'.FeriadoInstitucional::where('descripcion', $nombre)->sole()->id;
    $this->esFeriado = function (string $fecha): bool {
        app()->forgetScopedInstances();

        return app(CalendarioInstitucional::class)->esFeriado(Carbon::parse($fecha));
    };
    $this->local = fn (array $cambios = []): array => $cambios + [
        'tipo' => 'local', 'nombre' => 'Cantonización', 'fecha' => '2027-07-15', 'descanso' => '2027-07-16',
    ];
});

// ── Quién ───────────────────────────────────────────────────────

test('por su rol solo lo gestiona admin-uath; el asistente y los demás de Asistencia lo consultan', function () {
    foreach (['admin-uath' => true, 'asistente-uath' => false, 'tecnico-asistencia' => false, 'auditor' => false] as $rol => $gestiona) {
        expect(Role::findByName($rol, 'sanctum')->permissions->contains('name', 'gestionar-feriados'))->toBe($gestiona, $rol);

        $respuesta = $this->actingAs(($this->usuario)($rol), 'sanctum')->getJson(FERIADOS.'?anio=2027')->assertOk()
            ->assertJsonPath('datos.puede_gestionar', $gestiona);
        expect(collect($respuesta->json('datos.dias'))->contains(fn ($d) => $d['puede_cambiar'] || $d['puede_quitar']))->toBe($gestiona, $rol);
    }

    // admin-ti lo da a las personas, pero no lo tiene.
    foreach (['admin-ti', 'servidor'] as $rol) {
        $this->actingAs(($this->usuario)($rol), 'sanctum')->getJson(FERIADOS)->assertForbidden();
    }
});

test('sin el permiso, el asistente no cambia nada', function () {
    $this->actingAs(($this->usuario)('asistente-uath'), 'sanctum');
    $clave = ($this->clave)('Primer Grito de Independencia');

    $this->getJson(FERIADOS.'/descanso?fecha=2027-07-15')->assertForbidden();
    $this->postJson(FERIADOS.'/2027/dias', ($this->local)())->assertForbidden();
    $this->putJson(FERIADOS."/2027/dias/{$clave}", ['descanso' => '2027-08-11', 'norma' => 'Decreto'])->assertForbidden();
    $this->deleteJson(FERIADOS."/2027/dias/{$clave}")->assertForbidden();
    $this->postJson(FERIADOS.'/2027/confirmar')->assertForbidden();

    expect(($this->guardados)())->toBe([2026]);
});

test('con el permiso adicional ese asistente gestiona, y los otros no', function () {
    $asistente = ($this->usuario)('asistente-uath');
    $otro = ($this->usuario)('asistente-uath');

    // Lo que hace la pantalla Usuarios › Permisos adicionales.
    $this->actingAs(($this->usuario)('admin-ti'), 'sanctum')
        ->postJson("/api/v1/admin/usuarios/{$asistente->id}/permisos", ['permisos' => ['gestionar-feriados']])
        ->assertOk();

    $this->actingAs($asistente->fresh(), 'sanctum');
    $this->postJson(FERIADOS.'/2027/dias', ($this->local)())->assertOk()->assertJsonPath('datos.puede_gestionar', true);
    $this->postJson(FERIADOS.'/2027/confirmar')->assertOk();

    $this->actingAs($otro->fresh(), 'sanctum')->postJson(FERIADOS.'/2027/confirmar')->assertForbidden();
});

test('en Permisos adicionales el permiso sale con los de Asistencia', function () {
    $modulo = collect($this->actingAs(($this->usuario)('admin-ti'), 'sanctum')->getJson('/api/v1/admin/permisos')->assertOk()->json('datos'))
        ->firstWhere('modulo', 'Asistencia');

    expect(collect($modulo['permisos'])->pluck('nombre'))->toContain('gestionar-feriados');
});

test('la migración deja los roles como el seeder, se puede repetir y se deshace', function () {
    $delRol = fn (string $rol) => Role::findByName($rol, 'sanctum')->permissions()->pluck('name')->sort()->values()->all();
    $roles = ['admin-uath', 'admin-ti', 'asistente-uath', 'tecnico-asistencia'];
    $delSeeder = collect($roles)->mapWithKeys(fn ($rol) => [$rol => $delRol($rol)]);

    // Una base de antes: sin el permiso.
    Permission::where('name', 'gestionar-feriados')->delete();
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $migracion = require database_path('migrations/2027_02_03_000001_permiso_de_feriados.php');
    $migracion->up();
    $migracion->up();
    foreach ($roles as $rol) {
        expect($delRol($rol))->toBe($delSeeder[$rol], $rol);
    }

    $migracion->down();
    expect(Permission::where('name', 'gestionar-feriados')->exists())->toBeFalse();
});

// ── La consulta ─────────────────────────────────────────────────

test('muestra los días que propone la ley, en el orden en que se descansan, sin guardar el año', function () {
    $respuesta = $this->actingAs($this->th, 'sanctum')->getJson(FERIADOS.'?anio=2027')->assertOk()
        ->assertJsonPath('datos.anios', [2026, 2027, 2028])
        ->assertJsonPath('datos.cerrado', false)
        ->assertJsonPath('datos.por_confirmar', true)
        ->assertJsonPath('datos.confirmado_en', null);

    expect(collect($respuesta->json('datos.dias'))->map(fn ($d) => "{$d['fecha']} > {$d['descanso']}")->all())->toBe([
        '2027-01-01 > 2027-01-01',
        '2027-02-08 > 2027-02-08',
        '2027-02-09 > 2027-02-09',
        '2027-03-26 > 2027-03-26',
        '2027-05-01 > 2027-04-30',
        '2027-05-24 > 2027-05-24',
        '2027-08-05 > 2027-08-06',
        '2027-08-10 > 2027-08-09',
        '2027-10-09 > 2027-10-08',
        '2027-11-03 > 2027-11-01',
        '2027-11-02 > 2027-11-02',
        '2027-12-25 > 2027-12-24',
        // El Año Nuevo de 2028 se descansa en 2027.
        '2028-01-01 > 2027-12-31',
    ])->and(($this->guardados)())->toBe([2026]);

    $dias = $respuesta->json('datos.dias');
    expect($dias[6])->toMatchArray([
        'nombre' => 'Independencia de Esmeraldas', 'tipo' => 'local', 'tipo_etiqueta' => 'Local',
        'trasladado' => true, 'se_repite' => true, 'puede_cambiar' => true, 'puede_quitar' => true,
    ])->and($dias[7])->toMatchArray(['tipo' => 'nacional', 'puede_cambiar' => true, 'puede_quitar' => false])
        // Es de 2028: se cambia en su año.
        ->and($dias[12])->toMatchArray(['anio' => 2028, 'puede_cambiar' => false, 'puede_quitar' => false]);
});

test('abre el año en curso, y en diciembre el siguiente', function () {
    $this->actingAs($this->th, 'sanctum');

    $this->getJson(FERIADOS)->assertJsonPath('datos.anio', 2027);
    $this->travelTo(Carbon::parse('2027-12-01'));
    $this->getJson(FERIADOS)->assertJsonPath('datos.anio', 2028);
    $this->getJson(FERIADOS.'?anio=2029')->assertStatus(422)->assertJsonPath('errores.anio.0', fn ($m) => is_string($m));
});

test('2026 no se pide confirmar, aunque se guardó sin confirmación', function () {
    $this->travelTo(Carbon::parse('2026-12-24'));

    $this->actingAs($this->th, 'sanctum')->getJson(FERIADOS.'?anio=2026')->assertOk()
        ->assertJsonPath('datos.cerrado', false)
        ->assertJsonPath('datos.por_confirmar', false);
});

// ── Registrar ───────────────────────────────────────────────────

test('propone el descanso de un feriado local con la regla de la ley', function (string $fecha, string $descanso) {
    $this->actingAs($this->th, 'sanctum')->getJson(FERIADOS."/descanso?fecha={$fecha}")->assertOk()
        ->assertJsonPath('datos.descanso', $descanso);
})->with([
    'jueves: al viernes'                  => ['2027-07-15', '2027-07-16'],
    'martes: al lunes'                    => ['2027-07-13', '2027-07-12'],
    'lunes: se queda'                     => ['2027-07-12', '2027-07-12'],
    'jueves tras el feriado del 3: queda' => ['2027-11-04', '2027-11-04'],
]);

test('registrar un feriado local guarda el año con los de la ley, y los plazos lo cuentan', function () {
    $respuesta = $this->actingAs($this->th, 'sanctum')->postJson(FERIADOS.'/2027/dias', ($this->local)(['norma' => 'Ordenanza 12']))->assertOk();

    expect(($this->dias)($respuesta)['Cantonización'])->toMatchArray([
        'tipo' => 'local', 'fecha' => '2027-07-15', 'descanso' => '2027-07-16', 'trasladado' => true,
        'norma' => 'Ordenanza 12', 'se_repite' => false, 'puede_quitar' => true,
    ])->and(CalendarioFeriados::where('anio', 2027)->sole()->dias()->count())->toBe(13)
        ->and(($this->esFeriado)('2027-07-16'))->toBeTrue()
        ->and(($this->esFeriado)('2027-07-15'))->toBeFalse()
        // Solo de ese año.
        ->and(FeriadoInstitucional::where('descripcion', 'Cantonización')->exists())->toBeFalse();
});

test('el que se repite entra en los años siguientes, también en los ya guardados, y no en los anteriores', function () {
    app(CalendarioInstitucional::class)->guardar(2028);

    $this->actingAs($this->th, 'sanctum')->postJson(FERIADOS.'/2027/dias', ($this->local)(['se_repite' => true]))->assertOk();

    // El 15 de julio de 2028 es sábado; el de 2029, domingo, y ese año no está guardado.
    expect(($this->esFeriado)('2028-07-14'))->toBeTrue()
        ->and(($this->esFeriado)('2029-07-16'))->toBeTrue()
        ->and(($this->esFeriado)('2026-07-17'))->toBeFalse();
});

test('la suspensión de la jornada se descansa en su fecha y exige la norma', function () {
    $this->actingAs($this->th, 'sanctum');
    $datos = ['tipo' => 'suspension', 'nombre' => 'Suspensión de la jornada', 'fecha' => '2027-07-14'];

    $this->postJson(FERIADOS.'/2027/dias', $datos)->assertStatus(422)->assertJsonStructure(['errores' => ['norma']]);
    expect(($this->guardados)())->toBe([2026]);

    $respuesta = $this->postJson(FERIADOS.'/2027/dias', $datos + ['norma' => 'Decreto 600', 'descanso' => '2027-07-16', 'se_repite' => true])->assertOk();

    expect(($this->dias)($respuesta)['Suspensión de la jornada'])->toMatchArray([
        'tipo_etiqueta' => 'Suspensión de jornada', 'descanso' => '2027-07-14', 'trasladado' => false,
        'se_repite' => false, 'puede_cambiar' => false, 'puede_quitar' => true,
    ])->and(($this->esFeriado)('2027-07-14'))->toBeTrue();
});

test('no admite un día que no cambiaría ningún plazo o que no corresponde', function (array $cambios, string $campo) {
    $this->actingAs($this->th, 'sanctum')->postJson(FERIADOS.'/2027/dias', ($this->local)($cambios))
        ->assertStatus(422)->assertJsonStructure(['errores' => [$campo]]);

    expect(($this->guardados)())->toBe([2026]);
})->with([
    'ya se descansa'               => [['fecha' => '2027-08-04', 'descanso' => '2027-08-06'], 'descanso'],
    'ya se descansa, por el 2028'  => [['fecha' => '2027-12-30', 'descanso' => '2027-12-31'], 'descanso'],
    'esa fecha ya es feriado'      => [['fecha' => '2027-08-10', 'descanso' => '2027-08-11'], 'fecha'],
    'se descansa un sábado'        => [['descanso' => '2027-07-17'], 'descanso'],
    'suspensión en domingo'        => [['tipo' => 'suspension', 'fecha' => '2027-07-18', 'norma' => 'Decreto 600'], 'fecha'],
    'de otro año'                  => [['fecha' => '2028-07-13', 'descanso' => '2028-07-14'], 'fecha'],
    'el descanso, muy lejos'       => [['descanso' => '2027-08-20'], 'descanso'],
    'ya pasó, sin la norma'        => [['fecha' => '2027-06-10', 'descanso' => '2027-06-11'], 'norma'],
    'sin decir cuándo se descansa' => [['descanso' => null], 'descanso'],
    'nacional: sale del catálogo'  => [['tipo' => 'nacional'], 'tipo'],
]);

test('un día del año que ya pasó se registra con su norma', function () {
    $this->actingAs($this->th, 'sanctum')
        ->postJson(FERIADOS.'/2027/dias', ($this->local)(['fecha' => '2027-06-10', 'descanso' => '2027-06-11', 'norma' => 'Ordenanza 9']))
        ->assertOk();
});

// ── Cambiar el descanso ─────────────────────────────────────────

test('cambia el descanso de un feriado nacional con su norma', function () {
    $this->actingAs($this->th, 'sanctum');
    $ruta = FERIADOS.'/2027/dias/'.($this->clave)('Primer Grito de Independencia');

    $this->putJson($ruta, ['descanso' => '2027-08-10'])->assertStatus(422)->assertJsonStructure(['errores' => ['norma']]);
    $respuesta = $this->putJson($ruta, ['descanso' => '2027-08-10', 'norma' => 'Decreto 700'])->assertOk();

    expect(($this->dias)($respuesta)['Primer Grito de Independencia'])->toMatchArray([
        'fecha' => '2027-08-10', 'descanso' => '2027-08-10', 'trasladado' => false, 'norma' => 'Decreto 700',
    ])->and(($this->esFeriado)('2027-08-09'))->toBeFalse()
        ->and(($this->esFeriado)('2027-08-10'))->toBeTrue();

    // El mismo día con otra norma: no choca consigo mismo.
    $this->putJson($ruta, ['descanso' => '2027-08-10', 'norma' => 'Decreto 701'])->assertOk();
    // El de otro feriado, sí.
    $this->putJson($ruta, ['descanso' => '2027-08-06', 'norma' => 'Decreto 702'])
        ->assertStatus(422)->assertJsonPath('errores.descanso.0', 'Ese día ya se descansa: Independencia de Esmeraldas.');
});

test('no cambia una suspensión, ni un descanso que cayó en el año anterior, ni un día que no existe', function () {
    $this->actingAs($this->th, 'sanctum');
    $suspension = ($this->dias)($this->postJson(FERIADOS.'/2027/dias', [
        'tipo' => 'suspension', 'nombre' => 'Suspensión', 'fecha' => '2027-07-14', 'norma' => 'Decreto 600',
    ])->assertOk())['Suspensión']['clave'];
    $anioNuevo = ($this->clave)('Año Nuevo');

    $this->putJson(FERIADOS."/2027/dias/{$suspension}", ['descanso' => '2027-07-15', 'norma' => 'Decreto 601'])->assertStatus(422);
    $this->putJson(FERIADOS.'/2027/dias/d999999', ['descanso' => '2027-07-15', 'norma' => 'Decreto 601'])->assertNotFound();

    // En 2028, el Año Nuevo ya se descansó el 31 de diciembre de 2027.
    $this->travelTo(Carbon::parse('2028-01-10'));
    expect(($this->dias)($this->getJson(FERIADOS.'?anio=2028'))['Año Nuevo']['puede_cambiar'])->toBeFalse();
    $this->putJson(FERIADOS."/2028/dias/{$anioNuevo}", ['descanso' => '2028-01-14', 'norma' => 'Decreto 800'])->assertStatus(422);
});

// ── Quitar ──────────────────────────────────────────────────────

test('un feriado nacional no se quita; el registrado a mano, sí', function () {
    $this->actingAs($this->th, 'sanctum');
    $this->deleteJson(FERIADOS.'/2027/dias/'.($this->clave)('Navidad'))->assertStatus(422);

    $clave = ($this->dias)($this->postJson(FERIADOS.'/2027/dias', ($this->local)()))['Cantonización']['clave'];
    $respuesta = $this->deleteJson(FERIADOS."/2027/dias/{$clave}")->assertOk();

    expect(($this->dias)($respuesta))->not->toHaveKey('Cantonización')
        ->and(($this->esFeriado)('2027-07-16'))->toBeFalse();
});

test('el que se repite se quita solo de un año o también de los siguientes, nunca de los anteriores', function () {
    $this->actingAs($this->th, 'sanctum');
    $this->postJson(FERIADOS.'/2027/dias', ($this->local)(['se_repite' => true]))->assertOk();
    $clave = ($this->clave)('Cantonización');

    $this->deleteJson(FERIADOS."/2028/dias/{$clave}")->assertOk();
    expect(($this->esFeriado)('2027-07-16'))->toBeTrue()
        ->and(($this->esFeriado)('2028-07-14'))->toBeFalse()
        ->and(($this->esFeriado)('2029-07-16'))->toBeTrue();

    // En 2028 se vuelve a poner y se quita con los siguientes: 2027 lo conserva.
    $this->postJson(FERIADOS.'/2028/dias', ($this->local)(['fecha' => '2028-07-15', 'descanso' => '2028-07-14', 'se_repite' => true]))->assertOk();
    $this->deleteJson(FERIADOS."/2028/dias/{$clave}", ['tambien_los_siguientes' => true])->assertOk();
    expect(($this->esFeriado)('2027-07-16'))->toBeTrue()
        ->and(($this->esFeriado)('2028-07-14'))->toBeFalse()
        ->and(($this->esFeriado)('2029-07-16'))->toBeFalse();
});

// ── Confirmar y años cerrados ───────────────────────────────────

test('confirmar dice quién, cuándo y con qué norma; después se corrige y queda en la auditoría', function () {
    $this->actingAs($this->th, 'sanctum');

    $this->postJson(FERIADOS.'/2028/confirmar')->assertOk()
        ->assertJsonPath('datos.por_confirmar', false)
        ->assertJsonPath('datos.norma', null)
        ->assertJsonPath('datos.confirmado_por', $this->th->usuario_ti);
    $this->postJson(FERIADOS.'/2028/confirmar', ['norma' => 'Decreto 900'])->assertOk()->assertJsonPath('datos.norma', 'Decreto 900');
    $this->putJson(FERIADOS.'/2028/dias/'.($this->clave)('Primer Grito de Independencia'), ['descanso' => '2028-08-10', 'norma' => 'Decreto 901'])
        ->assertOk()->assertJsonPath('datos.confirmado_en', fn ($cuando) => $cuando !== null);

    $dia = DiaNoLaborable::where('fecha', '2028-08-10')->sole();
    $cambio = Activity::where(['subject_type' => DiaNoLaborable::class, 'subject_id' => $dia->id, 'event' => 'updated'])->sole();
    expect($cambio->causer_id)->toBe($this->th->id);
});

test('un año anterior o uno todavía lejano no se cambian', function (int $anio) {
    $this->actingAs($this->th, 'sanctum');

    $this->postJson(FERIADOS."/{$anio}/confirmar")->assertStatus(422);
    $this->postJson(FERIADOS."/{$anio}/dias", ($this->local)(['fecha' => "{$anio}-07-15", 'descanso' => "{$anio}-07-16"]))->assertStatus(422);
    $this->putJson(FERIADOS."/{$anio}/dias/".($this->clave)('Navidad'), ['descanso' => "{$anio}-12-26", 'norma' => 'Decreto'])->assertStatus(422);
    $this->deleteJson(FERIADOS."/{$anio}/dias/".($this->clave)('Independencia de Esmeraldas'))->assertStatus(422);

    expect(($this->guardados)())->toBe([2026]);
})->with([2026, 2029]);
