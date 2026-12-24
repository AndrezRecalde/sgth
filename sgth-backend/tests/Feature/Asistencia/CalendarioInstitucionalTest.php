<?php

/*
| El calendario que usan los plazos (docs/diseno-feriados.md, 6.2 y 6.3): el
| año guardado o, si no lo está, el que propone la ley. Y la conversión de los
| datos que había.
*/

use App\Enums\TipoDiaNoLaborable;
use App\Models\Asistencia\CalendarioFeriados;
use App\Models\Asistencia\DiaNoLaborable;
use App\Models\Asistencia\FeriadoInstitucional;
use App\Services\Asistencia\ConteoDeVacaciones;
use App\Services\Asistencia\Feriados\CalendarioInstitucional;
use App\Services\Helpdesk\Sla\CalendarioHabil;
use Carbon\Carbon;
use Database\Seeders\FeriadoInstitucionalSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    $this->esFeriado = fn (string $fecha): bool => app(CalendarioInstitucional::class)->esFeriado(Carbon::parse($fecha));

    /** Los días de un año guardado: nombre, tipo, fecha, descanso y norma. */
    $this->guardados = fn (int $anio): array => CalendarioFeriados::where('anio', $anio)->sole()->dias
        ->map(fn (DiaNoLaborable $d) => [$d->nombre, $d->tipo->value, $d->fecha->toDateString(), $d->fecha_descanso->toDateString(), $d->norma])
        ->all();
});

// ── El cálculo ──────────────────────────────────────────────────

it('un año sin guardar usa los días de la ley, sin que nadie los cargue', function () {
    $this->seed(FeriadoInstitucionalSeeder::class);

    expect(CalendarioFeriados::where('anio', 2027)->exists())->toBeFalse()
        // Carnaval no se cargó, y ya cuenta.
        ->and(($this->esFeriado)('2027-02-08'))->toBeTrue()
        ->and(($this->esFeriado)('2027-02-09'))->toBeTrue()
        // El 10 de agosto cae martes: se descansa el lunes 9 y el martes se trabaja.
        ->and(($this->esFeriado)('2027-08-09'))->toBeTrue()
        ->and(($this->esFeriado)('2027-08-10'))->toBeFalse();
});

it('el Año Nuevo de 2028 se descansa el 31 de diciembre de 2027', function () {
    $this->seed(FeriadoInstitucionalSeeder::class);

    expect(($this->esFeriado)('2027-12-31'))->toBeTrue()
        // Un plazo que cruza los dos viernes: 23, lunes 27, 28, 29, 30 y lunes 3.
        ->and(app(CalendarioHabil::class)->sumarDias(Carbon::parse('2027-12-22'), 6)->toDateString())->toBe('2028-01-03');
});

it('un año guardado manda sobre la ley, y cambiar el catálogo no lo altera', function () {
    $this->seed(FeriadoInstitucionalSeeder::class);
    $calendario = app(CalendarioInstitucional::class)->guardar(2027);

    // El decreto se aparta de la regla: el 10 de agosto se descansa el martes.
    $calendario->dias()->where('fecha', '2027-08-10')->sole()->update(['fecha_descanso' => '2027-08-10']);
    expect(($this->esFeriado)('2027-08-10'))->toBeTrue()
        ->and(($this->esFeriado)('2027-08-09'))->toBeFalse();

    // Un feriado nuevo en el catálogo entra en 2028, no en 2027.
    FeriadoInstitucional::create(['mes' => 7, 'dia' => 5, 'descripcion' => 'Nuevo', 'es_nacional' => false]);
    expect(($this->esFeriado)('2027-07-05'))->toBeFalse()
        ->and(($this->esFeriado)('2028-07-05'))->toBeTrue();
});

it('guardar un año dos veces no lo duplica', function () {
    $this->seed(FeriadoInstitucionalSeeder::class);

    $primero = app(CalendarioInstitucional::class)->guardar(2027);
    $segundo = app(CalendarioInstitucional::class)->guardar(2027);

    expect($segundo->id)->toBe($primero->id)
        ->and($primero->dias()->count())->toBe(12);
});

it('la suspensión de la jornada cuenta como día no hábil', function () {
    $this->seed(FeriadoInstitucionalSeeder::class);

    // Del jueves 19 al lunes 23: el viernes 20 se suspendió.
    expect(($this->esFeriado)('2026-11-20'))->toBeTrue()
        ->and(app(ConteoDeVacaciones::class)->retorno(Carbon::parse('2026-11-19'))->toDateString())->toBe('2026-11-23');
});

it('lee las tablas una vez, y otra solo si cambian', function () {
    $this->seed(FeriadoInstitucionalSeeder::class);
    app()->forgetScopedInstances();

    $consultas = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        foreach (['2026-05-25', '2027-02-08', '2028-08-11', '2027-12-31'] as $fecha) {
            ($this->esFeriado)($fecha);
        }

        return count(DB::getQueryLog());
    };

    // El catálogo, los calendarios y sus días.
    expect($consultas())->toBe(3)->and($consultas())->toBe(0);

    CalendarioFeriados::where('anio', 2026)->sole()->update(['norma' => 'Decreto Ejecutivo 1']);
    expect($consultas())->toBe(3);
});

// ── Los datos ───────────────────────────────────────────────────

it('la migración convierte lo que había y guarda 2026 con sus días reales', function () {
    $migracion = require database_path('migrations/2027_02_03_000000_calendario_de_feriados.php');
    $migracion->down();
    DB::table('feriados_institucionales')->insert([
        ['mes' => 1, 'dia' => 1, 'fecha' => null, 'descripcion' => 'Año Nuevo', 'es_movil' => false],
        ['mes' => 5, 'dia' => 1, 'fecha' => null, 'descripcion' => 'Día del Trabajo', 'es_movil' => false],
        ['mes' => 5, 'dia' => 24, 'fecha' => null, 'descripcion' => 'Batalla de Pichincha', 'es_movil' => false],
        ['mes' => 8, 'dia' => 10, 'fecha' => null, 'descripcion' => 'Primer Grito de Independencia', 'es_movil' => false],
        ['mes' => 10, 'dia' => 9, 'fecha' => null, 'descripcion' => 'Independencia de Guayaquil', 'es_movil' => false],
        ['mes' => 11, 'dia' => 2, 'fecha' => null, 'descripcion' => 'Día de los Difuntos', 'es_movil' => false],
        ['mes' => 11, 'dia' => 3, 'fecha' => null, 'descripcion' => 'Independencia de Cuenca', 'es_movil' => false],
        ['mes' => 12, 'dia' => 25, 'fecha' => null, 'descripcion' => 'Navidad', 'es_movil' => false],
        ['mes' => null, 'dia' => null, 'fecha' => '2026-02-16', 'descripcion' => 'Carnaval - Lunes', 'es_movil' => true],
        ['mes' => null, 'dia' => null, 'fecha' => '2026-02-17', 'descripcion' => 'Carnaval - Martes', 'es_movil' => true],
        ['mes' => null, 'dia' => null, 'fecha' => '2026-04-03', 'descripcion' => 'Viernes Santo 2026', 'es_movil' => true],
        // Lo que habría dejado el comando que se retira.
        ['mes' => null, 'dia' => null, 'fecha' => '2027-02-08', 'descripcion' => 'Carnaval - Lunes 2027', 'es_movil' => true],
    ]);
    $migracion->up();
    app()->forgetScopedInstances();

    $catalogo = fn () => FeriadoInstitucional::orderBy('mes')->orderBy('dia')->orderBy('dias_desde_pascua')
        ->get(['mes', 'dia', 'dias_desde_pascua', 'traslado', 'descripcion', 'es_nacional'])->toArray();
    $migrado = ['catalogo' => $catalogo(), 'anio2026' => ($this->guardados)(2026)];

    expect($migrado['catalogo'])->toHaveCount(12)
        ->and($migrado['anio2026'])->toHaveCount(13)
        ->toContain(['Batalla de Pichincha', 'nacional', '2026-05-24', '2026-05-25', null])
        ->toContain(['Independencia de Esmeraldas', 'local', '2026-08-05', '2026-08-07', null])
        ->toContain(['Suspensión de la jornada laboral', 'suspension', '2026-11-20', '2026-11-20', 'Decreto Ejecutivo 507'])
        ->and(DiaNoLaborable::whereNull('feriado_id')->sole()->tipo)->toBe(TipoDiaNoLaborable::SUSPENSION)
        ->and(($this->esFeriado)('2027-02-08'))->toBeTrue();

    // Una base nueva queda igual que una convertida.
    CalendarioFeriados::query()->delete();
    FeriadoInstitucional::query()->delete();
    $this->seed(FeriadoInstitucionalSeeder::class);
    expect(['catalogo' => $catalogo(), 'anio2026' => ($this->guardados)(2026)])->toEqual($migrado);
});

it('la migración se detiene si hay un día que no sabe convertir', function () {
    $migracion = require database_path('migrations/2027_02_03_000000_calendario_de_feriados.php');
    $migracion->down();
    DB::table('feriados_institucionales')->insert([
        'fecha' => '2026-11-20', 'descripcion' => 'Puente de noviembre', 'es_movil' => true,
    ]);

    expect(fn () => $migracion->up())->toThrow(RuntimeException::class, 'Puente de noviembre (2026-11-20');
});

it('con la tabla vacía la migración no carga nada', function () {
    expect(FeriadoInstitucional::count())->toBe(0)
        ->and(CalendarioFeriados::count())->toBe(0);
});

it('sembrar dos veces no duplica ni pisa lo corregido', function () {
    $this->seed(FeriadoInstitucionalSeeder::class);
    FeriadoInstitucional::where(['mes' => 8, 'dia' => 5])->sole()->update(['descripcion' => 'Corregido']);

    $this->seed(FeriadoInstitucionalSeeder::class);

    expect(FeriadoInstitucional::count())->toBe(12)
        ->and(FeriadoInstitucional::where(['mes' => 8, 'dia' => 5])->sole()->descripcion)->toBe('Corregido')
        ->and(DiaNoLaborable::count())->toBe(13);
});
