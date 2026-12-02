<?php

namespace App\Services\Bienes\Olympo;

use App\Exceptions\OlympoNoDisponibleException;
use Illuminate\Pagination\LengthAwarePaginator;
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
        return $this->deLasCedulas([$cedula])[trim($cedula)] ?? [];
    }

    /**
     * Los bienes de varias cédulas en una sola consulta, por cédula y por
     * código. La bandeja de salidas lo usa para no preguntarle a Olympo una
     * vez por persona (diseño, 5.3). Una cédula sin bienes no aparece.
     *
     * @param  iterable<?string>  $cedulas
     * @return array<string, list<BienOlympo>>
     */
    public function deLasCedulas(iterable $cedulas): array
    {
        $cedulas = collect($cedulas)->map(fn (?string $c) => trim((string) $c))->filter()->unique()->values()->all();

        if ($cedulas === []) {
            return [];
        }

        $filas = $this->select(
            <<<'SQL'
            select e.identification_id as cedula,
                   a.id, a.code as codigo, a.codeant as codigo_anterior, a.name as nombre,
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
            .' where e.identification_id in ('.implode(', ', array_fill(0, count($cedulas), '?')).') and a.active'
            .' order by e.identification_id, a.code, a.id',
            $cedulas,
        );

        $porCedula = [];
        foreach ($filas as $fila) {
            $porCedula[trim((string) $fila->cedula)][] = self::bien($fila);
        }

        return $porCedula;
    }

    /**
     * ¿Hay conexión con Olympo? No la hay en el CI ni en una instalación a la
     * que TIC todavía no le dio el acceso (D10). No es lo mismo que Olympo no
     * responda: sin conexión no se le pregunta, y lo que depende de él no lo
     * espera.
     */
    public static function configurado(): bool
    {
        return filled(config('database.connections.olympo.host'));
    }

    /** Lo de un bien en la consulta de TIC, con su custodio si tiene. */
    private const CAMPOS_INSTITUCIONAL = <<<'SQL'
        select a.id, a.code as codigo, a.codeant as codigo_anterior, a.name as nombre,
               c.name as categoria, u.name as ubicacion, a.purchase_date as fecha_compra,
               round(a.purchase_value::numeric, 2) as valor_compra,
               e.name as custodio, e.identification_id as custodio_cedula,
               e.active as custodio_activo, d.name as custodio_unidad
        SQL;

    private const DESDE_INSTITUCIONAL = <<<'SQL'
          from account_asset_asset a
          join account_asset_category c on c.id = a.category_id
          left join stock_asset u on u.id = a.location_id
          left join asset_employee ae on ae.asset_id = a.id
          left join hr_employee e on e.id = ae.employee_id
          left join hr_department d on d.id = e.department_id
        SQL;

    /**
     * Todos los bienes vigentes, para la consulta de TIC (diseño, 5.2), por
     * código y de 15 en 15. Los filtros se suman:
     *
     * - `codigo`: parte del código o del código anterior;
     * - `servidor`: parte del nombre del custodio, o el comienzo de su cédula;
     * - `unidad`: la unidad del custodio en Olympo, por su nombre. Va por
     *   nombre y no por id porque cinco nombres están en dos unidades a la
     *   vez («GESTION ADMINISTRATIVA», por ejemplo), y quien filtra busca la
     *   unidad que lee;
     * - `ubicacion_id` y `categoria_id`: las del bien;
     * - `sin_custodio`: solo los que no tienen.
     *
     * @param  array{codigo?: ?string, servidor?: ?string, unidad?: ?string, ubicacion_id?: ?int, categoria_id?: ?int, sin_custodio?: ?bool}  $filtros
     * @return LengthAwarePaginator<int, BienInstitucional>
     */
    public function buscar(array $filtros, int $pagina, int $porPagina = 15): LengthAwarePaginator
    {
        [$condiciones, $parametros] = self::condiciones($filtros);
        $donde = ' where '.implode(' and ', $condiciones);

        $filas = $this->select(
            self::CAMPOS_INSTITUCIONAL.', count(*) over () as total'
            .self::DESDE_INSTITUCIONAL
            .$donde
            .' order by a.code, a.id limit ? offset ?',
            [...$parametros, $porPagina, ($pagina - 1) * $porPagina],
        );

        // Fuera de rango no vuelve ninguna fila, y con ellas el total: se cuenta
        // aparte para que el paginador deje volver.
        $total = $filas === [] && $pagina > 1
            ? (int) $this->select('select count(*) as total'.self::DESDE_INSTITUCIONAL.$donde, $parametros)[0]->total
            : (int) ($filas[0]->total ?? 0);

        return new LengthAwarePaginator(array_map(self::institucional(...), $filas), $total, $porPagina, $pagina);
    }

    /**
     * Todos los bienes que cumplen los filtros, sin paginar, para el Excel de
     * la consulta (D6). Los filtros son los de `buscar()`. Sin filtros son los
     * 6741 bienes, que Olympo devuelve en menos de un segundo.
     *
     * @param  array{codigo?: ?string, servidor?: ?string, unidad?: ?string, ubicacion_id?: ?int, categoria_id?: ?int, sin_custodio?: ?bool}  $filtros
     * @return list<BienInstitucional>
     */
    public function todos(array $filtros): array
    {
        [$condiciones, $parametros] = self::condiciones($filtros);

        return array_map(self::institucional(...), $this->select(
            self::CAMPOS_INSTITUCIONAL
            .self::DESDE_INSTITUCIONAL
            .' where '.implode(' and ', $condiciones)
            .' order by a.code, a.id',
            $parametros,
        ));
    }

    /**
     * Un bien vigente con su unidad y sus traspasos aprobados, del más antiguo
     * al último. Null si no existe o está dado de baja.
     */
    public function detalle(int $id): ?DetalleBienInstitucional
    {
        $fila = $this->select(
            self::CAMPOS_INSTITUCIONAL.', db.name as unidad_del_bien'
            .self::DESDE_INSTITUCIONAL
            .' left join hr_department db on db.id = a.department_id'
            .' where a.active and a.id = ?',
            [$id],
        )[0] ?? null;

        if (! $fila) {
            return null;
        }

        $traspasos = $this->select(
            <<<'SQL'
            select t.id, t.date as fecha, t.document_number as documento,
                   coalesce(pe.name, case when t.previous_custody_ext_id is not null then :externo end) as de,
                   coalesce(
                       (select string_agg(he.name, ', ' order by he.name)
                          from asset_transaction_transfer_hr_employee_rel r
                          join hr_employee he on he.id = r.hr_employee_id
                         where r.asset_transaction_transfer_id = t.id),
                       case when exists (select 1 from asset_transaction_transfer_res_partner_rel x
                                          where x.asset_transaction_transfer_id = t.id) then :externo2 end
                   ) as a,
                   dest.name as ubicacion
              from asset_transaction_transfer_lines l
              join asset_transaction_transfer t on t.id = l.asset_transaction_transfer_id
              left join hr_employee pe on pe.id = t.previous_custody_id
              left join stock_asset dest on dest.id = t.destination_id
             where l.asset_id = :bien and t.state = 'approved'
             order by t.date, t.id
            SQL,
            ['externo' => TraspasoOlympo::EXTERNO, 'externo2' => TraspasoOlympo::EXTERNO, 'bien' => $id],
        );

        return new DetalleBienInstitucional(
            bien: self::institucional($fila),
            unidadDelBien: self::textoONulo($fila->unidad_del_bien),
            traspasos: array_map(fn (object $t): TraspasoOlympo => new TraspasoOlympo(
                id: (int) $t->id,
                fecha: (string) $t->fecha,
                documento: self::textoONulo($t->documento),
                de: self::textoONulo($t->de),
                a: self::textoONulo($t->a),
                ubicacion: self::textoONulo($t->ubicacion),
            ), $traspasos),
        );
    }

    /*
     * Las opciones de los filtros de la consulta: solo las que tienen algún
     * bien vigente, para no ofrecer una que dé siempre vacío.
     */

    /** @return list<OpcionOlympo> */
    public function categorias(): array
    {
        return $this->opciones(
            'select distinct c.id, c.name as nombre from account_asset_category c'
            .' join account_asset_asset a on a.category_id = c.id and a.active order by nombre, c.id'
        );
    }

    /** @return list<OpcionOlympo> */
    public function ubicaciones(): array
    {
        return $this->opciones(
            'select distinct u.id, u.name as nombre from stock_asset u'
            .' join account_asset_asset a on a.location_id = u.id and a.active order by nombre, u.id'
        );
    }

    /**
     * Las unidades de los custodios, por nombre y sin repetir, como su filtro.
     *
     * @return list<string>
     */
    public function unidades(): array
    {
        $filas = $this->select(
            'select distinct d.name as nombre from hr_department d'
            .' join hr_employee e on e.department_id = d.id'
            .' join asset_employee ae on ae.employee_id = e.id'
            .' join account_asset_asset a on a.id = ae.asset_id and a.active'
            .' order by nombre',
            [],
        );

        // Con foreach y no con array_map: así Scramble sabe que son textos.
        $unidades = [];
        foreach ($filas as $fila) {
            $unidades[] = trim((string) $fila->nombre);
        }

        return $unidades;
    }

    /** @return list<OpcionOlympo> */
    private function opciones(string $sql): array
    {
        return array_map(
            fn (object $f): OpcionOlympo => new OpcionOlympo((int) $f->id, trim((string) $f->nombre)),
            $this->select($sql, []),
        );
    }

    /**
     * Las condiciones de la búsqueda y sus parámetros, en el mismo orden.
     *
     * @return array{0: list<string>, 1: list<mixed>}
     */
    private static function condiciones(array $filtros): array
    {
        $condiciones = ['a.active'];
        $parametros = [];

        if (filled($filtros['codigo'] ?? null)) {
            $condiciones[] = '(a.code ilike ? or a.codeant ilike ?)';
            $texto = '%'.self::escaparLike(trim($filtros['codigo'])).'%';
            array_push($parametros, $texto, $texto);
        }
        if (filled($filtros['servidor'] ?? null)) {
            $condiciones[] = '(e.name ilike ? or e.identification_id like ?)';
            $texto = self::escaparLike(trim($filtros['servidor']));
            array_push($parametros, "%{$texto}%", "{$texto}%");
        }
        if (filled($filtros['unidad'] ?? null)) {
            $condiciones[] = 'd.name = ?';
            $parametros[] = trim($filtros['unidad']);
        }
        foreach (['ubicacion_id' => 'a.location_id', 'categoria_id' => 'a.category_id'] as $filtro => $columna) {
            if (filled($filtros[$filtro] ?? null)) {
                $condiciones[] = "{$columna} = ?";
                $parametros[] = (int) $filtros[$filtro];
            }
        }
        if (! empty($filtros['sin_custodio'])) {
            $condiciones[] = 'ae.asset_id is null';
        }

        return [$condiciones, $parametros];
    }

    /**
     * Que un «%» o un «_» escritos se busquen como tales, no como comodines. En
     * PostgreSQL la barra invertida ya es el escape de LIKE.
     */
    private static function escaparLike(string $texto): string
    {
        return addcslashes($texto, '\\%_');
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
        [$nombre, $descripcion] = self::partirNombre($fila->nombre);

        return new BienOlympo(
            id: (int) $fila->id,
            codigo: trim((string) $fila->codigo),
            codigoAnterior: self::textoONulo($fila->codigo_anterior),
            nombre: $nombre,
            descripcion: $descripcion,
            categoria: trim((string) $fila->categoria),
            ubicacion: self::textoONulo($fila->ubicacion),
            fechaCompra: (string) $fila->fecha_compra,
            valorCompra: $fila->valor_compra === null ? null : (string) $fila->valor_compra,
            desde: $fila->desde === null ? null : (string) $fila->desde,
            documentoDesde: self::textoONulo($fila->documento_desde),
        );
    }

    private static function institucional(object $fila): BienInstitucional
    {
        [$nombre, $descripcion] = self::partirNombre($fila->nombre);

        return new BienInstitucional(
            id: (int) $fila->id,
            codigo: trim((string) $fila->codigo),
            codigoAnterior: self::textoONulo($fila->codigo_anterior),
            nombre: $nombre,
            descripcion: $descripcion,
            categoria: trim((string) $fila->categoria),
            ubicacion: self::textoONulo($fila->ubicacion),
            fechaCompra: (string) $fila->fecha_compra,
            valorCompra: $fila->valor_compra === null ? null : (string) $fila->valor_compra,
            custodio: $fila->custodio === null ? null : new CustodioOlympo(
                nombre: trim((string) $fila->custodio),
                cedula: self::textoONulo($fila->custodio_cedula),
                unidad: self::textoONulo($fila->custodio_unidad),
                activo: (bool) $fila->custodio_activo,
            ),
        );
    }

    /**
     * El nombre viene a veces en varias líneas («SILLA PLASTICA» y debajo las
     * medidas): la primera es el nombre y las demás, la descripción.
     *
     * @return array{0: string, 1: ?string}
     */
    private static function partirNombre(?string $texto): array
    {
        $lineas = array_values(array_filter(
            array_map(trim(...), preg_split('/\R/', (string) $texto)),
            fn (string $linea): bool => $linea !== '',
        ));

        return [$lineas[0] ?? '', count($lineas) > 1 ? implode("\n", array_slice($lineas, 1)) : null];
    }

    private static function textoONulo(?string $texto): ?string
    {
        $texto = trim((string) $texto);

        return $texto === '' ? null : $texto;
    }
}
