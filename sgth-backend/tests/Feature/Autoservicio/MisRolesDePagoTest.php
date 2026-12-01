<?php

use App\Enums\RegimenLaboral;
use App\Models\Expediente\Servidor;
use App\Models\User;
use Database\Seeders\RolPermisoSeeder;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

/*
| «Mis roles de pago» del Portal: los roles que Financiero cerró en Olympo
| (docs/analisis-rol-de-pago-olympo.md).
|
| El CI no llega a Olympo. La conexión `olympo` apunta a la base de pruebas, a
| un esquema propio donde se crean las tablas del rol con solo las columnas que
| el SGTH lee: las mismas que database/olympo/usuario_sgth_lectura.sql le deja
| leer a `sgth_lectura`. El esquema se crea y se borra en cada prueba, porque
| esa conexión no entra en la transacción de RefreshDatabase.
*/

uses(Tests\TestCase::class, RefreshDatabase::class);

function olympoDePrueba(): ConnectionInterface
{
    return DB::connection('olympo');
}

function crearOlympoDePrueba(): void
{
    config(['database.connections.olympo' => array_merge(
        config('database.connections.pgsql'),
        ['search_path' => 'olympo_pruebas'],
    )]);
    DB::purge('olympo');

    $olympo = olympoDePrueba();
    $olympo->statement('drop schema if exists olympo_pruebas cascade');
    $olympo->statement('create schema olympo_pruebas');

    foreach ([
        'hr_employee (id serial primary key, name varchar, identification_id varchar, passport_id varchar, work_email varchar)',
        'res_company (id serial primary key, name varchar)',
        'hr_department (id serial primary key, complete_name varchar)',
        'hr_job (id serial primary key, name varchar)',
        'hr_contract (id serial primary key, date_admission_institution date)',
        'base_element (id serial primary key, code varchar, name varchar)',
        'account_period (id serial primary key, date_start date, date_stop date)',
        'hr_payslip_run (id serial primary key, payroll_type_id int, period_id int, notes varchar)',
        'hr_payslip (id serial primary key, employee_id int, payslip_run_id int, state varchar, company_id int, department_id int, job_id int, contract_id int)',
        'hr_salary_rule_category (id serial primary key, category_type varchar)',
        'hr_salary_rule (id serial primary key, name varchar, category_id int, appears_on_confidential boolean)',
        'hr_payslip_line (id serial primary key, slip_id int, salary_rule_id int, sequence int, total numeric)',
    ] as $tabla) {
        $olympo->statement("create table olympo_pruebas.{$tabla}");
    }
}

/**
 * Las reglas de un rol de Olympo, con su categoría y si salen en el PDF.
 * Devuelve el id de cada una por su nombre corto.
 *
 * @return array<string, int>
 */
function reglasOlympoDePrueba(): array
{
    $olympo = olympoDePrueba();
    $categoria = fn (string $tipo) => $olympo->table('hr_salary_rule_category')->insertGetId(['category_type' => $tipo]);
    $regla = fn (string $nombre, int $categoriaId, bool $imprime) => $olympo->table('hr_salary_rule')
        ->insertGetId(['name' => $nombre, 'category_id' => $categoriaId, 'appears_on_confidential' => $imprime]);

    $ingresoIess = $categoria('input_iess_ir');
    $ingreso = $categoria('input');
    $descuento = $categoria('out');
    $descuentoIr = $categoria('out_ir');
    $total = $categoria('net');
    $base = $categoria('otr');
    $provision = $categoria('prv');

    return [
        'rmu'             => $regla('Remuneración Unificada', $ingresoIess, true),
        'horas_extras'    => $regla('Horas Extras 25%', $ingresoIess, true),
        'patronal_in'     => $regla('Aporte Patronal', $ingreso, false),
        'patronal_out'    => $regla('Aporte Patronal Iess', $descuento, false),
        'aporte_personal' => $regla('Aporte Personal Iess', $descuentoIr, true),
        'asociacion'      => $regla('Asociación de Empleados', $descuento, true),
        'multas'          => $regla('Multas por Inasistencia', $descuento, true),
        'total_ingresos'  => $regla('Total de ingresos', $total, true),
        'base_iess'       => $regla('Base Iess', $base, false),
        'fondos_reserva'  => $regla('Fondos de Reserva Mensual', $ingreso, true),
        'decimo_tercero'  => $regla('Decimo Tercer Sueldo Provision', $provision, true),
    ];
}

/**
 * Un rol de pago en Olympo. `lineas` va en el orden de impresión:
 * [nombre corto de la regla => valor].
 */
function rolOlympoDePrueba(object $prueba, array $datos): int
{
    $olympo = olympoDePrueba();
    $desde = $datos['mes'].'-01';

    $periodo = $olympo->table('account_period')->insertGetId([
        'date_start' => $desde,
        'date_stop'  => date('Y-m-t', strtotime($desde)),
    ]);
    $lote = $olympo->table('hr_payslip_run')->insertGetId([
        'payroll_type_id' => $prueba->tiposOlympo[$datos['tipo'] ?? 'NM'],
        'period_id'       => $periodo,
        'notes'           => $datos['observacion'] ?? null,
    ]);
    $rol = $olympo->table('hr_payslip')->insertGetId([
        'employee_id'    => $datos['empleado'] ?? $prueba->empleadoOlympo,
        'payslip_run_id' => $lote,
        'state'          => $datos['estado'] ?? 'done',
        'company_id'     => $prueba->institucionOlympo,
        'department_id'  => $datos['departamento'] ?? null,
        'job_id'         => $datos['cargo'] ?? null,
        'contract_id'    => $datos['contrato'] ?? null,
    ]);

    $secuencia = 1000;
    foreach ($datos['lineas'] ?? [] as $regla => $valor) {
        $olympo->table('hr_payslip_line')->insert([
            'slip_id' => $rol, 'salary_rule_id' => $prueba->reglasOlympo[$regla],
            'sequence' => $secuencia++, 'total' => $valor,
        ]);
    }

    return $rol;
}

/** Las líneas de un rol mensual como el de octubre: 1212 de ingresos, 274.25 de descuentos. */
function lineasMensualesOlympoDePrueba(): array
{
    return [
        'rmu'             => 1212,
        'horas_extras'    => 0,          // en cero: no sale
        'base_iess'       => 1212,       // base de cálculo: no sale
        'patronal_in'     => 141.20,     // aporte patronal: no sale
        'total_ingresos'  => 1353.20,    // total de Olympo: no sale
        'patronal_out'    => 141.20,
        'aporte_personal' => 138.77,
        'asociacion'      => 135.00,
        'multas'          => 0.48,
    ];
}

function usuarioDelPortalOlympo(?Servidor $servidor, string $rol = 'servidor'): User
{
    $usuario = User::factory()->create(['servidor_id' => $servidor?->id]);
    $usuario->assignRole($rol);

    return $usuario;
}

beforeEach(function () {
    $this->seed(RolPermisoSeeder::class);
    $this->travelTo(now()->setDate(2026, 11, 15));

    crearOlympoDePrueba();
    $olympo = olympoDePrueba();

    $this->institucionOlympo = $olympo->table('res_company')
        ->insertGetId(['name' => 'GOBIERNO AUTONOMO DESCENTRALIZADO DE LA PROVINCIA DE ESMERALDAS']);
    $this->tiposOlympo = [];
    foreach (['NM' => 'Mensual', 'EX' => 'Extra Rol', 'PR' => 'Provisión', 'PPR' => 'Pago Provisión', 'LQ' => 'Liquidación'] as $codigo => $nombre) {
        $this->tiposOlympo[$codigo] = $olympo->table('base_element')->insertGetId(['code' => $codigo, 'name' => $nombre]);
    }
    $this->reglasOlympo = reglasOlympoDePrueba();

    $this->empleadoOlympo = $olympo->table('hr_employee')->insertGetId([
        'name' => 'CORTEZ VALENCIA ANA LUCIA', 'identification_id' => '0801111111', 'work_email' => 'acortez@gadpe.gob.ec',
    ]);
    $this->otroEmpleadoOlympo = $olympo->table('hr_employee')->insertGetId([
        'name' => 'PEREZ QUIÑONEZ LUIS', 'identification_id' => '0802222222',
    ]);

    $this->ana = Servidor::create([
        'cedula' => '0801111111', 'nombre' => 'Ana', 'apellido' => 'Cortez',
        'regimen_laboral' => RegimenLaboral::LOSEP, 'estado' => true,
    ]);
    $this->usuario = usuarioDelPortalOlympo($this->ana);
});

afterEach(function () {
    olympoDePrueba()->statement('drop schema if exists olympo_pruebas cascade');
    DB::purge('olympo');
});

// ── El listado ───────────────────────────────────────────────────────────────

test('lista los roles del mes con los totales de lo que imprime el PDF', function () {
    // El Extra Rol se crea antes para comprobar que el Mensual va primero.
    $extra = rolOlympoDePrueba($this, ['mes' => '2026-10', 'tipo' => 'EX', 'lineas' => ['fondos_reserva' => 100.96]]);
    $octubre = rolOlympoDePrueba($this, ['mes' => '2026-10', 'lineas' => lineasMensualesOlympoDePrueba()]);
    rolOlympoDePrueba($this, ['mes' => '2026-09', 'lineas' => lineasMensualesOlympoDePrueba()]);

    $respuesta = $this->actingAs($this->usuario, 'sanctum')
        ->getJson('/api/v1/autoservicio/mis-roles-pago?mes=2026-10')
        ->assertOk()
        ->assertJsonPath('mensaje', 'Sus roles de pago de octubre de 2026.')
        ->assertJsonPath('datos.mes', '2026-10');

    // Solo los de octubre y, en el mes, el Mensual primero.
    expect(collect($respuesta->json('datos.roles'))->pluck('id')->all())->toBe([$octubre, $extra]);

    // Sin el aporte patronal, que Olympo suma como ingreso y como descuento.
    expect($respuesta->json('datos.roles.0'))->toBe([
        'id'               => $octubre,
        'tipo_codigo'      => 'NM',
        'tipo'             => 'Mensual',
        'periodo_desde'    => '2026-10-01',
        'periodo_hasta'    => '2026-10-31',
        'total_ingresos'   => '1212.00',
        'total_descuentos' => '274.25',
        'a_pagar'          => '937.75',
    ])->and($respuesta->json('datos.roles.1.a_pagar'))->toBe('100.96')
        ->and($respuesta->json('datos.roles.1.tipo'))->toBe('Extra Rol');
});

test('sin mes muestra el más reciente y lista los meses con roles desde 2024', function () {
    rolOlympoDePrueba($this, ['mes' => '2023-12', 'lineas' => ['rmu' => 1000]]);
    rolOlympoDePrueba($this, ['mes' => '2024-03', 'lineas' => ['rmu' => 1100]]);
    rolOlympoDePrueba($this, ['mes' => '2025-06', 'tipo' => 'EX', 'lineas' => ['fondos_reserva' => 100.96]]);
    $reciente = rolOlympoDePrueba($this, ['mes' => '2025-06', 'lineas' => ['rmu' => 1212]]);

    $this->actingAs($this->usuario, 'sanctum')
        ->getJson('/api/v1/autoservicio/mis-roles-pago')
        ->assertOk()
        // Un mes una sola vez, aunque tenga dos roles.
        ->assertJsonPath('datos.meses', ['2025-06', '2024-03'])
        ->assertJsonPath('datos.mes', '2025-06')
        ->assertJsonPath('datos.roles.0.id', $reciente);

    $this->actingAs($this->usuario, 'sanctum')
        ->getJson('/api/v1/autoservicio/mis-roles-pago?mes=2026-01')
        ->assertOk()
        ->assertJsonPath('datos.roles', [])
        ->assertJsonPath('mensaje', 'No tiene roles de pago de enero de 2026.');
});

test('solo muestra roles cerrados del Mensual, el Extra Rol y el Pago Provisión', function () {
    $mensual = rolOlympoDePrueba($this, ['mes' => '2026-03', 'lineas' => ['rmu' => 1212]]);
    $pago = rolOlympoDePrueba($this, ['mes' => '2026-03', 'tipo' => 'PPR', 'lineas' => ['decimo_tercero' => 482]]);
    rolOlympoDePrueba($this, ['mes' => '2026-03', 'tipo' => 'PR', 'lineas' => ['decimo_tercero' => 101]]);
    rolOlympoDePrueba($this, ['mes' => '2026-03', 'tipo' => 'LQ', 'lineas' => ['rmu' => 500]]);
    rolOlympoDePrueba($this, ['mes' => '2026-11', 'estado' => 'draft', 'lineas' => ['rmu' => 1212]]);
    // Y nunca los de otra persona.
    rolOlympoDePrueba($this, ['mes' => '2026-03', 'empleado' => $this->otroEmpleadoOlympo, 'lineas' => ['rmu' => 2000]]);

    $respuesta = $this->actingAs($this->usuario, 'sanctum')
        ->getJson('/api/v1/autoservicio/mis-roles-pago?mes=2026-03')
        ->assertOk()
        // Noviembre está en borrador: no entra ni en la lista de meses.
        ->assertJsonPath('datos.meses', ['2026-03']);

    expect(collect($respuesta->json('datos.roles'))->pluck('id')->all())->toBe([$mensual, $pago])
        ->and($respuesta->json('datos.roles.1.tipo'))->toBe('Pago Provisión')
        ->and($respuesta->json('datos.roles.1.total_ingresos'))->toBe('482.00');
});

test('sin expediente o sin roles en Olympo lo dice en vez de mostrar una lista vacía sin más', function () {
    $sinExpediente = usuarioDelPortalOlympo(null);

    $this->actingAs($sinExpediente, 'sanctum')
        ->getJson('/api/v1/autoservicio/mis-roles-pago')
        ->assertOk()
        ->assertJsonPath('datos', ['meses' => [], 'mes' => null, 'roles' => []])
        ->assertJsonPath('mensaje', 'Su usuario no está vinculado a un expediente.');

    $sinRoles = Servidor::create([
        'cedula' => '0803333333', 'nombre' => 'Rosa', 'apellido' => 'Mina',
        'regimen_laboral' => RegimenLaboral::LOSEP, 'estado' => true,
    ]);

    $this->actingAs(usuarioDelPortalOlympo($sinRoles), 'sanctum')
        ->getJson('/api/v1/autoservicio/mis-roles-pago')
        ->assertOk()
        ->assertJsonPath('datos', ['meses' => [], 'mes' => null, 'roles' => []])
        ->assertJsonPath('mensaje', 'No encontramos roles de pago para su cédula en el sistema financiero.');
});

test('el mes va como AAAA-MM, desde enero de 2024 y no futuro', function (string $mes) {
    $this->actingAs($this->usuario, 'sanctum')
        ->getJson("/api/v1/autoservicio/mis-roles-pago?mes={$mes}")
        ->assertStatus(422)
        ->assertJsonStructure(['errores' => ['mes']]);
})->with([
    'anterior a 2024' => '2023-12',
    'futuro'          => '2026-12',
    'sin mes'         => '2026',
    'mes 13'          => '2026-13',
    'texto'           => 'octubre',
]);

// ── El detalle ───────────────────────────────────────────────────────────────

test('el detalle trae el encabezado y las líneas tal como las imprime Olympo', function () {
    $olympo = olympoDePrueba();
    $unidad = $olympo->table('hr_department')->insertGetId(['complete_name' => 'PREFECTURA / GESTION DE TECNOLOGIA DE LA INFORMACION']);
    $cargo = $olympo->table('hr_job')->insertGetId(['name' => 'ANALISTA.']);
    $contrato = $olympo->table('hr_contract')->insertGetId(['date_admission_institution' => '2023-01-03']);

    $rol = rolOlympoDePrueba($this, [
        'mes' => '2026-10', 'departamento' => $unidad, 'cargo' => $cargo, 'contrato' => $contrato,
        'observacion' => '   ', 'lineas' => lineasMensualesOlympoDePrueba(),
    ]);

    $this->actingAs($this->usuario, 'sanctum')
        ->getJson("/api/v1/autoservicio/mis-roles-pago/{$rol}")
        ->assertOk()
        ->assertExactJson([
            'exito'   => true,
            'mensaje' => 'Su rol de pago.',
            'meta'    => null,
            'datos'   => [
                'id'               => $rol,
                'tipo_codigo'      => 'NM',
                'tipo'             => 'Mensual',
                'periodo_desde'    => '2026-10-01',
                'periodo_hasta'    => '2026-10-31',
                'institucion'      => 'GOBIERNO AUTONOMO DESCENTRALIZADO DE LA PROVINCIA DE ESMERALDAS',
                'servidor'         => 'CORTEZ VALENCIA ANA LUCIA',
                'identificacion'   => '0801111111',
                'correo'           => 'acortez@gadpe.gob.ec',
                'departamento'     => 'PREFECTURA / GESTION DE TECNOLOGIA DE LA INFORMACION',
                'cargo'            => 'ANALISTA.',
                'fecha_ingreso'    => '2023-01-03',
                'observacion'      => null,
                'lineas'           => [
                    ['concepto' => 'Remuneración Unificada', 'ingreso' => '1212.00', 'descuento' => null],
                    ['concepto' => 'Aporte Personal Iess', 'ingreso' => null, 'descuento' => '138.77'],
                    ['concepto' => 'Asociación de Empleados', 'ingreso' => null, 'descuento' => '135.00'],
                    ['concepto' => 'Multas por Inasistencia', 'ingreso' => null, 'descuento' => '0.48'],
                ],
                'total_ingresos'   => '1212.00',
                'total_descuentos' => '274.25',
                'a_pagar'          => '937.75',
            ],
        ]);
});

test('la unidad y el cargo son los del rol, no los de hoy', function () {
    $olympo = olympoDePrueba();
    $antes = rolOlympoDePrueba($this, [
        'mes' => '2025-01', 'lineas' => ['rmu' => 1000],
        'departamento' => $olympo->table('hr_department')->insertGetId(['complete_name' => 'PREFECTURA / GESTION FINANCIERA']),
        'cargo' => $olympo->table('hr_job')->insertGetId(['name' => 'ASISTENTE']),
    ]);
    rolOlympoDePrueba($this, [
        'mes' => '2026-01', 'lineas' => ['rmu' => 1212],
        'departamento' => $olympo->table('hr_department')->insertGetId(['complete_name' => 'PREFECTURA / GESTION DE TECNOLOGIA']),
        'cargo' => $olympo->table('hr_job')->insertGetId(['name' => 'ANALISTA.']),
    ]);

    $this->actingAs($this->usuario, 'sanctum')
        ->getJson("/api/v1/autoservicio/mis-roles-pago/{$antes}")
        ->assertOk()
        ->assertJsonPath('datos.departamento', 'PREFECTURA / GESTION FINANCIERA')
        ->assertJsonPath('datos.cargo', 'ASISTENTE');
});

test('un rol ajeno, sin cerrar, de provisión o que no existe responde 404, todos igual', function () {
    $ajeno = rolOlympoDePrueba($this, ['mes' => '2026-10', 'empleado' => $this->otroEmpleadoOlympo, 'lineas' => ['rmu' => 2000]]);
    $borrador = rolOlympoDePrueba($this, ['mes' => '2026-11', 'estado' => 'draft', 'lineas' => ['rmu' => 1212]]);
    $provision = rolOlympoDePrueba($this, ['mes' => '2026-10', 'tipo' => 'PR', 'lineas' => ['decimo_tercero' => 101]]);
    $antiguo = rolOlympoDePrueba($this, ['mes' => '2023-12', 'lineas' => ['rmu' => 1000]]);

    foreach ([$ajeno, $borrador, $provision, $antiguo, 999999] as $rol) {
        $this->actingAs($this->usuario, 'sanctum')
            ->getJson("/api/v1/autoservicio/mis-roles-pago/{$rol}")
            ->assertNotFound()
            ->assertJsonPath('mensaje', 'No encontramos ese rol de pago.');
    }
});

// ── El PDF ───────────────────────────────────────────────────────────────────

test('el PDF del rol se descarga con su nombre y cabe en una hoja', function () {
    $rol = rolOlympoDePrueba($this, ['mes' => '2026-10', 'lineas' => lineasMensualesOlympoDePrueba()]);

    $respuesta = $this->actingAs($this->usuario, 'sanctum')
        ->get("/api/v1/autoservicio/mis-roles-pago/{$rol}/pdf")
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');

    expect($respuesta->headers->get('content-disposition'))->toContain('rol-de-pago_2026-10_mensual.pdf')
        ->and(preg_match_all('/\/Type\s*\/Page[^s]/', $respuesta->getContent()))->toBe(1);
});

test('el PDF lleva lo mismo que la pantalla, sin el aporte patronal', function () {
    $rol = rolOlympoDePrueba($this, ['mes' => '2026-10', 'tipo' => 'NM', 'lineas' => lineasMensualesOlympoDePrueba()]);
    $detalle = app(\App\Services\Nomina\Olympo\RolesDePagoOlympo::class)->detalle('0801111111', $rol);

    $html = view('pdf.autoservicio.rol-de-pago', [
        'rol' => $detalle,
        ...app(\App\Contracts\Comunicacion\IdentidadInstitucionalServiceInterface::class)->paraDocumento(),
    ])->render();

    expect($html)->toContain('octubre de 2026')
        ->toContain('Mensual')
        ->toContain('CORTEZ VALENCIA ANA LUCIA')
        ->toContain('Remuneración Unificada')
        ->toContain('$ 1,212.00')
        ->toContain('$ 274.25')
        ->toContain('$ 937.75')
        ->toContain('Dirección Financiera')
        ->not->toContain('Aporte Patronal')
        ->not->toContain('Total de ingresos')
        ->not->toContain('Horas Extras');
});

test('un rol ajeno o sin cerrar no se descarga', function () {
    $ajeno = rolOlympoDePrueba($this, ['mes' => '2026-10', 'empleado' => $this->otroEmpleadoOlympo, 'lineas' => ['rmu' => 2000]]);
    $borrador = rolOlympoDePrueba($this, ['mes' => '2026-11', 'estado' => 'draft', 'lineas' => ['rmu' => 1212]]);

    foreach ([$ajeno, $borrador] as $rol) {
        $this->actingAs($this->usuario, 'sanctum')
            ->getJson("/api/v1/autoservicio/mis-roles-pago/{$rol}/pdf")
            ->assertNotFound()
            ->assertJsonPath('mensaje', 'No encontramos ese rol de pago.');
    }
});

// ── Acceso y fallas ──────────────────────────────────────────────────────────

test('sin acceso al Portal no ve roles de pago', function () {
    $luis = Servidor::create([
        'cedula' => '0802222222', 'nombre' => 'Luis', 'apellido' => 'Perez',
        'regimen_laboral' => RegimenLaboral::LOSEP, 'estado' => true,
    ]);
    $usuario = User::factory()->create(['servidor_id' => $luis->id]);
    $rol = rolOlympoDePrueba($this, ['mes' => '2026-10', 'empleado' => $this->otroEmpleadoOlympo, 'lineas' => ['rmu' => 1212]]);

    $this->actingAs($usuario, 'sanctum')->getJson('/api/v1/autoservicio/mis-roles-pago')->assertForbidden();
    $this->actingAs($usuario, 'sanctum')->getJson("/api/v1/autoservicio/mis-roles-pago/{$rol}")->assertForbidden();
    $this->actingAs($usuario, 'sanctum')->getJson("/api/v1/autoservicio/mis-roles-pago/{$rol}/pdf")->assertForbidden();
});

test('si Olympo no responde lo dice con un 503', function () {
    config(['database.connections.olympo.port' => 1]);
    DB::purge('olympo');

    $this->actingAs($this->usuario, 'sanctum')
        ->getJson('/api/v1/autoservicio/mis-roles-pago')
        ->assertStatus(503)
        ->assertJsonPath('mensaje', 'No se pudo consultar el sistema financiero (Olympo). Inténtelo más tarde.');

    // Para que afterEach pueda borrar el esquema.
    crearOlympoDePrueba();
});
