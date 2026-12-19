<?php

namespace App\Services\InventarioTi;

use App\Enums\EstadoPrestamo;
use App\Enums\EstadoTicket;
use App\Enums\Permiso;
use App\Models\Helpdesk\Ticket;
use App\Models\InventarioTi\BienInformatico;
use App\Models\InventarioTi\ConstatacionItem;
use App\Models\InventarioTi\MantenimientoBien;
use App\Models\InventarioTi\PrestamoItem;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * Lo que el Historial de la ficha suma desde el 2026-12-19 (D15,
 * docs/diseno-mantenimientos-y-proveedor-tic.md §3A): los tickets del equipo,
 * el resumen del último año, sus préstamos y la última constatación en que se
 * encontró.
 */
class ActividadDelEquipoService
{
    /**
     * Los préstamos en que el equipo salió o tiene fecha para salir. Los
     * pedidos sin aprobar, los rechazados, los cancelados y los no retirados
     * nunca lo tuvieron fuera.
     */
    private const PRESTAMOS_QUE_CUENTAN = [EstadoPrestamo::RESERVADO, EstadoPrestamo::EN_CURSO, EstadoPrestamo::DEVUELTO];

    /**
     * @return array{
     *     tickets: list<array<string, mixed>>,
     *     resumen: array{tickets: int, mantenimientos: int},
     *     prestamos: list<array<string, mixed>>|null,
     *     constatacion: array{encontrado: array<string, mixed>|null, no_encontrado_despues: array<string, mixed>|null},
     * }
     */
    public function paraLaFicha(BienInformatico $bien, User $user): array
    {
        return [
            'tickets'      => $this->tickets($bien, $user),
            'resumen'      => $this->resumen($bien),
            'prestamos'    => $this->prestamos($bien, $user),
            'constatacion' => $this->constatacion($bien),
        ];
    }

    /**
     * Todos los tickets ligados al equipo, también las actividades relevantes
     * y los anulados: el historial no esconde nada. Quien ve la ficha ve la
     * lista; `puede_abrir` dice si el folio le abre el ticket en la bandeja,
     * que es la regla de `TicketPolicy::view` para quien atiende la mesa de
     * ayuda (el solicitante ve el suyo en el Portal, no en TIC).
     *
     * @return list<array<string, mixed>>
     */
    private function tickets(BienInformatico $bien, User $user): array
    {
        $atiende = $user->canAny([Permiso::GESTIONAR_TICKETS->value, Permiso::VER_TICKETS_TODOS->value]);

        return Ticket::with(['tecnico:id,usuario_ti,email,servidor_id', 'tecnico.servidor:id,nombre,apellido'])
            ->withExists(['mantenimientos as dejo_mantenimiento' => fn (Builder $q) => $q->whereNull('anulado_en')])
            ->where('bien_informatico_id', $bien->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (Ticket $t) => [
                'id'                    => $t->id,
                'codigo_ticket'         => $t->codigo_ticket,
                'fecha'                 => $t->created_at?->toIso8601String(),
                'asunto'                => $t->asunto,
                'estado'                => $t->estado->value,
                'estado_etiqueta'       => $t->estado->etiqueta(),
                'tecnico'               => $t->tecnico?->nombre_completo,
                'tipo_soporte'          => $t->tipo_soporte?->value,
                'tipo_soporte_etiqueta' => $t->tipo_soporte?->etiqueta(),
                'actividad_relevante'   => $t->esActividadRelevante(),
                'dejo_mantenimiento'    => (bool) $t->dejo_mantenimiento,
                'puede_abrir'           => $atiende && $user->can('view', $t),
            ])
            ->values()
            ->all();
    }

    /**
     * Cuánto se ha atendido el equipo en los últimos 12 meses. Sin los
     * tickets anulados ni los mantenimientos anulados: no pasaron.
     *
     * @return array{tickets: int, mantenimientos: int}
     */
    private function resumen(BienInformatico $bien): array
    {
        $desde = now()->subYear();

        return [
            'tickets' => Ticket::where('bien_informatico_id', $bien->id)
                ->where('estado', '!=', EstadoTicket::ANULADO->value)
                ->where('created_at', '>=', $desde)
                ->count(),
            'mantenimientos' => MantenimientoBien::vigentes()
                ->where('bien_informatico_id', $bien->id)
                ->where('fecha_mantenimiento', '>=', $desde->toDateString())
                ->count(),
        ];
    }

    /**
     * Los préstamos del equipo, del más reciente al más antiguo. Null si quien
     * consulta no ve los préstamos (desde el 2026-12-12 no bastan los permisos
     * del inventario) o si el equipo no se presta ni se prestó nunca.
     *
     * @return list<array<string, mixed>>|null
     */
    private function prestamos(BienInformatico $bien, User $user): ?array
    {
        if (! $user->canAny([Permiso::VER_PRESTAMOS->value, Permiso::GESTIONAR_PRESTAMOS->value])) {
            return null;
        }

        $items = PrestamoItem::with(['prestamo:id,folio,servidor_id,estado', 'prestamo.servidor:id,nombre,apellido'])
            ->where('bien_informatico_id', $bien->id)
            ->whereHas('prestamo', fn (Builder $q) => $q->whereIn('estado', array_map(fn (EstadoPrestamo $e) => $e->value, self::PRESTAMOS_QUE_CUENTAN)))
            ->orderByDesc('inicio')
            ->orderByDesc('id')
            ->get();

        if ($items->isEmpty() && ! $bien->prestable) {
            return null;
        }

        return $items->map(fn (PrestamoItem $i) => [
            'id'                   => $i->prestamo->id,
            'folio'                => $i->prestamo->folio,
            'servidor'             => $i->prestamo->servidor ? trim("{$i->prestamo->servidor->apellido} {$i->prestamo->servidor->nombre}") : null,
            'estado'               => $i->prestamo->estado->value,
            'estado_etiqueta'      => $i->prestamo->estado->etiqueta(),
            'inicio'               => $i->inicio?->toIso8601String(),
            'fin'                  => $i->fin?->toIso8601String(),
            'condicion_devolucion' => $i->condicion_devolucion?->etiqueta(),
            'novedad'              => $i->novedad,
        ])->values()->all();
    }

    /**
     * La última constatación en que se encontró el equipo y, si después hubo
     * una que lo dio por no encontrado, también esa: decir solo la primera
     * haría creer que sigue a la vista.
     *
     * @return array{encontrado: array<string, mixed>|null, no_encontrado_despues: array<string, mixed>|null}
     */
    private function constatacion(BienInformatico $bien): array
    {
        // Un equipo pasa por pocas constataciones: se ordenan aquí. El
        // escaneado tiene su hora; el no encontrado, la del cierre.
        $items = ConstatacionItem::with('constatacion:id,nombre,estado,cerrada_en')
            ->where('bien_informatico_id', $bien->id)
            ->get()
            ->map(fn (ConstatacionItem $i) => ['item' => $i, 'fecha' => $i->escaneado_en ?? $i->constatacion->cerrada_en ?? $i->created_at])
            ->sortBy([['fecha', 'desc'], [fn (array $a, array $b) => $b['item']->id <=> $a['item']->id]])
            ->values();

        $encontrado = $items->first(fn (array $f) => $f['item']->resultado !== 'no_encontrado');
        $perdido = $items->first(fn (array $f) => $f['item']->resultado === 'no_encontrado'
            && ($encontrado === null || $f['fecha']->gt($encontrado['fecha'])));

        return [
            'encontrado'            => $encontrado ? $this->filaConstatacion($encontrado['item'], $encontrado['fecha']) : null,
            'no_encontrado_despues' => $perdido ? $this->filaConstatacion($perdido['item'], $perdido['fecha']) : null,
        ];
    }

    /** @return array<string, mixed> */
    private function filaConstatacion(ConstatacionItem $i, CarbonInterface $fecha): array
    {
        return [
            'id'                 => $i->constatacion->id,
            'nombre'             => $i->constatacion->nombre,
            // El día, en la hora de Ecuador: la ficha lo lee como fecha.
            'fecha'              => $fecha->copy()->setTimezone(config('app.timezone'))->toDateString(),
            'en_curso'           => $i->constatacion->enCurso(),
            'resultado'          => $i->resultado,
            'resultado_etiqueta' => ConstatacionItem::RESULTADOS[$i->resultado] ?? $i->resultado,
        ];
    }
}
