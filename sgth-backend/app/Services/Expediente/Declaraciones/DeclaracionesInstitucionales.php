<?php

namespace App\Services\Expediente\Declaraciones;

use App\Enums\EstadoDeclaracion;
use App\Enums\TipoDeclaracion;
use App\Enums\TipoNombramiento;
use App\Models\Expediente\ContratoServidor;
use App\Models\Expediente\DeclaracionJuramentada;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Las declaraciones juramentadas de todos los servidores
 * (docs/diseno-declaraciones-juramentadas.md, 4.1). Cada una sale con el
 * vínculo y el cargo con que se informará.
 *
 * @phpstan-type Filtros array{desde?: string|null, hasta?: string|null, tipo?: string|null, vinculo?: string|null, estado?: string|null, buscar?: string|null}
 */
final class DeclaracionesInstitucionales
{
    private const COLUMNAS_BUSQUEDA = ['cedula', 'nombre', 'segundo_nombre', 'apellido', 'segundo_apellido'];

    /** @param  Filtros  $filtros */
    public function listar(array $filtros, int $porPagina): LengthAwarePaginator
    {
        $pagina = $this->filtrar($filtros)
            ->with(['servidor', 'envio'])
            ->orderByDesc('fecha_declaracion')->orderByDesc('id')
            ->paginate($porPagina);

        return $pagina->setCollection(self::informar($pagina->getCollection()));
    }

    /**
     * Cuántas hay de cada tipo con esos filtros. No mira el del tipo: las
     * cuatro cifras se ven a la vez aunque la tabla muestre uno solo.
     *
     * @param  Filtros  $filtros
     * @return array{total: int, inicio_gestion: int, periodica: int, fin_gestion: int}
     */
    public function resumen(array $filtros): array
    {
        $porTipo = $this->filtrar([...$filtros, 'tipo' => null])
            ->toBase()
            ->selectRaw('tipo_declaracion, count(*) as cantidad')
            ->groupBy('tipo_declaracion')
            ->pluck('cantidad', 'tipo_declaracion');

        return [
            'total'          => (int) $porTipo->sum(),
            'inicio_gestion' => (int) $porTipo->get(TipoDeclaracion::INICIO_GESTION->value, 0),
            'periodica'      => (int) $porTipo->get(TipoDeclaracion::PERIODICA->value, 0),
            'fin_gestion'    => (int) $porTipo->get(TipoDeclaracion::FIN_GESTION->value, 0),
        ];
    }

    /**
     * Les pone su vínculo y su línea, con una sola consulta de vínculos para
     * todas.
     *
     * @param  Collection<int, DeclaracionJuramentada>  $declaraciones
     * @return Collection<int, DeclaracionInformada>
     */
    public static function informar(Collection $declaraciones): Collection
    {
        $contratos = VinculoDeLaDeclaracion::contratosDe($declaraciones->pluck('servidor_id'));

        return $declaraciones->map(function (DeclaracionJuramentada $d) use ($contratos) {
            $vinculo = VinculoDeLaDeclaracion::de($d, $contratos->get($d->servidor_id, collect()));

            return new DeclaracionInformada($d, $vinculo, LineaContraloria::de($d, $vinculo));
        });
    }

    /**
     * Los vínculos entre los que se puede elegir al registrar una declaración,
     * del más nuevo al más viejo, y el que propone el sistema para ese tipo y
     * esa fecha. El formulario muestra así con qué se informará.
     *
     * @return array{propuesto_id: int|null, vinculos: list<array{id: int, etiqueta: string, cargo: string|null, desde: string|null, hasta: string|null, nivel_jerarquico_superior: bool}>}
     */
    public function vinculosDe(int $servidorId, TipoDeclaracion $tipo, string $fecha): array
    {
        $contratos = VinculoDeLaDeclaracion::contratosDe([$servidorId])->get($servidorId, collect());

        return [
            'propuesto_id' => VinculoDeLaDeclaracion::proponer($contratos, $tipo, $fecha)?->id,
            'vinculos'     => $contratos->reverse()->values()->map(fn (ContratoServidor $c) => [
                'id'       => $c->id,
                'etiqueta' => $c->tipo_nombramiento->etiqueta(),
                'cargo'    => $c->puesto?->cargo?->nombre,
                'desde'    => $c->fecha_inicio?->toDateString(),
                'hasta'    => $c->fecha_fin?->toDateString(),
                // El formulario recuerda revisar en la constancia si es
                // Persona Expuesta Políticamente (Talento Humano, 2026-12-24).
                'nivel_jerarquico_superior' => $c->tipo_nombramiento === TipoNombramiento::ELECCION_POPULAR
                    || (bool) $c->puesto?->esNivelJerarquicoSuperior(),
            ])->all(),
        ];
    }

    /**
     * @param  Filtros  $filtros
     * @return Builder<DeclaracionJuramentada>
     */
    private function filtrar(array $filtros): Builder
    {
        $consulta = DeclaracionJuramentada::query()
            // Sin las de fichas eliminadas.
            ->whereHas('servidor')
            ->when($filtros['desde'] ?? null, fn (Builder $q, string $d) => $q->whereDate('fecha_declaracion', '>=', $d))
            ->when($filtros['hasta'] ?? null, fn (Builder $q, string $h) => $q->whereDate('fecha_declaracion', '<=', $h))
            ->when($filtros['tipo'] ?? null, fn (Builder $q, string $t) => $q->where('tipo_declaracion', $t))
            ->when(EstadoDeclaracion::tryFrom($filtros['estado'] ?? ''), fn (Builder $q, EstadoDeclaracion $e) => match ($e) {
                EstadoDeclaracion::POR_INFORMAR => $q->whereNull('envio_id'),
                EstadoDeclaracion::EN_ARCHIVO   => $q->whereHas('envio', fn (Builder $s) => $s->whereNull('subido_en')),
                EstadoDeclaracion::INFORMADA    => $q->whereHas('envio', fn (Builder $s) => $s->whereNotNull('subido_en')),
            });

        $this->buscar($consulta, $filtros['buscar'] ?? null);

        // El vínculo no es una columna: sale de la regla. Se resuelve para lo
        // que ya pasó los otros filtros.
        if ($vinculo = $filtros['vinculo'] ?? null) {
            $ids = self::informar((clone $consulta)->with('servidor')->get())
                ->filter(fn (DeclaracionInformada $f) => $f->vinculo?->tipo_nombramiento->value === $vinculo)
                ->map(fn (DeclaracionInformada $f) => $f->declaracion->id);
            $consulta->whereIn('id', $ids);
        }

        return $consulta;
    }

    /**
     * Por nombre, cédula o código. Cada palabra tiene que estar en alguna de
     * las columnas, como en el listado del expediente.
     *
     * @param  Builder<DeclaracionJuramentada>  $consulta
     */
    private function buscar(Builder $consulta, ?string $texto): void
    {
        foreach (preg_split('/\s+/', trim((string) $texto), -1, PREG_SPLIT_NO_EMPTY) as $palabra) {
            $patron = '%'.addcslashes($palabra, '%_\\').'%';
            $consulta->where(fn (Builder $q) => $q
                ->where('codigo_barras', 'ilike', $patron)
                ->orWhereHas('servidor', fn (Builder $s) => $s->whereAny(self::COLUMNAS_BUSQUEDA, 'ilike', $patron)));
        }
    }
}
