<?php

namespace App\Services\Nomina\Olympo;

use App\Exceptions\OlympoNoDisponibleException;
use Illuminate\Support\Facades\DB;
use PDOException;

/**
 * Los roles de pago de un servidor, leídos de Olympo, el sistema financiero
 * (Odoo 16). El SGTH no los calcula ni los guarda: los muestra tal como los
 * cerró Financiero (docs/analisis-rol-de-pago-olympo.md).
 *
 * Qué se muestra, decidido el 2026-12-01:
 * - Solo los roles cerrados (`state = 'done'`). Los demás todavía se están
 *   calculando, y Olympo les pone «DOCUMENTO NO VÁLIDO».
 * - Tres tipos de nómina: Mensual (NM), Extra Rol (EX) y Pago Provisión (PPR).
 *   La Provisión no es un pago, es lo que se acumula de los décimos, y la
 *   Liquidación no se muestra.
 * - Desde enero de 2024.
 *
 * Qué líneas lleva un rol: las mismas que imprime el PDF de Olympo. Una línea
 * sale si su regla está marcada `appears_on_confidential` y su valor no es
 * cero. Es ingreso si su categoría empieza con `input` o es `prv`, y descuento
 * si empieza con `out`; los totales y las bases de cálculo no salen.
 * Los totales son la suma de esas líneas, no los de `hr_payslip`, que incluyen
 * el aporte patronal dos veces (como ingreso y como descuento). Con este
 * criterio, el «a pagar» coincide con `total_liquid` en los 155 237 roles
 * cerrados desde 2019.
 *
 * El servidor se busca por cédula. En Olympo no hay cédulas repetidas, y todos
 * los empleados con roles desde 2024 tienen una de 10 dígitos.
 */
final class RolesDePagoOlympo
{
    /** El rol, su lote, el tipo de nómina y el período. */
    private const DESDE = <<<'SQL'
         from hr_payslip p
         join hr_payslip_run r on r.id = p.payslip_run_id
         join base_element tn on tn.id = r.payroll_type_id
         join account_period pe on pe.id = r.period_id
        SQL;

    /**
     * Solo los roles que la cédula puede ver: suyos, cerrados, de los tres
     * tipos que se muestran y desde enero de 2024. El `?` es la cédula.
     */
    private const SOLO_LOS_DE_LA_CEDULA = <<<'SQL'
         where p.employee_id in (select e.id from hr_employee e where e.identification_id = ?)
           and p.state = 'done'
           and tn.code in ('NM', 'EX', 'PPR')
           and pe.date_start >= '2024-01-01'
        SQL;

    private const ES_INGRESO = "(c.category_type like 'input%' or c.category_type = 'prv')";

    private const ES_DESCUENTO = "c.category_type like 'out%'";

    /** Las líneas que imprime el PDF de Olympo. */
    private const LINEAS_IMPRESAS = ' from hr_payslip_line l'
        .' join hr_salary_rule sr on sr.id = l.salary_rule_id'
        .' join hr_salary_rule_category c on c.id = sr.category_id'
        .' where sr.appears_on_confidential and l.total <> 0'
        .' and ('.self::ES_INGRESO.' or '.self::ES_DESCUENTO.')';

    /** Los totales del rol, sumando solo las líneas impresas. */
    private const TOTALES = ' left join lateral (select'
        .' coalesce(sum(l.total) filter (where '.self::ES_INGRESO.'), 0) as ingresos,'
        .' coalesce(sum(l.total) filter (where '.self::ES_DESCUENTO.'), 0) as descuentos'
        .self::LINEAS_IMPRESAS
        .' and l.slip_id = p.id) t on true';

    private const CAMPOS_DEL_RESUMEN = 'select p.id, tn.code as tipo_codigo, tn.name as tipo,'
        .' pe.date_start as periodo_desde, pe.date_stop as periodo_hasta,'
        .' round(t.ingresos, 2) as total_ingresos,'
        .' round(t.descuentos, 2) as total_descuentos,'
        .' round(t.ingresos - t.descuentos, 2) as a_pagar';

    /** Dentro del mes: Mensual, Extra Rol y Pago Provisión. */
    private const ORDEN_DEL_TIPO = "case tn.code when 'NM' then 1 when 'EX' then 2 else 3 end";

    /**
     * Los años en que la cédula tiene roles, del más reciente al más antiguo.
     * Vacío si la cédula no está en Olympo o no tiene roles desde 2024.
     *
     * @return int[]
     */
    public function anios(string $cedula): array
    {
        $filas = $this->select(
            'select distinct extract(year from pe.date_start)::int as anio'
            .self::DESDE
            .self::SOLO_LOS_DE_LA_CEDULA
            .' order by anio desc',
            [trim($cedula)],
        );

        $anios = [];
        foreach ($filas as $fila) {
            $anios[] = (int) $fila->anio;
        }

        return $anios;
    }

    /**
     * Los roles de un año: del mes más reciente al más antiguo y, dentro del
     * mes, Mensual, Extra Rol y Pago Provisión.
     *
     * @return list<RolDePagoResumen>
     */
    public function delAnio(string $cedula, int $anio): array
    {
        $filas = $this->select(
            self::CAMPOS_DEL_RESUMEN
            .self::DESDE
            .self::TOTALES
            .self::SOLO_LOS_DE_LA_CEDULA
            .' and extract(year from pe.date_start) = ?'
            .' order by pe.date_start desc, '.self::ORDEN_DEL_TIPO.', p.id',
            [trim($cedula), $anio],
        );

        return array_map(self::resumen(...), $filas);
    }

    /**
     * Un rol completo. Null si no existe o no es uno de los que esta cédula
     * puede ver: de otra persona, sin cerrar, de otro tipo o anterior a 2024.
     * Así, pedir el número de un rol ajeno responde igual que uno que no existe.
     */
    public function detalle(string $cedula, int $rolId): ?RolDePago
    {
        $fila = ($this->select(
            self::CAMPOS_DEL_RESUMEN
            .', co.name as institucion, e.name as servidor,'
            .' coalesce(e.identification_id, e.passport_id) as identificacion,'
            .' e.work_email as correo, d.complete_name as departamento, j.name as cargo,'
            .' ct.date_admission_institution as fecha_ingreso, r.notes as observacion'
            .self::DESDE
            .self::TOTALES
            .' join hr_employee e on e.id = p.employee_id'
            .' join res_company co on co.id = p.company_id'
            .' left join hr_department d on d.id = p.department_id'
            .' left join hr_job j on j.id = p.job_id'
            .' left join hr_contract ct on ct.id = p.contract_id'
            .self::SOLO_LOS_DE_LA_CEDULA
            .' and p.id = ?',
            [trim($cedula), $rolId],
        ))[0] ?? null;

        if (! $fila) {
            return null;
        }

        $lineas = $this->select(
            'select sr.name as concepto,'
            .' case when '.self::ES_INGRESO.' then round(l.total, 2) end as ingreso,'
            .' case when '.self::ES_DESCUENTO.' then round(l.total, 2) end as descuento'
            .self::LINEAS_IMPRESAS
            .' and l.slip_id = ?'
            .' order by l.sequence, l.id',
            [$rolId],
        );

        return new RolDePago(
            resumen: self::resumen($fila),
            institucion: $fila->institucion,
            servidor: $fila->servidor,
            identificacion: self::textoONulo($fila->identificacion),
            correo: self::textoONulo($fila->correo),
            departamento: self::textoONulo($fila->departamento),
            cargo: self::textoONulo($fila->cargo),
            fechaIngreso: $fila->fecha_ingreso,
            observacion: self::textoONulo($fila->observacion),
            lineas: array_map(
                fn (object $linea): LineaRolDePago => new LineaRolDePago(
                    concepto: $linea->concepto,
                    ingreso: $linea->ingreso === null ? null : (string) $linea->ingreso,
                    descuento: $linea->descuento === null ? null : (string) $linea->descuento,
                ),
                $lineas,
            ),
        );
    }

    /**
     * Toda consulta a Olympo pasa por aquí. Si no responde, se lanza
     * OlympoNoDisponibleException, que bootstrap/app.php convierte en un 503.
     *
     * @return list<object>
     */
    private function select(string $sql, array $parametros): array
    {
        try {
            return DB::connection('olympo')->select($sql, $parametros);
        } catch (PDOException $e) {
            throw new OlympoNoDisponibleException($e);
        }
    }

    private static function resumen(object $fila): RolDePagoResumen
    {
        return new RolDePagoResumen(
            id: (int) $fila->id,
            tipoCodigo: $fila->tipo_codigo,
            tipo: $fila->tipo,
            periodoDesde: $fila->periodo_desde,
            periodoHasta: $fila->periodo_hasta,
            totalIngresos: (string) $fila->total_ingresos,
            totalDescuentos: (string) $fila->total_descuentos,
            aPagar: (string) $fila->a_pagar,
        );
    }

    private static function textoONulo(?string $texto): ?string
    {
        $texto = trim((string) $texto);

        return $texto === '' ? null : $texto;
    }
}
