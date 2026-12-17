<?php

namespace App\Services\InventarioTi;

use App\Contracts\InventarioTi\MantenimientoServiceInterface;
use App\Enums\EstadoBaja;
use App\Enums\EstadoBien;
use App\Enums\Permiso;
use App\Enums\TipoMantenimiento;
use App\Exceptions\ReglaNegocioException;
use App\Models\InventarioTi\BienInformatico;
use App\Models\InventarioTi\CampaniaEquipo;
use App\Models\InventarioTi\CampaniaMantenimiento;
use App\Models\InventarioTi\ContratoVigencia;
use App\Models\InventarioTi\MantenimientoBien;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * El plan de mantenimiento preventivo por campaña (fase 5.1), como la pestaña
 * «Planificador de proyectos» del Excel de TIC: un lugar, uno o varios
 * técnicos, un período y los equipos, con su avance.
 *
 * - Desde el 2026-12-12 la ven y la marcan solo sus técnicos (todos los
 *   equipos, entre ellos); el jefe, el coordinador y el auditor ven todas.
 *   Cada mantenimiento queda a nombre de quien lo marca.
 * - Al crearla entran los equipos principales en servicio del lugar (y de la
 *   dirección con sus subunidades, si se acota); después se agregan o se quitan.
 * - Marcar un equipo como hecho registra un mantenimiento preventivo de verdad
 *   en su ficha. Si ese mantenimiento se anula desde la ficha, el equipo vuelve
 *   a contar como pendiente.
 * - Un equipo que no se pudo atender se omite con su motivo; al cerrar la
 *   campaña, lo pendiente queda como no realizado.
 * - La del proveedor (5.1b, P12) la hace la empresa de la vigencia
 *   tecnológica: solo entran equipos de su contrato, cada uno hecho es un
 *   mantenimiento del proveedor contado contra ese contrato, y no se registra
 *   después de que el contrato venció. Sin lugar, recorre todo el contrato.
 */
final class CampaniaMantenimientoService
{
    private const RELACIONES = [
        'ubicacion:id,sede,piso', 'unidad:id,nombre', 'tecnicos.servidor:id,nombre,apellido',
        'contrato:id,proceso,proveedor,fecha_inicio,fecha_fin',
    ];

    private const RELACIONES_BIEN = [
        'tipo:id,nombre', 'marca:id,nombre', 'ubicacion:id,sede,piso',
        'asignacionVigente.servidor:id,nombre,apellido',
    ];

    public function __construct(
        private readonly UbicacionesBienService $ubicaciones,
        private readonly MantenimientoServiceInterface $mantenimientos,
    ) {}

    /**
     * Todas, para el jefe, el coordinador y el auditor; para el técnico, solo
     * las que tiene asignadas.
     *
     * @return Collection<int, CampaniaMantenimiento>
     */
    public function listar(User $user): Collection
    {
        return CampaniaMantenimiento::with(self::RELACIONES)
            ->when(! $this->veTodas($user), fn (Builder $q) => $q->whereHas('tecnicos', fn (Builder $t) => $t->where('users.id', $user->id)))
            ->withCount([
                'equipos as total',
                'equipos as hechos' => fn (Builder $q) => $this->soloHechos($q),
                'equipos as omitidos' => fn (Builder $q) => $q->where('estado', CampaniaEquipo::OMITIDO),
            ])
            ->orderBy('cerrada')->orderByDesc('fecha_inicio')->orderByDesc('id')
            ->get();
    }

    public function crear(array $datos, User $user): CampaniaMantenimiento
    {
        $delProveedor = ($datos['realizado_por'] ?? MantenimientoBien::POR_TIC) === MantenimientoBien::POR_PROVEEDOR;
        if ($delProveedor) {
            $contrato = ContratoVigencia::findOrFail($datos['contrato_vigencia_id']);
            if ($contrato->fecha_fin && Carbon::parse($datos['fecha_inicio'])->gt($contrato->fecha_fin)) {
                throw new ReglaNegocioException("El contrato {$contrato->proceso} venció el {$contrato->fecha_fin->format('d/m/Y')}: una campaña después ya no cuenta contra él.");
            }
        }

        $tecnicos = $datos['tecnicos'] ?? [];
        unset($datos['tecnicos']);

        return DB::transaction(function () use ($datos, $tecnicos, $user, $delProveedor) {
            $c = CampaniaMantenimiento::create([
                ...$datos,
                'realizado_por'        => $delProveedor ? MantenimientoBien::POR_PROVEEDOR : MantenimientoBien::POR_TIC,
                'contrato_vigencia_id' => $delProveedor ? $datos['contrato_vigencia_id'] : null,
                'created_by'           => $user->id,
            ]);
            $c->tecnicos()->sync(array_values(array_unique(array_map('intval', $tecnicos))));
            $this->sumar($c, $this->esperados($c)->pluck('id'), $user);

            return $c;
        });
    }

    /** Los técnicos que vienen reemplazan a los que tenía: quien sale deja de verla. */
    public function actualizar(CampaniaMantenimiento $c, array $datos): CampaniaMantenimiento
    {
        $this->exigirAbierta($c);
        DB::transaction(function () use ($c, $datos) {
            if (array_key_exists('tecnicos', $datos)) {
                $c->tecnicos()->sync(array_values(array_unique(array_map('intval', $datos['tecnicos'] ?? []))));
                unset($datos['tecnicos']);
            }
            $c->update($datos);
        });

        return $c->unsetRelation('tecnicos');
    }

    /**
     * Que pueda verla y marcarla: el técnico, solo si la tiene asignada (403
     * con el motivo, si no). El jefe, el coordinador y el auditor, todas.
     */
    public function exigirAcceso(CampaniaMantenimiento $c, User $user): void
    {
        if (! $this->veTodas($user) && ! $c->tecnicos()->where('users.id', $user->id)->exists()) {
            throw new HttpException(403, "La campaña «{$c->nombre}» no le está asignada: la ven y la marcan sus técnicos.");
        }
    }

    /**
     * Cada equipo con lo que se hizo y el resumen. Cerrada, lo que quedó
     * pendiente se ve como no realizado.
     *
     * @return array{filas: list<array<string, mixed>>, resumen: array<string, int>}
     */
    public function detalle(CampaniaMantenimiento $c): array
    {
        $filas = $c->equipos()
            ->with([
                'bien' => fn ($q) => $q->with(self::RELACIONES_BIEN),
                'mantenimiento:id,fecha_mantenimiento,tecnico_id,realizado_por,anulado_en',
                'mantenimiento.tecnico.servidor:id,nombre,apellido',
                'actualizadoPor.servidor:id,nombre,apellido',
            ])
            ->get()
            ->map(fn (CampaniaEquipo $e) => $this->fila($c, $e))
            ->sortBy('codigo_institucional')
            ->values();

        $cuenta = fn (string $estado) => $filas->where('estado', $estado)->count();

        return [
            'filas'   => $filas->all(),
            'resumen' => [
                'total'         => $filas->count(),
                'hechos'        => $cuenta(CampaniaEquipo::HECHO),
                'pendientes'    => $cuenta(CampaniaEquipo::PENDIENTE),
                'omitidos'      => $cuenta(CampaniaEquipo::OMITIDO),
                'no_realizados' => $cuenta('no_realizado'),
            ],
        ];
    }

    /**
     * Suma equipos a la campaña, de cualquier lugar: los principales que no
     * están dados de baja ni tienen una baja en trámite (en la del proveedor,
     * solo los de su contrato). Los que ya estaban no se repiten.
     *
     * @param  list<int>  $bienIds
     */
    public function agregar(CampaniaMantenimiento $c, array $bienIds, User $user): int
    {
        $this->exigirAbierta($c);
        $bienes = BienInformatico::whereKey($bienIds)->get(['id', 'codigo_institucional', 'bien_padre_id', 'estado_operativo', 'contrato_vigencia_id']);

        $componentes = $bienes->whereNotNull('bien_padre_id');
        if ($componentes->isNotEmpty()) {
            throw new ReglaNegocioException('Los componentes se atienden con su equipo: ' . $componentes->pluck('codigo_institucional')->join(', ') . '.');
        }
        $deBaja = $bienes->filter(fn (BienInformatico $b) => $b->estado_operativo === EstadoBien::DADO_DE_BAJA);
        if ($deBaja->isNotEmpty()) {
            throw new ReglaNegocioException('Están dados de baja: ' . $deBaja->pluck('codigo_institucional')->join(', ') . '.');
        }
        $enTramite = BienInformatico::whereKey($bienes->pluck('id'))->whereHas('bajas', $this->bajaEnTramite(...))->pluck('codigo_institucional');
        if ($enTramite->isNotEmpty()) {
            throw new ReglaNegocioException('Tienen una baja en trámite: ' . $enTramite->join(', ') . '. No se les hace preventivo.');
        }
        // El proveedor solo atiende lo que cubre su contrato: lo demás no cuenta contra él.
        $fuera = $c->esDelProveedor()
            ? $bienes->filter(fn (BienInformatico $b) => (int) $b->contrato_vigencia_id !== (int) $c->contrato_vigencia_id)
            : collect();
        if ($fuera->isNotEmpty()) {
            throw new ReglaNegocioException('No están en el contrato ' . $c->contrato?->proceso . ': ' . $fuera->pluck('codigo_institucional')->join(', ') . '.');
        }

        return $this->sumar($c, $bienes->pluck('id'), $user);
    }

    /** Se quita un equipo que no se atendió; uno hecho ya tiene su mantenimiento en la ficha. */
    public function quitar(CampaniaMantenimiento $c, CampaniaEquipo $e): void
    {
        $this->exigirAbierta($c);
        $this->exigirDeLaCampania($c, $e);
        if ($e->estadoEfectivo() === CampaniaEquipo::HECHO) {
            throw new ReglaNegocioException('Ese equipo ya tiene su mantenimiento: para quitarlo, anule primero el mantenimiento desde su ficha.');
        }
        $e->delete();
    }

    /**
     * Marca como hechos los equipos elegidos: a cada uno le registra un
     * mantenimiento preventivo, con lo que dice la campaña (y la observación,
     * si la hay). Pueden estar pendientes u omitidos. En la de TIC queda a nombre
     * de quien lo marca (ver `quienLoHizo`); en la del proveedor, de la
     * empresa, contra su contrato.
     *
     * @param  list<int>  $itemIds
     */
    public function realizar(CampaniaMantenimiento $c, array $itemIds, array $datos, User $user): int
    {
        $this->exigirAcceso($c, $user);
        $this->exigirAbierta($c);
        $fecha = Carbon::parse($datos['fecha']);
        if ($fecha->lt($c->fecha_inicio)) {
            throw new ReglaNegocioException('La fecha no puede ser anterior al inicio de la campaña (' . $c->fecha_inicio->format('d/m/Y') . ').');
        }
        $contrato = $c->esDelProveedor() ? $c->contrato : null;
        if ($contrato?->fecha_fin && $fecha->gt($contrato->fecha_fin)) {
            throw new ReglaNegocioException("El contrato {$contrato->proceso} venció el {$contrato->fecha_fin->format('d/m/Y')}: lo que el proveedor haga después ya no cuenta contra él.");
        }

        $items = $this->elegidos($c, $itemIds);
        $hechos = $items->filter(fn (CampaniaEquipo $e) => $e->estadoEfectivo() === CampaniaEquipo::HECHO);
        if ($hechos->isNotEmpty()) {
            throw new ReglaNegocioException('Ya tienen su mantenimiento: ' . $hechos->map(fn (CampaniaEquipo $e) => $e->bien->codigo_institucional)->join(', ') . '.');
        }

        $descripcion = $c->descripcion . (empty($datos['observacion']) ? '' : '. ' . $datos['observacion']);

        $tecnico = $c->esDelProveedor() ? null : $this->quienLoHizo($c, $datos['tecnico_id'] ?? null, $user);

        return DB::transaction(function () use ($c, $items, $datos, $descripcion, $user, $tecnico) {
            foreach ($items as $e) {
                // El del proveedor va sin técnico y contra el contrato de la campaña.
                $m = $this->mantenimientos->registrar([
                    'bien_informatico_id'  => $e->bien_informatico_id,
                    'tipo_mantenimiento'   => TipoMantenimiento::PREVENTIVO->value,
                    'realizado_por'        => $c->realizado_por,
                    'contrato_vigencia_id' => $c->contrato_vigencia_id,
                    'fecha_mantenimiento'  => $datos['fecha'],
                    'tecnico_id'           => $tecnico,
                    'descripcion'          => mb_substr("Campaña «{$c->nombre}»: {$descripcion}", 0, 2000),
                ]);
                $e->update([
                    'estado' => CampaniaEquipo::HECHO, 'mantenimiento_bien_id' => $m->id,
                    'motivo_omision' => null, 'actualizado_por' => $user->id,
                ]);
            }

            return $items->count();
        });
    }

    /**
     * Los equipos que no se pudieron atender, con el motivo (no estaba, no lo
     * prestaron, está con el proveedor…). Siguen pudiendo marcarse como hechos.
     *
     * @param  list<int>  $itemIds
     */
    public function omitir(CampaniaMantenimiento $c, array $itemIds, string $motivo, User $user): int
    {
        $this->exigirAcceso($c, $user);
        $this->exigirAbierta($c);
        $items = $this->elegidos($c, $itemIds);
        $hechos = $items->filter(fn (CampaniaEquipo $e) => $e->estadoEfectivo() === CampaniaEquipo::HECHO);
        if ($hechos->isNotEmpty()) {
            throw new ReglaNegocioException('Ya tienen su mantenimiento, no se omiten: ' . $hechos->map(fn (CampaniaEquipo $e) => $e->bien->codigo_institucional)->join(', ') . '.');
        }

        CampaniaEquipo::whereKey($items->modelKeys())->update([
            'estado' => CampaniaEquipo::OMITIDO, 'mantenimiento_bien_id' => null,
            'motivo_omision' => $motivo, 'actualizado_por' => $user->id, 'updated_at' => now(),
        ]);

        return $items->count();
    }

    /** Cerrada ya no cambia; lo pendiente se ve como no realizado. */
    public function cerrar(CampaniaMantenimiento $c, User $user): CampaniaMantenimiento
    {
        $this->exigirAbierta($c);
        $c->update(['cerrada' => true, 'cerrada_por' => $user->id, 'cerrada_en' => now()]);

        return $c;
    }

    /** @return array<string, mixed> */
    public function cabecera(CampaniaMantenimiento $c): array
    {
        return [
            'id'          => $c->id,
            'nombre'      => $c->nombre,
            'descripcion' => $c->descripcion,
            'situacion'   => $c->situacion(),
            'realizado_por' => $c->realizado_por,
            'contrato_id' => $c->contrato_vigencia_id,
            'contrato'    => $c->contrato?->proceso,
            'proveedor'   => $c->contrato?->proveedor,
            // Hasta cuándo cuenta contra el contrato lo que haga el proveedor.
            'contrato_fin' => $c->contrato?->fecha_fin?->toDateString(),
            'ubicacion_id' => $c->ubicacion_id,
            'ubicacion'   => $c->ubicacion?->nombre,
            'unidad_id'   => $c->unidad_administrativa_id,
            'unidad'      => $c->unidad?->nombre,
            // Los que la hacen; en la del proveedor, los que acompañan.
            'tecnicos'    => $c->tecnicos->map(fn (User $u) => ['id' => $u->id, 'nombre' => $u->nombre_completo])->values()->all(),
            'fecha_inicio' => $c->fecha_inicio->toDateString(),
            'fecha_fin'   => $c->fecha_fin->toDateString(),
            'cerrada_por' => $c->cerradaPor?->nombre_completo,
            'cerrada_en'  => $c->cerrada_en?->toIso8601String(),
            'total'       => $c->total ?? null,
            'hechos'      => $c->hechos ?? null,
            'omitidos'    => $c->omitidos ?? null,
        ];
    }

    /** @param  Collection<int, mixed>  $bienIds */
    private function sumar(CampaniaMantenimiento $c, Collection $bienIds, User $user): int
    {
        $ya = $c->equipos()->pluck('bien_informatico_id');
        $nuevos = $bienIds->map(fn ($id) => (int) $id)->diff($ya)->unique()->values();
        $ahora = now();

        CampaniaEquipo::insert($nuevos->map(fn (int $id) => [
            'campania_id' => $c->id, 'bien_informatico_id' => $id, 'estado' => CampaniaEquipo::PENDIENTE,
            'actualizado_por' => $user->id, 'created_at' => $ahora, 'updated_at' => $ahora,
        ])->all());

        return $nuevos->count();
    }

    /**
     * @param  list<int>  $itemIds
     * @return Collection<int, CampaniaEquipo>
     */
    private function elegidos(CampaniaMantenimiento $c, array $itemIds): Collection
    {
        $items = $c->equipos()->whereKey($itemIds)->with('bien:id,codigo_institucional', 'mantenimiento:id,anulado_en')->get();
        if ($items->count() !== count(array_unique($itemIds))) {
            throw new ReglaNegocioException('Algunos de los equipos elegidos no son de esta campaña.');
        }

        return $items;
    }

    /**
     * Lo que entra al crearla: los equipos principales en servicio del lugar
     * (y de la dirección con sus subunidades, si se acota). En la del
     * proveedor, solo los de su contrato; y sin lugar, todos los del contrato.
     */
    private function esperados(CampaniaMantenimiento $c): Builder
    {
        return $this->ubicaciones->principalesEn($c->ubicacion_id, $c->unidad_administrativa_id ? [(int) $c->unidad_administrativa_id] : [])
            // Un equipo que se va a dar de baja no se mantiene (D3 del plan de
            // correcciones de Tecnologías): el 001774, con su baja propuesta,
            // entraba a la campaña. La constatación sí lo cuenta: sigue ahí.
            ->whereDoesntHave('bajas', $this->bajaEnTramite(...))
            ->when($c->esDelProveedor(), fn (Builder $q) => $q->where('contrato_vigencia_id', $c->contrato_vigencia_id));
    }

    /** La baja propuesta o aprobada, la misma que `BienInformatico::bajaVigente`. */
    private function bajaEnTramite(Builder $q): Builder
    {
        return $q->whereIn('estado', [EstadoBaja::PROPUESTA->value, EstadoBaja::APROBADA->value]);
    }

    /** Hecho de verdad: con su mantenimiento sin anular (lo mismo que `CampaniaEquipo::estadoEfectivo`). */
    private function soloHechos(Builder $q): Builder
    {
        return $q->where('estado', CampaniaEquipo::HECHO)
            ->whereHas('mantenimiento', fn (Builder $m) => $m->whereNull('anulado_en'));
    }

    /** @return array<string, mixed> */
    private function fila(CampaniaMantenimiento $c, CampaniaEquipo $e): array
    {
        $b = $e->bien;
        $estado = $e->estadoEfectivo();
        $hecho = $estado === CampaniaEquipo::HECHO;

        return [
            'item_id'              => $e->id,
            'bien_id'              => $b->id,
            'codigo_institucional' => $b->codigo_institucional,
            'equipo'               => trim(implode(' ', array_filter([$b->tipo?->nombre, $b->marca?->nombre, $b->modelo]))),
            'custodio'             => $b->asignacionVigente?->servidor?->nombre_completo,
            'ubicacion'            => $b->ubicacion?->nombre,
            'estado'               => $c->cerrada && $estado === CampaniaEquipo::PENDIENTE ? 'no_realizado' : $estado,
            // Hecho y luego anulado desde la ficha: vuelve a pendiente y se avisa.
            'anulado'              => $e->estado === CampaniaEquipo::HECHO && ! $hecho,
            'mantenimiento_id'     => $hecho ? $e->mantenimiento_bien_id : null,
            'fecha'                => $hecho ? $e->mantenimiento->fecha_mantenimiento?->toDateString() : null,
            // El del proveedor no tiene técnico: lo hizo la empresa del contrato.
            'tecnico'              => $hecho
                ? ($e->mantenimiento->realizado_por === MantenimientoBien::POR_PROVEEDOR ? ($c->contrato?->proveedor ?? 'Proveedor de la vigencia') : $e->mantenimiento->tecnico?->nombre_completo)
                : null,
            'motivo_omision'       => $estado === CampaniaEquipo::OMITIDO ? $e->motivo_omision : null,
            'actualizado_por'      => $e->actualizadoPor?->nombre_completo,
            'actualizado_en'       => $e->updated_at?->toIso8601String(),
        ];
    }

    /** Las ve todas quien controla el inventario o no registra mantenimientos (el auditor); el técnico, las suyas. */
    private function veTodas(User $user): bool
    {
        return $user->can(Permiso::GESTIONAR_INVENTARIO_TI->value) || ! $user->can(Permiso::REGISTRAR_MANTENIMIENTO->value);
    }

    /**
     * A nombre de quién queda el mantenimiento. El técnico registra solo los
     * suyos (2026-12-12): queda a su nombre. El jefe y el coordinador eligen;
     * sin elegir, el técnico de la campaña si tiene uno solo.
     */
    private function quienLoHizo(CampaniaMantenimiento $c, mixed $elegido, User $user): int
    {
        if (! $user->can(Permiso::GESTIONAR_INVENTARIO_TI->value)) {
            if ($elegido !== null && (int) $elegido !== $user->id) {
                throw new ReglaNegocioException('Usted registra solo sus mantenimientos: el de otro técnico lo marca él o el jefe de TIC.');
            }

            return $user->id;
        }
        if ($elegido !== null) {
            return (int) $elegido;
        }
        $tecnicos = $c->tecnicos()->pluck('users.id');
        if ($tecnicos->count() !== 1) {
            throw new ReglaNegocioException($tecnicos->isEmpty() ? 'Elija qué técnico lo hizo: la campaña no tiene ninguno asignado.' : 'Elija qué técnico lo hizo: la campaña tiene varios.');
        }

        return (int) $tecnicos->first();
    }

    private function exigirAbierta(CampaniaMantenimiento $c): void
    {
        if ($c->cerrada) {
            throw new ReglaNegocioException('La campaña ya está cerrada: no se puede modificar.');
        }
    }

    private function exigirDeLaCampania(CampaniaMantenimiento $c, CampaniaEquipo $e): void
    {
        if ($e->campania_id !== $c->id) {
            throw new ReglaNegocioException('Ese equipo no es de esta campaña.');
        }
    }
}
