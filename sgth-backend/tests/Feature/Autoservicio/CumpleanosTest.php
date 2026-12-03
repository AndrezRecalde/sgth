<?php

/*
| Los cumpleaños de hoy en el inicio del Portal (2026-12-02): quiénes cumplen
| años en la institución y, si es el suyo, la felicitación de la institución.
|
| Lo que se cuida: solo activos, solo el día y el mes (el año no importa ni sale
| de la API), el 29 de febrero en los años que no son bisiestos, y que a los
| demás servidores no les llegue más que nombre, cargo y unidad.
*/

use App\Enums\RegimenLaboral;
use App\Models\Expediente\Servidor;
use App\Models\User;
use Database\Seeders\RolPermisoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    Servidor::unguard();
    $this->seed(RolPermisoSeeder::class);

    $this->unidad = unidadDePrueba(['nombre' => 'Dirección de Talento Humano']);
    $this->puesto = puestoDePrueba($this->unidad, 'Analista de Talento Humano');

    $this->travelTo(Carbon::parse('2026-12-02 08:30', 'America/Guayaquil'));

    $this->ana = servidorConCumpleanos('Ana', 'Zambrano', '1990-12-02');
    $this->luis = servidorConCumpleanos('Luis', 'Andrade', '1985-12-02');
    $this->usuarioAna = usuarioParaCumpleanos($this->ana);
});

/** Un servidor con su fecha de nacimiento; la cédula no se repite. */
function servidorConCumpleanos(string $nombre, string $apellido, ?string $nacimiento, bool $activo = true): Servidor
{
    static $cedula = 930000000;

    return Servidor::create([
        'cedula'                   => '0'.(++$cedula),
        'nombre'                   => $nombre,
        'apellido'                 => $apellido,
        'fecha_nacimiento'         => $nacimiento,
        'puesto_id'                => test()->puesto->id,
        'unidad_administrativa_id' => test()->unidad->id,
        'regimen_laboral'          => RegimenLaboral::LOSEP,
        'estado'                   => $activo,
    ]);
}

function usuarioParaCumpleanos(?Servidor $servidor): User
{
    $usuario = User::factory()->create(['servidor_id' => $servidor?->id]);
    $usuario->assignRole('servidor');

    return $usuario;
}

function cumpleanosDeHoy(User $usuario): \Illuminate\Testing\TestResponse
{
    return test()->actingAs($usuario, 'sanctum')->getJson('/api/v1/autoservicio/cumpleanos-de-hoy');
}

test('devuelve a los activos que cumplen años hoy, por apellido', function () {
    servidorConCumpleanos('Rosa', 'Bravo', '1990-12-02', activo: false);
    servidorConCumpleanos('Pedro', 'Cedeño', '1990-12-03');
    servidorConCumpleanos('Marta', 'Quiñónez', '1990-11-02');
    servidorConCumpleanos('Jorge', 'Sin Fecha', null);

    $datos = cumpleanosDeHoy($this->usuarioAna)->assertOk()->json('datos');

    expect($datos['fecha'])->toBe('2026-12-02')
        ->and(array_column($datos['cumpleaneros'], 'nombre'))->toBe(['Luis Andrade', 'Ana Zambrano']);
});

test('cuenta el día de Ecuador y no el del servidor de base de datos', function () {
    // Las 23:30 del 1 de diciembre en Guayaquil ya son el 2 en UTC.
    $this->travelTo(Carbon::parse('2026-12-01 23:30', 'America/Guayaquil'));

    $datos = cumpleanosDeHoy($this->usuarioAna)->assertOk()->json('datos');

    expect($datos['fecha'])->toBe('2026-12-01')
        ->and($datos['cumpleaneros'])->toBe([]);
});

test('felicita al servidor que cumple años y lo marca en la lista', function () {
    $datos = cumpleanosDeHoy($this->usuarioAna)->assertOk()->json('datos');

    expect($datos['es_mi_cumpleanos'])->toBeTrue()
        ->and(collect($datos['cumpleaneros'])->firstWhere('es_usted', true)['id'])->toBe($this->ana->id);
});

test('a los demás no los felicita: solo ven la lista', function () {
    $otro = usuarioParaCumpleanos(servidorConCumpleanos('Carla', 'Mina', '1992-06-15'));

    $datos = cumpleanosDeHoy($otro)->assertOk()->json('datos');

    expect($datos['es_mi_cumpleanos'])->toBeFalse()
        ->and($datos['cumpleaneros'])->toHaveCount(2)
        ->and(array_column($datos['cumpleaneros'], 'es_usted'))->toBe([false, false]);
});

test('no expone la fecha de nacimiento, la edad ni la cédula', function () {
    $datos = cumpleanosDeHoy($this->usuarioAna)->assertOk()->json('datos');

    expect(array_keys($datos))->toBe(['fecha', 'es_mi_cumpleanos', 'cumpleaneros']);

    foreach ($datos['cumpleaneros'] as $cumpleanero) {
        expect(array_keys($cumpleanero))->toBe(['id', 'nombre', 'cargo', 'unidad', 'es_usted']);
    }

    expect($datos['cumpleaneros'][0])->toMatchArray([
        'cargo'  => 'Analista de Talento Humano',
        'unidad' => 'Dirección de Talento Humano',
    ]);
});

test('quien nació un 29 de febrero los cumple el 28 en los años no bisiestos', function () {
    $bisiesto = servidorConCumpleanos('Elena', 'Bisiesta', '1996-02-29');
    $del28 = servidorConCumpleanos('Hugo', 'Febrero', '1990-02-28');

    $this->travelTo(Carbon::parse('2027-02-28 10:00', 'America/Guayaquil'));
    expect(array_column(cumpleanosDeHoy($this->usuarioAna)->json('datos.cumpleaneros'), 'id'))
        ->toBe([$bisiesto->id, $del28->id]);

    // En un año bisiesto, cada uno en su día.
    $this->travelTo(Carbon::parse('2028-02-28 10:00', 'America/Guayaquil'));
    expect(array_column(cumpleanosDeHoy($this->usuarioAna)->json('datos.cumpleaneros'), 'id'))
        ->toBe([$del28->id]);

    $this->travelTo(Carbon::parse('2028-02-29 10:00', 'America/Guayaquil'));
    expect(array_column(cumpleanosDeHoy($this->usuarioAna)->json('datos.cumpleaneros'), 'id'))
        ->toBe([$bisiesto->id]);
});

test('una cuenta sin ficha ve la lista y no tiene cumpleaños', function () {
    $datos = cumpleanosDeHoy(usuarioParaCumpleanos(null))->assertOk()->json('datos');

    expect($datos['es_mi_cumpleanos'])->toBeFalse()
        ->and($datos['cumpleaneros'])->toHaveCount(2);
});

test('sin acceso al autoservicio no la ve', function () {
    $sinRol = User::factory()->create(['servidor_id' => $this->luis->id]);

    cumpleanosDeHoy($sinRol)->assertForbidden();
});

test('sin sesión no responde', function () {
    $this->getJson('/api/v1/autoservicio/cumpleanos-de-hoy')->assertUnauthorized();
});
