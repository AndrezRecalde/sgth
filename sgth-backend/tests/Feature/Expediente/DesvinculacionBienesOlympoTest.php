<?php

use App\Enums\EstadoAccionPersonal;
use App\Enums\SubtipoMovimientoPersonal;
use App\Enums\TipoMovimientoPersonal;
use App\Models\Expediente\ContratoServidor;
use App\Models\Expediente\Desvinculacion;
use App\Models\Expediente\MovimientoPersonal;
use App\Models\Expediente\Servidor;
use App\Models\InventarioTi\AsignacionBien;
use App\Models\InventarioTi\BienInformatico;
use App\Models\InventarioTi\Marca;
use App\Models\InventarioTi\TipoBien;
use App\Models\User;
use App\Services\Expediente\MovimientoPersonalStateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

/*
| Los bienes de Olympo en la salida del servidor (docs/diseno-bienes-olympo.md,
| 5.3): el paso «Devolución de los bienes» lee también lo que Olympo tiene a su
| nombre, y Talento Humano ve un aviso al preparar la cesación (D8).
|
| El Olympo de prueba está en tests/Support/OlympoFixtures.php. Sin él, la
| conexión no está configurada (phpunit.xml), como en el CI.
*/

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    foreach (['admin-uath', 'asistente-uath', 'tecnico-dtic'] as $rol) {
        Role::firstOrCreate(['name' => $rol, 'guard_name' => 'sanctum']);
    }
    permisosDeAccionesPersonal();
    $this->travelTo(Carbon::parse('2026-12-02 10:00'));

    $this->director = User::factory()->create();
    $this->director->assignRole('admin-uath');
    $this->actingAs($this->director, 'sanctum');

    $unidad = unidadDePrueba(['nombre' => 'Dirección de Obras']);
    $puesto = puestoDePrueba($unidad, 'Analista', ['plazas' => 10]);
    $estados = app(MovimientoPersonalStateService::class);

    $this->contador = 0;
    $this->conOlympo = false;

    /** Un servidor con nombramiento que sale hoy por renuncia. */
    $this->saleHoy = function (string $cedula) use ($unidad, $puesto, $estados): array {
        $servidor = Servidor::create([
            'cedula' => $cedula, 'nombre' => 'Ana', 'apellido' => 'Cortez'.(++$this->contador), 'regimen_laboral' => 'losep',
            'fecha_ingreso_institucion' => '2018-01-02', 'puesto_id' => $puesto->id, 'unidad_administrativa_id' => $unidad->id,
        ]);
        ContratoServidor::create([
            'servidor_id' => $servidor->id, 'tipo_nombramiento' => 'nombramiento_permanente',
            'unidad_administrativa_id' => $unidad->id, 'puesto_id' => $puesto->id,
            'fecha_inicio' => '2018-01-02', 'estado' => 'vigente', 'remuneracion' => 1000,
        ]);
        $cesacion = MovimientoPersonal::create([
            'servidor_id' => $servidor->id, 'tipo_movimiento' => TipoMovimientoPersonal::CESACION_FUNCIONES->value,
            'subtipo_movimiento' => SubtipoMovimientoPersonal::RENUNCIA->value, 'estado' => EstadoAccionPersonal::SUSCRITA,
            'descripcion' => 'Cesación de prueba.', 'fecha_efectiva' => now()->toDateString(), 'requiere_dictamen_medico' => false,
        ]);
        $estados->transicionar($cesacion, EstadoAccionPersonal::REGISTRADA);

        return [$servidor, Desvinculacion::where('movimiento_cierre_id', $cesacion->id)->sole()];
    };

    $this->pasoDeBienes = fn (Desvinculacion $d) => collect($this->getJson("/api/v1/expediente/desvinculaciones/{$d->id}")
        ->assertOk()->json('datos.pasos'))->firstWhere('paso', 'bienes');

    /** Un equipo del Inventario TI a su cargo. */
    $this->equipoTic = fn (Servidor $servidor, string $codigo) => AsignacionBien::create([
        'servidor_id' => $servidor->id, 'fecha_asignacion' => '2024-02-01', 'estado' => 'activa',
        'bien_informatico_id' => BienInformatico::create([
            'codigo_institucional' => $codigo, 'codigo_qr' => "{$codigo}-QR", 'modelo' => 'ProDesk',
            'tipo_bien_id' => TipoBien::create(['nombre' => 'Computador'])->id, 'marca_id' => Marca::create(['nombre' => 'HP'])->id,
        ])->id,
    ]);

    /** Olympo, con la empleada de esa cédula. Devuelve su id. */
    $this->olympoCon = function (string $cedula): int {
        crearOlympoDePrueba();
        $this->conOlympo = true;

        return olympoDePrueba()->table('hr_employee')->insertGetId(['name' => 'CORTEZ ANA', 'identification_id' => $cedula]);
    };
});

afterEach(function () {
    if ($this->conOlympo) {
        borrarOlympoDePrueba();
    }
});

// ── El paso de los bienes ────────────────────────────────────────────────────

test('el paso lista lo que Olympo tiene a su nombre, y un equipo en los dos registros sale una vez', function () {
    [$servidor, $desvinculacion] = ($this->saleHoy)('0801111111');
    $ana = ($this->olympoCon)('0801111111');
    bienOlympoDePrueba(['codigo' => '000397', 'codigo_anterior' => '003-01-022-03636', 'nombre' => 'SILLA', 'custodio' => $ana]);
    bienOlympoDePrueba(['codigo' => '001774', 'nombre' => 'COMPUTADOR', 'categoria' => 'EQUIPOS INFORMÁTICOS', 'custodio' => $ana]);
    // El mismo computador, en TIC sin los ceros.
    $asignacion = ($this->equipoTic)($servidor, '1774');

    $paso = ($this->pasoDeBienes)($desvinculacion);

    expect($paso['estado'])->toBe('pendiente')
        ->and($paso['responsable'])->toBe('TIC (equipos) y Activos Fijos y Bodega (en Olympo)')
        ->and($paso['detalle'])->toBe('Tiene 1 bien a su cargo en el Inventario TI y 1 bien en el registro de Activos Fijos y Bodega.')
        ->and($paso['olympo'])->toBe('consultado')
        ->and(collect($paso['bienes'])->pluck('codigo')->all())->toBe(['1774'])
        ->and($paso['bienes_olympo'])->toBe([
            ['codigo' => '000397', 'codigo_anterior' => '003-01-022-03636', 'nombre' => 'SILLA', 'categoria' => 'MOBILIARIOS'],
        ]);

    // TIC lo recibe, pero en Olympo sigue a su nombre: ahora sale como de Olympo.
    $this->postJson("/api/v1/expediente/desvinculaciones/{$desvinculacion->id}/bienes/{$asignacion->id}/devolver", [
        'fecha_devolucion' => '2026-12-02',
    ])->assertOk();

    $paso = ($this->pasoDeBienes)($desvinculacion);
    expect($paso['bienes'])->toBe([])
        ->and(collect($paso['bienes_olympo'])->pluck('codigo')->all())->toBe(['000397', '001774'])
        ->and($paso['detalle'])->toBe('Tiene 2 bienes en el registro de Activos Fijos y Bodega.');

    // Activos Fijos y Bodega registra los traspasos en Olympo.
    olympoDePrueba()->table('asset_employee')->where('employee_id', $ana)->delete();

    $paso = ($this->pasoDeBienes)($desvinculacion);
    expect($paso['estado'])->toBe('hecho')
        ->and($paso['detalle'])->toBe('No tiene bienes a su cargo en el Inventario TI ni en el registro de Activos Fijos y Bodega, ni equipos prestados.');
});

test('si Olympo no responde, el paso queda pendiente y la bandeja no se cae', function () {
    [, $desvinculacion] = ($this->saleHoy)('0801111111');
    ($this->olympoCon)('0801111111');
    apagarOlympoDePrueba();

    $this->getJson('/api/v1/expediente/desvinculaciones')->assertOk()
        ->assertJsonPath('datos.data.0.id', $desvinculacion->id);

    $paso = ($this->pasoDeBienes)($desvinculacion);
    expect($paso['estado'])->toBe('pendiente')
        ->and($paso['olympo'])->toBe('no_responde')
        ->and($paso['detalle'])->toBe('No tiene bienes del Inventario TI ni equipos prestados. '
            .'No se pudo consultar el registro de Activos Fijos y Bodega (Olympo): el paso sigue pendiente hasta que responda.')
        ->and($desvinculacion->fresh()->estado)->toBe(Desvinculacion::ABIERTA);

    // Para que afterEach pueda borrar el esquema.
    crearOlympoDePrueba();
});

test('la bandeja le pregunta a Olympo una sola vez por todas las salidas', function () {
    ($this->olympoCon)('0801111111');
    foreach (['0801111111', '0802222222', '0803333333'] as $cedula) {
        ($this->saleHoy)($cedula);
    }

    $consultas = 0;
    DB::listen(function ($consulta) use (&$consultas) {
        if ($consulta->connectionName === 'olympo') {
            $consultas++;
        }
    });

    $this->getJson('/api/v1/expediente/desvinculaciones')->assertOk()->assertJsonCount(3, 'datos.data');

    expect($consultas)->toBe(1);
});

test('sin conexión con Olympo no se le pregunta, y el paso lo dice', function () {
    [, $desvinculacion] = ($this->saleHoy)('0801111111');

    $paso = ($this->pasoDeBienes)($desvinculacion);

    expect($paso['estado'])->toBe('hecho')
        ->and($paso['olympo'])->toBe('sin_conexion')
        ->and($paso['detalle'])->toBe('No tiene bienes a su cargo en el Inventario TI ni equipos prestados. '
            .'El registro de Activos Fijos y Bodega no está conectado: no se revisó.');
});

// ── El aviso antes de la cesación (D8) ───────────────────────────────────────

test('el aviso antes de la cesación cuenta lo de cada registro, sin repetir', function () {
    [$servidor] = ($this->saleHoy)('0801111111');
    $ana = ($this->olympoCon)('0801111111');
    bienOlympoDePrueba(['codigo' => '000397', 'custodio' => $ana]);
    bienOlympoDePrueba(['codigo' => '001774', 'custodio' => $ana]);
    ($this->equipoTic)($servidor, '1774');

    $this->getJson("/api/v1/expediente/servidores/{$servidor->id}/bienes-a-cargo")->assertOk()
        ->assertJsonPath('datos', ['tic' => 1, 'prestamos' => 0, 'olympo' => 1, 'olympo_conectado' => true]);

    apagarOlympoDePrueba();
    $this->getJson("/api/v1/expediente/servidores/{$servidor->id}/bienes-a-cargo")->assertOk()
        ->assertJsonPath('datos.olympo', null)
        ->assertJsonPath('datos.tic', 1);

    crearOlympoDePrueba();
});

test('el aviso lo ve quien prepara o registra acciones de personal, nadie más', function () {
    [$servidor] = ($this->saleHoy)('0801111111');
    $raso = User::factory()->create();

    $this->actingAs($raso, 'sanctum')
        ->getJson("/api/v1/expediente/servidores/{$servidor->id}/bienes-a-cargo")
        ->assertForbidden();
});
