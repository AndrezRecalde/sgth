<?php

use App\Models\Expediente\Servidor;
use App\Models\User;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;

/*
| Un Olympo mínimo para las pruebas que leen el sistema financiero: los roles
| de pago (MisRolesDePagoTest) y los bienes (MisBienesTest).
|
| El CI no llega a Olympo. La conexión `olympo` apunta a la base de pruebas, a
| un esquema propio donde se crean las tablas con solo las columnas que el
| SGTH lee: las mismas que database/olympo/usuario_sgth_lectura.sql le deja
| leer a `sgth_lectura`. Si el SGTH necesita una columna más, va en los dos
| lados. El esquema se crea y se borra en cada prueba, porque esa conexión no
| entra en la transacción de RefreshDatabase.
*/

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
        // El empleado: lo del rol, y la unidad y el estado para los bienes.
        'hr_employee (id serial primary key, name varchar, identification_id varchar, passport_id varchar, work_email varchar, department_id int, active boolean default true)',
        // El rol de pago.
        'res_company (id serial primary key, name varchar)',
        'hr_department (id serial primary key, name varchar, complete_name varchar)',
        'hr_job (id serial primary key, name varchar)',
        'hr_contract (id serial primary key, date_admission_institution date)',
        'base_element (id serial primary key, code varchar, name varchar)',
        'account_period (id serial primary key, date_start date, date_stop date)',
        'hr_payslip_run (id serial primary key, payroll_type_id int, period_id int, notes varchar)',
        'hr_payslip (id serial primary key, employee_id int, payslip_run_id int, state varchar, company_id int, department_id int, job_id int, contract_id int)',
        'hr_salary_rule_category (id serial primary key, category_type varchar)',
        'hr_salary_rule (id serial primary key, name varchar, category_id int, appears_on_confidential boolean)',
        'hr_payslip_line (id serial primary key, slip_id int, salary_rule_id int, sequence int, total numeric)',
        // Los bienes, su custodia y sus traspasos.
        'account_asset_category (id serial primary key, name varchar)',
        'stock_asset (id serial primary key, name varchar)',
        'account_asset_asset (id serial primary key, code varchar, codeant varchar, name text, category_id int, location_id int, department_id int, purchase_date date, purchase_value double precision, active boolean default true)',
        'asset_employee (asset_id int, employee_id int)',
        'asset_transaction_transfer (id serial primary key, date date, state varchar, document_number varchar, previous_custody_id int, previous_custody_ext_id int, destination_id int)',
        'asset_transaction_transfer_lines (asset_id int, asset_transaction_transfer_id int)',
        'asset_transaction_transfer_hr_employee_rel (asset_transaction_transfer_id int, hr_employee_id int)',
        'asset_transaction_transfer_res_partner_rel (asset_transaction_transfer_id int)',
    ] as $tabla) {
        $olympo->statement("create table olympo_pruebas.{$tabla}");
    }
}

/** Para el afterEach: el esquema no entra en la transacción de la prueba. */
function borrarOlympoDePrueba(): void
{
    olympoDePrueba()->statement('drop schema if exists olympo_pruebas cascade');
    DB::purge('olympo');
}

/**
 * Hace que Olympo no responda: un puerto donde no escucha nadie. Después hay
 * que volver a llamar a crearOlympoDePrueba() para que afterEach pueda borrar
 * el esquema.
 */
function apagarOlympoDePrueba(): void
{
    config(['database.connections.olympo.port' => 1]);
    DB::purge('olympo');
}

function usuarioDelPortalOlympo(?Servidor $servidor, string $rol = 'servidor'): User
{
    $usuario = User::factory()->create(['servidor_id' => $servidor?->id]);
    $usuario->assignRole($rol);

    return $usuario;
}

/**
 * Un bien vigente en Olympo. Con `custodio` (el id del empleado) queda a su
 * cargo. La categoría y la ubicación se crean al vuelo con `categoria` y
 * `ubicacion` como texto, o se reusan con `categoria_id` y `ubicacion_id`.
 */
function bienOlympoDePrueba(array $datos): int
{
    $olympo = olympoDePrueba();

    $bien = $olympo->table('account_asset_asset')->insertGetId([
        'code'           => $datos['codigo'],
        'codeant'        => $datos['codigo_anterior'] ?? null,
        'name'           => $datos['nombre'] ?? 'SILLA GIRATORIA',
        'category_id'    => $datos['categoria_id']
            ?? $olympo->table('account_asset_category')->insertGetId(['name' => $datos['categoria'] ?? 'MOBILIARIOS']),
        'location_id'    => $datos['ubicacion_id']
            ?? $olympo->table('stock_asset')->insertGetId(['name' => $datos['ubicacion'] ?? 'BODEGA']),
        'department_id'  => $datos['unidad_id'] ?? null,
        'purchase_date'  => $datos['compra'] ?? '2024-03-01',
        'purchase_value' => $datos['valor'] ?? 100,
        'active'         => $datos['vigente'] ?? true,
    ]);

    if (isset($datos['custodio'])) {
        $olympo->table('asset_employee')->insert(['asset_id' => $bien, 'employee_id' => $datos['custodio']]);
    }

    return $bien;
}

/**
 * Un traspaso de un bien. Va a un empleado (`$aEmpleado`), a un custodio
 * externo (`a_externo`) o a ninguno, y en `$extra` puede llevar de quién sale
 * (`de`, el id del empleado, o `de_externo`) y la ubicación a la que va
 * (`destino`, el id).
 */
function traspasoOlympoDePrueba(int $bien, ?int $aEmpleado, string $fecha, ?string $documento = null, string $estado = 'approved', array $extra = []): int
{
    $olympo = olympoDePrueba();

    $traspaso = $olympo->table('asset_transaction_transfer')->insertGetId([
        'date' => $fecha, 'state' => $estado, 'document_number' => $documento,
        'previous_custody_id'     => $extra['de'] ?? null,
        'previous_custody_ext_id' => empty($extra['de_externo']) ? null : 99,
        'destination_id'          => $extra['destino'] ?? null,
    ]);
    $olympo->table('asset_transaction_transfer_lines')->insert(['asset_id' => $bien, 'asset_transaction_transfer_id' => $traspaso]);
    if ($aEmpleado !== null) {
        $olympo->table('asset_transaction_transfer_hr_employee_rel')->insert(['asset_transaction_transfer_id' => $traspaso, 'hr_employee_id' => $aEmpleado]);
    }
    if (! empty($extra['a_externo'])) {
        $olympo->table('asset_transaction_transfer_res_partner_rel')->insert(['asset_transaction_transfer_id' => $traspaso]);
    }

    return $traspaso;
}
