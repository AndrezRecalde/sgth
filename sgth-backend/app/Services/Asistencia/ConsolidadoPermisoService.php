<?php

namespace App\Services\Asistencia;

use App\Enums\EstadoContrato;
use App\Enums\EstadoPermiso;
use App\Enums\TipoPermiso;
use App\Services\Estructura\ArbolUnidades;
use App\Support\LugaresDeTrabajo;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * El consolidado de permisos por servidor en un rango de fechas.
 *
 * Existía tres veces, copiado y pegado en `consolidado()`, `exportarExcel()` y
 * `exportarPdf()` del controlador: la misma consulta, la misma agrupación y la
 * misma aritmética, con las claves del arreglo cambiadas al final para cada
 * formato. Unas 160 líneas repetidas donde cualquier corrección había que
 * acertarla tres veces — y de hecho el filtro de estados estaba mal en las
 * tres a la vez.
 *
 * La agregación además se hacía en PHP: se traían todos los permisos del rango
 * a memoria con su servidor y su unidad, se agrupaban con `groupBy()` y se
 * sumaban recorriendo la colección. Para un año de una institución entera eso
 * es traerse decenas de miles de filas para escupir unos cientos. Postgres
 * agrupa y suma en una consulta.
 */
class ConsolidadoPermisoService
{
    /**
     * `sin_lugar` es null si no se filtra por lugar. Si se filtra, cuenta a
     * cuántos deja fuera el filtro por no tener uno de los tres lugares (ver
     * `sinLugar()`). El informe lo dice para no presentarse como completo.
     *
     * @return array{consolidado: Collection<int, array<string, mixed>>, totales: array<string, mixed>, sin_lugar: ?int}
     */
    public function generar(
        string $fechaInicio,
        string $fechaFin,
        string $tipo,
        ?int $servidorId = null,
        ?int $unidadId = null,
        ?string $regimen = null,
        ?string $lugar = null,
    ): array {
        $consolidado = $this->consulta($fechaInicio, $fechaFin, $tipo, $servidorId, $unidadId, $regimen)
            ->when($lugar, fn (Builder $q) => $q->whereExists(
                $this->contratoVigenteEn([LugaresDeTrabajo::normalizar($lugar)])
            ))
            ->get()
            ->map(fn ($fila) => $this->componer($fila));

        $minutos = (int) $consolidado->sum('total_minutos');

        return [
            'consolidado' => $consolidado,
            'sin_lugar'   => $lugar === null
                ? null
                : $this->sinLugar($fechaInicio, $fechaFin, $tipo, $servidorId, $unidadId, $regimen),
            'totales' => [
                'total_permisos' => $consolidado->sum('total_permisos'),
                'total_minutos'  => $minutos,
                // El pie de la columna «Tiempo» era un guion, en la tabla y en
                // el PDF, teniendo los minutos justo al lado. Es la cifra que
                // Talento Humano lee al cerrar el mes: cuántas horas de
                // ausencia suma el período.
                'tiempo_total'   => $this->comoHoras($minutos),
                'total_dias'     => round($consolidado->sum('total_dias'), 2),
            ],
        ];
    }

    /**
     * Cuántos servidores con ausencias en el período, que cumplen los demás
     * filtros, no tienen en su contrato vigente uno de los tres lugares.
     *
     * Son tres casos: quien no tiene contrato vigente, quien lo tiene sin
     * lugar, y quien tiene uno escrito a mano antes de la lista que no es
     * ninguno de los tres. Ninguno sale al filtrar por un lugar, porque el
     * informe no puede adivinar dónde trabajan. Por eso se cuentan y el
     * informe lo dice.
     */
    private function sinLugar(
        string $fechaInicio,
        string $fechaFin,
        string $tipo,
        ?int $servidorId,
        ?int $unidadId,
        ?string $regimen,
    ): int {
        return DB::query()
            ->fromSub(
                $this->consulta($fechaInicio, $fechaFin, $tipo, $servidorId, $unidadId, $regimen)
                    ->reorder()
                    ->whereNotExists($this->contratoVigenteEn(LugaresDeTrabajo::normalizados())),
                'sin_lugar'
            )
            ->count();
    }

    /*
    | El lugar de trabajo vive en el contrato vigente, no en la ficha (lo mueve
    | el cambio de lugar del obrero). Se compara normalizado: el campo fue
    | texto libre antes de la lista y hay contratos con «edificio central» o
    | con espacios de más (`LugaresDeTrabajo`).
    |
    | Un servidor tiene un solo contrato vigente: `ContratoServidorObserver`
    | termina los anteriores al crear o activar uno. El `whereExists` no es
    | para evitar duplicados, sino para no agrupar por columnas del contrato.
    |
    | Cuenta solo el estado, como `Servidor::contratoVigente()`, y no la fecha
    | de fin. Un contrato vencido sigue vigente hasta que Talento Humano
    | aprueba la cesación que `sgth:contratos:detectar-vencidos` le deja en
    | borrador («nada se da de baja sin aprobación»). Mientras tanto, la
    | persona sigue trabajando donde trabajaba.
    */

    /**
     * La subconsulta «tiene un contrato vigente en uno de estos lugares».
     *
     * @param  list<string>  $lugares  ya normalizados con `LugaresDeTrabajo::normalizar()`
     */
    private function contratoVigenteEn(array $lugares): Closure
    {
        return fn (Builder $sub) => $sub->selectRaw('1')
            ->from('contratos_servidor')
            ->whereColumn('contratos_servidor.servidor_id', 'servidores.id')
            ->where('contratos_servidor.estado', EstadoContrato::VIGENTE->value)
            ->whereNull('contratos_servidor.deleted_at')
            ->whereIn(DB::raw(LugaresDeTrabajo::sql('contratos_servidor.lugar_trabajo')), $lugares);
    }

    /**
     * Una fila por servidor, ya sumada por la base, sin el filtro de lugar
     * (lo añade quien la usa). Con `$servidorId`, una sola; con `$unidadId`,
     * las de esa unidad y las de todo lo que cuelga de ella; con `$regimen`,
     * las de ese régimen laboral.
     *
     * `hora_fin - hora_inicio` entre dos columnas `time` da un intervalo en
     * PostgreSQL; `EXTRACT(EPOCH FROM ...)` lo pasa a segundos. Es la misma
     * cuenta que hacía el PHP, solo que sin traerse las filas.
     *
     * La unidad es la del servidor hoy, no la que quedó grabada en el permiso.
     * Es lo que el informe ha mostrado siempre y cambiarlo movería los totales
     * históricos de sitio; conviene decidirlo con Talento Humano y no de paso.
     *
     * El `join` no mira el borrado en blando del servidor ni el de la unidad, a
     * diferencia de las relaciones que se usaban antes. Los totales son los
     * mismos —el permiso existió y las horas se tomaron—, pero la fila de un
     * servidor dado de baja deja de salir con el nombre y la cédula en blanco.
     *
     * En enfermedad entran también los reposos médicos aprobados, que desde
     * el 2026-10-08 son certificados y no permisos: cada uno cuenta como uno
     * más, con sus días calendario dentro del período (`ReposoMedicoAusentismo`).
     * Se suman con un `UNION ALL` para que el orden y los filtros sigan
     * saliendo de la base.
     */
    private function consulta(
        string $fechaInicio,
        string $fechaFin,
        string $tipo,
        ?int $servidorId,
        ?int $unidadId,
        ?string $regimen,
    ): Builder {
        $ausencias = DB::table('permisos_servidor')
            ->whereNull('permisos_servidor.deleted_at')
            ->whereBetween('permisos_servidor.fecha', [$fechaInicio, $fechaFin])
            ->where('permisos_servidor.tipo', $tipo)
            // Los estados en los que el permiso se concedió, y el motivo de
            // decirlo en positivo, viven en `EstadoPermiso::concedidos()`: este
            // informe y el indicador de ausentismo del SSO tienen que coincidir.
            ->whereIn('permisos_servidor.estado', EstadoPermiso::concedidos())
            ->selectRaw('permisos_servidor.servidor_id AS servidor_id')
            ->selectRaw('permisos_servidor.fecha AS fecha')
            ->selectRaw('EXTRACT(EPOCH FROM (permisos_servidor.hora_fin - permisos_servidor.hora_inicio)) / 60 AS minutos');

        if ($tipo === TipoPermiso::ENFERMEDAD->value) {
            $ausencias->unionAll(ReposoMedicoAusentismo::filasEntre($fechaInicio, $fechaFin));
        }

        return DB::query()
            ->fromSub($ausencias, 'ausencias')
            ->join('servidores', 'servidores.id', '=', 'ausencias.servidor_id')
            ->leftJoin(
                'unidades_administrativas',
                'unidades_administrativas.id', '=', 'servidores.unidad_administrativa_id'
            )
            // Opcional: sin servidor, el informe es de toda la institución.
            ->when($servidorId, fn ($q) => $q->where('servidores.id', $servidorId))
            /*
            | Solo quien tiene la marcación habilitada, salvo en enfermedad.
            |
            | Regla de Talento Humano: el consolidado lo componen los servidores
            | —LOSEP y Código del Trabajo— de cualquier nombramiento que marque,
            | excepto Libre Nombramiento y Remoción y Elección Popular. Esa
            | excepción no hace falta programarla: `TipoNombramiento::admiteMarcacion()`
            | ya se la niega a los dos, y el backend fuerza `puede_marcar` a falso.
            | Queda entonces una sola condición.
            |
            | ENFERMEDAD va exenta. Su consolidado alimenta el indicador de
            | Ausentismo por Enfermedad de Riesgos Laborales, y ahí dejar fuera a
            | un enfermo por no marcar subestimaría el ausentismo institucional:
            | la ausencia existió, marque o no. Y los reposos del dispensario
            | no los pide el servidor: los emite el médico.
            */
            ->when(
                $tipo !== TipoPermiso::ENFERMEDAD->value,
                fn ($q) => $q->where('servidores.puede_marcar', true)
            )
            // La unidad incluye lo que cuelga de ella: filtrar por una
            // dirección tiene que traer a sus jefaturas y subprocesos, o el
            // informe sale más corto sin decir por qué.
            ->when($unidadId, fn ($q) => $q->whereIn(
                'servidores.unidad_administrativa_id',
                ArbolUnidades::conDescendientes($unidadId)
            ))
            // El régimen de hoy, como la unidad: es el de la ficha del
            // servidor, no el que tenía cuando pidió el permiso.
            ->when($regimen, fn ($q) => $q->where('servidores.regimen_laboral', $regimen))
            ->groupBy(
                'servidores.id',
                'servidores.cedula',
                'servidores.apellido',
                'servidores.segundo_apellido',
                'servidores.nombre',
                'servidores.segundo_nombre',
                'unidades_administrativas.nombre',
            )
            ->orderBy('servidores.apellido')
            ->orderBy('servidores.nombre')
            // El id desempata. Sin él, dos servidores que se llaman igual
            // quedan en un orden que Postgres no promete, así que dos
            // exportaciones del mismo período pueden traer las filas
            // cambiadas de sitio en un informe que se firma.
            ->orderBy('servidores.id')
            ->selectRaw(<<<'SQL'
                servidores.id                    as servidor_id,
                servidores.cedula                as cedula,
                servidores.apellido              as apellido,
                servidores.segundo_apellido      as segundo_apellido,
                servidores.nombre                as nombre,
                servidores.segundo_nombre        as segundo_nombre,
                unidades_administrativas.nombre  as unidad,
                COUNT(*)                         as total_permisos,
                COALESCE(SUM(ausencias.minutos), 0) as total_minutos
            SQL);
    }

    /**
     * @return array<string, mixed>
     */
    private function componer(object $fila): array
    {
        $minutos = (int) round((float) $fila->total_minutos);

        $nombre = mb_strtoupper(implode(' ', array_filter([
            $fila->apellido,
            $fila->segundo_apellido,
            $fila->nombre,
            $fila->segundo_nombre,
        ])), 'UTF-8');

        return [
            'servidor_id'     => (int) $fila->servidor_id,
            'servidor_nombre' => $nombre,
            'cedula'          => $fila->cedula,
            'unidad'          => $fila->unidad ?? '—',
            'total_permisos'  => (int) $fila->total_permisos,
            'total_minutos'   => $minutos,
            'tiempo_total'    => $this->comoHoras($minutos),
            'total_dias'      => JornadaLaboral::aDias($minutos, 2),
        ];
    }

    /** Minutos a `HH:MM`, sin tope de 24 horas: un total puede pasar de mil. */
    private function comoHoras(int $minutos): string
    {
        return sprintf('%02d:%02d', intdiv($minutos, 60), $minutos % 60);
    }

    /**
     * Las filas como las esperan el PDF y el Excel, que llaman `nombre` a lo
     * que en el JSON es `servidor_nombre`.
     *
     * @param  Collection<int, array<string, mixed>>  $consolidado
     * @return Collection<int, array<string, mixed>>
     */
    public function paraPdf(Collection $consolidado): Collection
    {
        return $consolidado->map(fn (array $fila) => [
            'cedula'         => $fila['cedula'],
            'nombre'         => $fila['servidor_nombre'],
            'unidad'         => $fila['unidad'],
            'total_permisos' => $fila['total_permisos'],
            'total_minutos'  => $fila['total_minutos'],
            'tiempo_total'   => $fila['tiempo_total'],
            'total_dias'     => $fila['total_dias'],
        ])->values();
    }
}
