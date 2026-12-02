<?php

namespace App\Services\Bienes\Olympo;

use App\Exceptions\OlympoNoDisponibleException;
use Illuminate\Support\Facades\DB;
use PDOException;

/**
 * Los bienes en custodia, leídos de Olympo, el sistema financiero (Odoo 16).
 * Los administra Activos Fijos y Bodega allá: el SGTH no los asigna, traspasa
 * ni corrige, solo los muestra (docs/diseno-bienes-olympo.md).
 *
 * - La custodia es `asset_employee`: ningún bien tiene dos custodios.
 * - Solo los bienes vigentes (`active`): los dados de baja no se muestran.
 * - «Desde» es la fecha del último traspaso aprobado que tiene como destino al
 *   custodio actual, con su documento. Los nombres de los custodios anteriores
 *   no se muestran (D2).
 *
 * El servidor se busca por cédula, como en el rol de pago.
 */
final class BienesOlympo
{
    /**
     * El último traspaso aprobado que dejó el bien `a` con el empleado `e`.
     * Si hay dos el mismo día, el último registrado.
     */
    private const DESDE = <<<'SQL'
         left join lateral (
             select t.date as fecha, t.document_number as documento
               from asset_transaction_transfer_lines l
               join asset_transaction_transfer t on t.id = l.asset_transaction_transfer_id
               join asset_transaction_transfer_hr_employee_rel r on r.asset_transaction_transfer_id = t.id
              where l.asset_id = a.id
                and r.hr_employee_id = e.id
                and t.state = 'approved'
              order by t.date desc, t.id desc
              limit 1
         ) desde on true
        SQL;

    /**
     * Los bienes que la cédula tiene a su cargo, por código. Vacío si la cédula
     * no está en Olympo o no tiene bienes.
     *
     * @return list<BienOlympo>
     */
    public function deLaCedula(string $cedula): array
    {
        $filas = $this->select(
            <<<'SQL'
            select a.id, a.code as codigo, a.codeant as codigo_anterior, a.name as nombre,
                   c.name as categoria, u.name as ubicacion, a.purchase_date as fecha_compra,
                   round(a.purchase_value::numeric, 2) as valor_compra,
                   desde.fecha as desde, desde.documento as documento_desde
              from hr_employee e
              join asset_employee ae on ae.employee_id = e.id
              join account_asset_asset a on a.id = ae.asset_id
              join account_asset_category c on c.id = a.category_id
              left join stock_asset u on u.id = a.location_id
            SQL
            .self::DESDE
            .' where e.identification_id = ? and a.active'
            .' order by a.code, a.id',
            [trim($cedula)],
        );

        return array_map(self::bien(...), $filas);
    }

    /**
     * Toda consulta a Olympo pasa por aquí. Si no responde, se lanza
     * OlympoNoDisponibleException: «Mis bienes» la atrapa para seguir
     * mostrando los equipos de TIC, y lo demás responde 503
     * (bootstrap/app.php).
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

    private static function bien(object $fila): BienOlympo
    {
        $lineas = array_values(array_filter(
            array_map(trim(...), preg_split('/\R/', (string) $fila->nombre)),
            fn (string $linea): bool => $linea !== '',
        ));

        return new BienOlympo(
            id: (int) $fila->id,
            codigo: trim((string) $fila->codigo),
            codigoAnterior: self::textoONulo($fila->codigo_anterior),
            nombre: $lineas[0] ?? '',
            descripcion: count($lineas) > 1 ? implode("\n", array_slice($lineas, 1)) : null,
            categoria: trim((string) $fila->categoria),
            ubicacion: self::textoONulo($fila->ubicacion),
            fechaCompra: (string) $fila->fecha_compra,
            valorCompra: $fila->valor_compra === null ? null : (string) $fila->valor_compra,
            desde: $fila->desde === null ? null : (string) $fila->desde,
            documentoDesde: self::textoONulo($fila->documento_desde),
        );
    }

    private static function textoONulo(?string $texto): ?string
    {
        $texto = trim((string) $texto);

        return $texto === '' ? null : $texto;
    }
}
