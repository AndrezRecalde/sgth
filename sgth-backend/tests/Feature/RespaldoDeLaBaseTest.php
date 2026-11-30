<?php

/*
| `backup:base-datos` (hallazgo N2 de la prueba de Acciones de Personal):
| armaba la orden como una cadena de shell POSIX —`PGPASSWORD="…" pg_dump … |
| gzip > archivo`— y en Windows no corría. Ahora va como lista de argumentos,
| sin shell, con la contraseña en el entorno y comprimiendo `pg_dump` mismo.
|
| Lo que se comprueba aquí es la forma de la orden y qué pasa cuando falla, que
| es donde estaba el daño: `exec()` se quedaba solo con la salida estándar y el
| motivo real se perdía.
*/

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

uses(TestCase::class);

/** El nombre que le toca al respaldo con el reloj parado en el `beforeEach`. */
function rutaDelRespaldoDePrueba(): string
{
    return storage_path('app/backups').DIRECTORY_SEPARATOR.'sgth_backup_2026-11-29_02-00.sql.gz';
}

beforeEach(function () {
    Carbon::setTestNow('2026-11-29 02:00:00');

    $this->directorio = storage_path('app/backups');
    if (! File::exists($this->directorio)) {
        File::makeDirectory($this->directorio, 0755, true);
    }

    // Lo que esta prueba deja en la carpeta, para poder quitarlo después sin
    // tocar nada de quien la ejecute.
    $this->mios = [
        rutaDelRespaldoDePrueba(),
        $this->directorio.DIRECTORY_SEPARATOR.'sgth_backup_2000-01-01_00-00.sql.gz',
        $this->directorio.DIRECTORY_SEPARATOR.'respaldo_ajeno_de_prueba.sql',
    ];
    foreach ($this->mios as $archivo) {
        File::delete($archivo);
    }
});

afterEach(function () {
    foreach ($this->mios ?? [] as $archivo) {
        File::delete($archivo);
    }
    Carbon::setTestNow();
});

it('pasa la orden como lista de argumentos y la contraseña por el entorno, no por la línea de comandos', function () {
    Process::fake();
    config(['database.connections.pgsql.password' => 'clave"con#comillas']);

    $this->artisan('backup:base-datos');

    Process::assertRan(function ($proceso) {
        expect($proceso->command)->toBeArray();

        $orden = implode(' ', $proceso->command);

        // Nada de shell: ni tubería, ni redirección, ni prefijo de variable.
        expect($orden)->not->toContain('|')
            ->and($orden)->not->toContain('>')
            ->and($orden)->not->toContain('PGPASSWORD')
            ->and($orden)->not->toContain('clave"con#comillas');

        // La contraseña va en el entorno del proceso.
        expect($proceso->environment)->toHaveKey('PGPASSWORD')
            ->and($proceso->environment['PGPASSWORD'])->toBe('clave"con#comillas');

        return true;
    });
});

it('comprime con pg_dump, sin gzip, y no se queda esperando una contraseña', function () {
    Process::fake();

    $this->artisan('backup:base-datos');

    Process::assertRan(function ($proceso) {
        $orden = implode(' ', $proceso->command);

        expect($orden)->toContain('--compress=9')
            ->and($orden)->not->toContain('gzip')
            ->and($orden)->toContain('--no-password')
            ->and($orden)->toContain('--file='.rutaDelRespaldoDePrueba());

        return true;
    });
});

it('usa el ejecutable que indica la configuración, para una máquina donde pg_dump no está en el PATH', function () {
    Process::fake();
    config(['backup.pg_dump' => 'C:\Program Files\PostgreSQL\18\bin\pg_dump.exe']);

    $this->artisan('backup:base-datos');

    Process::assertRan(fn ($proceso) => $proceso->command[0] === 'C:\Program Files\PostgreSQL\18\bin\pg_dump.exe');
});

it('cuando pg_dump falla, enseña y registra el motivo que él dio', function () {
    Log::spy();
    Process::fake([
        '*' => Process::result(
            output: '',
            errorOutput: 'pg_dump: error: aborting because of server version mismatch',
            exitCode: 1,
        ),
    ]);

    $this->artisan('backup:base-datos')
        ->expectsOutputToContain('aborting because of server version mismatch')
        ->expectsOutputToContain('PG_DUMP_PATH')
        ->assertFailed();

    Log::shouldHaveReceived('error')
        ->withArgs(fn (string $mensaje) => str_contains($mensaje, 'server version mismatch'))
        ->once();
});

it('no da por bueno un archivo vacío, y lo borra', function () {
    // El proceso dice que salió bien pero no escribió nada: así se veía el
    // respaldo roto que alguien podría tomar por válido.
    File::put(rutaDelRespaldoDePrueba(), '');
    Process::fake();

    $this->artisan('backup:base-datos')->assertFailed();

    expect(File::exists(rutaDelRespaldoDePrueba()))->toBeFalse();
});

it('al limpiar solo borra sus propios respaldos, no lo que alguien dejó en la carpeta', function () {
    $viejoSuyo = $this->directorio.DIRECTORY_SEPARATOR.'sgth_backup_2000-01-01_00-00.sql.gz';
    $ajeno = $this->directorio.DIRECTORY_SEPARATOR.'respaldo_ajeno_de_prueba.sql';

    File::put($viejoSuyo, 'respaldo viejo');
    File::put($ajeno, 'el volcado que alguien tomó antes de una prueba');
    touch($viejoSuyo, now()->subDays(90)->getTimestamp());
    touch($ajeno, now()->subDays(90)->getTimestamp());

    // Un volcado que sí salió bien: es lo que dispara la limpieza.
    File::put(rutaDelRespaldoDePrueba(), 'volcado de hoy');
    Process::fake();

    $this->artisan('backup:base-datos')->assertSuccessful();

    expect(File::exists($viejoSuyo))->toBeFalse()
        ->and(File::exists($ajeno))->toBeTrue();
});
