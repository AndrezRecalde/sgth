<?php

namespace App\Services\InventarioTi;

use App\Contracts\InventarioTi\BienInformaticoServiceInterface;
use App\Contracts\InventarioTi\CustodiaServiceInterface;
use App\Enums\EstadoBien;
use App\Enums\EstadoPrestamo;
use App\Exceptions\ReglaNegocioException;
use App\Models\InventarioTi\AsignacionBien;
use App\Models\InventarioTi\BienInformatico;
use App\Models\InventarioTi\Constatacion;
use App\Models\InventarioTi\MantenimientoBien;
use App\Models\InventarioTi\PrestamoItem;
use App\Models\InventarioTi\SubtipoBien;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * La ficha de un equipo (docs/diseno-subsistema-tic.md, 4.2; fase 1.1).
 *
 * Salió de `InventarioTiService`, que seguía con la custodia, el acta, el
 * historial y la baja: esas partes se rehacen en sus fases (1.3, 1.5, 1.6).
 *
 * Reglas que viven aquí y no en la policy, para que ningún atajo de rol las
 * salte:
 * - el estado `en_uso`/`disponible` sale de la custodia y la baja tiene su
 *   propio trámite;
 * - un componente cuelga de un equipo principal, y solo un nivel;
 * - un equipo prestable no tiene custodio: está en TIC.
 */
final class BienInformaticoService implements BienInformaticoServiceInterface
{
    public function __construct(
        private readonly UbicacionesBienService $ubicaciones,
        private readonly VidaUtilBien $vidaUtil,
        private readonly CustodiaServiceInterface $custodia,
    ) {}

    /** Lo que el listado y la ficha muestran de cada equipo. */
    private const RELACIONES = [
        'tipo:id,nombre,anios_vida_util,ficha', 'subtipo:id,tipo_bien_id,nombre', 'marca:id,nombre',
        'ubicacion:id,sede,piso', 'unidadAdministrativa:id,nombre,acronimo',
        'contratoVigencia:id,proceso,fecha_fin',
        'asignacionVigente.servidor:id,nombre,apellido,cedula,unidad_administrativa_id',
        'asignacionVigente.servidor.unidadAdministrativa:id,nombre,acronimo',
    ];

    public function listar(array $filtros): LengthAwarePaginator
    {
        $porPagina = min(max((int) ($filtros['per_page'] ?? 20), 1), 100);

        return $this->consulta($filtros)->with(self::RELACIONES)->withCount('componentes')->paginate($porPagina);
    }

    public function paraEtiquetas(array $filtros, int $maximo): Collection
    {
        $query = $this->consulta($filtros);
        if (! empty($filtros['ids'])) {
            $ids = is_array($filtros['ids']) ? $filtros['ids'] : explode(',', (string) $filtros['ids']);
            $query->whereKey(array_map('intval', $ids));
        }

        $total = (clone $query)->count();
        if ($total === 0) {
            throw new ReglaNegocioException('Ningún equipo coincide con el filtro: no hay etiquetas que imprimir.');
        }
        if ($total > $maximo) {
            throw new ReglaNegocioException("El filtro deja {$total} equipos y se imprimen hasta {$maximo} etiquetas de una vez: acote la búsqueda.");
        }

        return $query->with(['tipo:id,nombre', 'marca:id,nombre'])->get();
    }

    /** El filtro del listado, que también eligen las etiquetas en lote. */
    private function consulta(array $filtros): Builder
    {
        $query = BienInformatico::query()
            ->orderBy('codigo_institucional')
            ->orderBy('id');

        if (! empty($filtros['search'])) {
            $termino = '%' . trim((string) $filtros['search']) . '%';

            // Lo que se lee en la etiqueta, en la placa del fabricante o en la
            // pantalla del equipo, y el nombre de quien lo tiene.
            $query->where(function (Builder $q) use ($termino) {
                foreach (['codigo_institucional', 'codigo_anterior', 'numero_serie', 'modelo', 'nombre_red', 'usuario_dominio'] as $columna) {
                    $q->orWhere($columna, 'ilike', $termino);
                }
                // El número de soporte del sistema antiguo (D1), en la custodia
                // o en un mantenimiento: con él se cruza un memorando viejo.
                $q->orWhereHas('asignaciones', fn (Builder $a) => $a->where('soporte_anterior', 'ilike', $termino))
                    ->orWhereHas('mantenimientos', fn (Builder $m) => $m->where('soporte_anterior', 'ilike', $termino));
                $q->orWhereHas('asignacionVigente.servidor', fn (Builder $s) => $s
                    ->where('nombre', 'ilike', $termino)
                    ->orWhere('apellido', 'ilike', $termino)
                    ->orWhere('cedula', 'ilike', $termino)
                    ->orWhereRaw("concat(apellido, ' ', nombre) ilike ?", [$termino]));
            });
        }

        foreach (['tipo_bien_id', 'subtipo_bien_id', 'marca_id', 'ubicacion_id', 'contrato_vigencia_id', 'estado_operativo', 'condicion_fisica'] as $campo) {
            if (! empty($filtros[$campo])) {
                $query->where($campo, $filtros[$campo]);
            }
        }

        if (isset($filtros['prestable']) && $filtros['prestable'] !== '') {
            $query->where('prestable', filter_var($filtros['prestable'], FILTER_VALIDATE_BOOLEAN));
        }

        if (! empty($filtros['custodio_id'])) {
            $query->whereHas('asignacionVigente', fn (Builder $q) => $q->where('servidor_id', $filtros['custodio_id']));
        }

        if (! empty($filtros['sin_custodio'])) {
            $query->whereDoesntHave('asignacionVigente');
        }

        // La unidad de un equipo es la de quien lo tiene; la del propio equipo
        // solo vale mientras nadie lo tenga.
        if (! empty($filtros['unidad_administrativa_id'])) {
            $unidad = (int) $filtros['unidad_administrativa_id'];
            $query->where(fn (Builder $q) => $q
                ->whereHas('asignacionVigente.servidor', fn (Builder $s) => $s->where('unidad_administrativa_id', $unidad))
                ->orWhere(fn (Builder $sin) => $sin
                    ->whereDoesntHave('asignacionVigente')
                    ->where('unidad_administrativa_id', $unidad)));
        }

        if (! empty($filtros['solo_principales'])) {
            $query->whereNull('bien_padre_id');
        }

        return $query;
    }

    public function obtener(int $id): BienInformatico
    {
        return BienInformatico::with([
            ...self::RELACIONES,
            'origen',
            'padre:id,codigo_institucional,modelo,tipo_bien_id',
            'padre.tipo:id,nombre',
            'componentes:id,bien_padre_id,codigo_institucional,modelo,tipo_bien_id,estado_operativo',
            'componentes.tipo:id,nombre',
            'bajaVigente',
        ])->withCount('componentes')->findOrFail($id);
    }

    public function registrar(array $datos): BienInformatico
    {
        $custodia = $datos['custodia'] ?? null;
        unset($datos['custodia']);

        return DB::transaction(function () use ($datos, $custodia) {
            $this->validarSubtipo($datos['tipo_bien_id'], $datos['subtipo_bien_id'] ?? null);
            $this->validarPadre(null, $datos['bien_padre_id'] ?? null);
            $this->validarAltaEnSitio($datos);

            $estado = isset($datos['estado_operativo'])
                ? EstadoBien::from($datos['estado_operativo'])
                : EstadoBien::DISPONIBLE;

            $bien = BienInformatico::create([
                ...$datos,
                'estado_operativo'    => $estado->esDeCustodia() ? EstadoBien::DISPONIBLE : $estado,
                'codigo_qr'           => $this->codigoQr($datos['codigo_institucional']),
                'fecha_fin_vida_util' => $this->finDeVidaUtil($datos),
                'created_by'          => auth()->id(),
            ]);

            // Entregarlo ya en custodia (2026-12-17), con las reglas de la
            // entrega. Si no se puede entregar, el equipo tampoco queda: no
            // hay un alta a medias. Queda donde dice la ficha.
            if ($custodia) {
                $this->custodia->entregar([...$custodia, 'bien_informatico_id' => $bien->id]);
            }

            return $this->obtener($bien->id);
        });
    }

    /**
     * El alta en sitio (D5) va a una constatación abierta y queda en su lugar:
     * es lo que después la marca como «Registrado en sitio».
     */
    private function validarAltaEnSitio(array $datos): void
    {
        if (empty($datos['constatacion_alta_id'])) {
            return;
        }

        $c = Constatacion::findOrFail($datos['constatacion_alta_id']);
        if (! $c->enCurso()) {
            throw ValidationException::withMessages(['constatacion_alta_id' => 'Esa constatación ya se cerró: registre el equipo como un alta normal.']);
        }
        if ((int) ($datos['ubicacion_id'] ?? 0) !== (int) $c->ubicacion_id) {
            throw ValidationException::withMessages(['ubicacion_id' => 'El equipo registrado en sitio queda en la ubicación de la constatación.']);
        }
    }

    public function actualizar(int $id, array $datos): BienInformatico
    {
        return DB::transaction(function () use ($id, $datos) {
            $bien = BienInformatico::lockForUpdate()->findOrFail($id);

            $tipo = $datos['tipo_bien_id'] ?? $bien->tipo_bien_id;
            $subtipo = array_key_exists('subtipo_bien_id', $datos) ? $datos['subtipo_bien_id'] : $bien->subtipo_bien_id;
            // Si cambia el tipo, el subtipo anterior deja de servir.
            if (isset($datos['tipo_bien_id']) && ! array_key_exists('subtipo_bien_id', $datos)
                && (int) $datos['tipo_bien_id'] !== (int) $bien->tipo_bien_id) {
                $subtipo = $datos['subtipo_bien_id'] = null;
            }
            $this->validarSubtipo($tipo, $subtipo);

            if (array_key_exists('bien_padre_id', $datos)) {
                $this->validarPadre($bien, $datos['bien_padre_id']);
            }

            if (array_key_exists('estado_operativo', $datos)) {
                $datos['estado_operativo'] = $this->nuevoEstado($bien, EstadoBien::from($datos['estado_operativo']));
            }

            if (! empty($datos['prestable']) && ! $bien->prestable) {
                $this->validarPrestable($bien);
            }
            // Salir del grupo de préstamo, o a mantenimiento, deja sin equipo a
            // quien ya lo tiene reservado o prestado.
            if ((array_key_exists('prestable', $datos) && ! $datos['prestable'] && $bien->prestable)
                || (isset($datos['estado_operativo']) && $datos['estado_operativo'] !== $bien->estado_operativo
                    && in_array($datos['estado_operativo'], [EstadoBien::EN_MANTENIMIENTO, EstadoBien::EN_GARANTIA, EstadoBien::EXTRAVIADO], true))) {
                $this->exigirSinPrestamosActivos($bien);
            }

            if (isset($datos['codigo_institucional']) && $datos['codigo_institucional'] !== $bien->codigo_institucional) {
                $datos['codigo_qr'] = $this->codigoQr($datos['codigo_institucional']);
            }

            $datos['fecha_fin_vida_util'] = $this->finDeVidaUtil([
                'tipo_bien_id'   => $tipo,
                'fecha_compra'   => array_key_exists('fecha_compra', $datos) ? $datos['fecha_compra'] : $bien->fecha_compra,
                'origen_bien_id' => array_key_exists('origen_bien_id', $datos) ? $datos['origen_bien_id'] : $bien->origen_bien_id,
            ]);
            $datos['updated_by'] = auth()->id();

            // La ubicación se cambia aparte: lleva a los componentes y queda
            // en el historial.
            $ubicacion = array_key_exists('ubicacion_id', $datos) ? $datos['ubicacion_id'] : $bien->ubicacion_id;
            unset($datos['ubicacion_id']);

            $bien->update($datos);
            $this->ubicaciones->mover($bien, $ubicacion, 'edicion');

            return $this->obtener($bien->id);
        });
    }

    /**
     * Borrar la ficha de un equipo registrado por error.
     *
     * Solo mientras no tenga historia: un equipo que ya se entregó, pasó por
     * mantenimiento o tiene componentes no es un error de digitación. Si salió
     * de servicio, va por «bajas».
     */
    public function retirar(int $id): void
    {
        DB::transaction(function () use ($id) {
            $bien = BienInformatico::lockForUpdate()->findOrFail($id);

            $asignaciones = AsignacionBien::where('bien_informatico_id', $bien->id)->count();
            $mantenimientos = MantenimientoBien::where('bien_informatico_id', $bien->id)->count();
            $componentes = $bien->componentes()->count();
            // Una baja, aunque se rechazara, es historia del equipo.
            $bajas = $bien->bajas()->count();

            if ($asignaciones > 0 || $mantenimientos > 0 || $componentes > 0 || $bajas > 0) {
                throw new ReglaNegocioException(
                    "El equipo «{$bien->codigo_institucional}» tiene historial "
                    . "({$asignaciones} asignación(es), {$mantenimientos} mantenimiento(s), {$componentes} componente(s) y {$bajas} baja(s)): "
                    . 'no puede borrarse del inventario. Si salió de servicio, regístrelo como baja.'
                );
            }

            $bien->delete();
        });
    }

    /** Que nadie lo tenga reservado ni prestado. */
    private function exigirSinPrestamosActivos(BienInformatico $bien): void
    {
        $folios = PrestamoItem::where('bien_informatico_id', $bien->id)
            ->whereHas('prestamo', fn (Builder $q) => $q->whereIn('estado', EstadoPrestamo::queBloquean()))
            ->with('prestamo:id,folio')
            ->get()
            ->pluck('prestamo.folio');

        if ($folios->isNotEmpty()) {
            throw new ReglaNegocioException(
                "El equipo «{$bien->codigo_institucional}» está reservado o prestado ({$folios->implode(', ')}): "
                . 'reciba o cancele esos préstamos antes.'
            );
        }
    }

    /**
     * El estado que pide una edición. `en_uso` y `disponible` no se eligen:
     * pedir cualquiera de los dos es «vuelve al servicio», y el sistema pone el
     * que corresponde a la custodia.
     */
    private function nuevoEstado(BienInformatico $bien, EstadoBien $pedido): EstadoBien
    {
        if ($bien->estado_operativo === EstadoBien::DADO_DE_BAJA) {
            throw new ReglaNegocioException('El equipo está dado de baja: su estado ya no cambia.');
        }

        if ($pedido === EstadoBien::DADO_DE_BAJA) {
            throw new ReglaNegocioException(
                'La baja de un equipo se registra en «bajas», con su informe técnico: no editando su estado.'
            );
        }

        return $pedido->esDeCustodia() ? $bien->estadoSegunCustodia() : $pedido;
    }

    private function validarSubtipo(int|string|null $tipoId, int|string|null $subtipoId): void
    {
        if ($subtipoId === null) {
            return;
        }

        if (! SubtipoBien::whereKey($subtipoId)->where('tipo_bien_id', $tipoId)->exists()) {
            throw new ReglaNegocioException('El subtipo elegido no corresponde al tipo de equipo.');
        }
    }

    /** Un componente cuelga de un equipo principal, y solo un nivel. */
    private function validarPadre(?BienInformatico $bien, int|string|null $padreId): void
    {
        if ($padreId === null) {
            return;
        }

        if ($bien && (int) $padreId === (int) $bien->id) {
            throw new ReglaNegocioException('Un equipo no puede ser componente de sí mismo.');
        }

        $padre = BienInformatico::findOrFail($padreId);

        if ($padre->bien_padre_id !== null) {
            throw new ReglaNegocioException(
                "«{$padre->codigo_institucional}» ya es componente de otro equipo: elija el equipo principal."
            );
        }

        if ($bien && $bien->componentes()->exists()) {
            throw new ReglaNegocioException(
                "«{$bien->codigo_institucional}» tiene componentes propios: no puede ser componente de otro equipo."
            );
        }
    }

    /** El grupo de préstamo está en TIC: un equipo con custodio no se presta. */
    private function validarPrestable(BienInformatico $bien): void
    {
        if ($bien->estado_operativo === EstadoBien::DADO_DE_BAJA) {
            throw new ReglaNegocioException('Un equipo dado de baja no se presta.');
        }

        if ($bien->asignacionVigente()->exists()) {
            throw new ReglaNegocioException(
                'El equipo tiene un custodio: para prestarlo, primero debe devolverse a TIC.'
            );
        }
    }

    private function codigoQr(string $codigo): string
    {
        return $codigo . '-QR';
    }

    /**
     * El fin de la vida útil: la compra (o la adquisición del origen, si no
     * hay fecha de compra) más los años del tipo. Null si falta cualquiera.
     *
     * @param  array<string, mixed>  $datos
     */
    /** El cálculo vive en `VidaUtilBien`, que también lo rehace al cambiar los años del tipo. */
    private function finDeVidaUtil(array $datos): ?Carbon
    {
        return $this->vidaUtil->fin($datos['tipo_bien_id'] ?? null, $datos['fecha_compra'] ?? null, $datos['origen_bien_id'] ?? null);
    }
}
