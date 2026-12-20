<?php

namespace App\Services\Tic;

use App\Enums\Permiso;
use App\Enums\TipoMovimientoConsumible;
use App\Models\Helpdesk\EscalamientoProveedor;
use App\Models\Helpdesk\Ticket;
use App\Models\InventarioTi\BajaBien;
use App\Models\InventarioTi\BienInformatico;
use App\Models\InventarioTi\ConstatacionItem;
use App\Models\InventarioTi\MantenimientoBien;
use App\Models\InventarioTi\MovimientoConsumible;
use App\Models\InventarioTi\PrestamoEquipo;
use App\Models\User;
use App\Services\Helpdesk\Tickets\MetricasTickets;
use Carbon\Carbon;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

/**
 * Las actividades de soporte técnico de una persona de TIC en un rango de
 * fechas (pedido del 2026-12-11): lo que ya registró el sistema al hacer el
 * trabajo, sin anotarlo dos veces.
 *
 * - Tickets que resolvió (`resuelto_por`, `resuelto_en`), con el tipo del
 *   mantenimiento que dejaron en la ficha del equipo, si dejaron uno.
 * - Actividades relevantes que le encargó el Jefe de TIC y realizó
 *   (2026-12-14), aparte de los tickets y fuera de los indicadores.
 * - Mantenimientos a su nombre, sin los anulados ni los de un ticket que ya
 *   está en el informe (2026-12-14): salían dos veces, como ticket y como
 *   mantenimiento. Quedan los de las campañas de preventivo y los sueltos.
 * - Préstamos que entregó y que recibió de vuelta.
 * - Consumibles que entregó, sin las entregas anuladas.
 * - Bajas que propuso con su informe técnico.
 * - Constataciones: una fila por recorrido y día, con cuántos equipos
 *   escaneó; equipo por equipo llenaban el informe.
 * - Con el proveedor (2026-12-20; docs/diseno-mantenimientos-y-proveedor-tic.md,
 *   §4.10): lo que escaló, y lo que gestionó como administrador del contrato
 *   o su suplente (el veredicto, o la devolución a TIC). El ticket que
 *   resolvió el veredicto no cuenta como un ticket que él resolvió.
 *
 * Y los indicadores de calidad de sus tickets (2026-12-11): sobre los que él
 * resolvió en el rango —los mismos del detalle—, con `MetricasTickets`, las
 * cuentas del reporte de la mesa de ayuda y del tablero.
 */
final class ActividadesSoporteService
{
    public function __construct(private readonly MetricasTickets $metricas) {}

    public const TIPOS = [
        'ticket'        => 'Ticket resuelto',
        'actividad'     => 'Actividad relevante',
        'mantenimiento' => 'Mantenimiento',
        'entrega'       => 'Préstamo entregado',
        'recepcion'     => 'Préstamo recibido',
        'consumible'    => 'Consumible entregado',
        'baja'          => 'Baja propuesta',
        'constatacion'  => 'Constatación física',
        'escalamiento'  => 'Escalado al proveedor',
        'gestion_proveedor' => 'Gestionado con el proveedor',
    ];

    /** Los mismos, como encabezado de un total («Tickets resueltos: 3»). */
    public const TOTALES = [
        'ticket'        => 'Tickets resueltos',
        'actividad'     => 'Actividades relevantes',
        'mantenimiento' => 'Mantenimientos',
        'entrega'       => 'Préstamos entregados',
        'recepcion'     => 'Préstamos recibidos',
        'consumible'    => 'Consumibles entregados',
        'baja'          => 'Bajas propuestas',
        'constatacion'  => 'Constataciones físicas',
        'escalamiento'  => 'Escalados al proveedor',
        'gestion_proveedor' => 'Gestionados con el proveedor',
    ];

    private const RELACIONES_DEL_PROVEEDOR = [
        'ticket:id,codigo_ticket,asunto,bien_informatico_id', 'ticket.bien:id,codigo_institucional', 'contrato:id,proceso,proveedor',
    ];

    /** Los permisos del trabajo de soporte: quien tiene alguno, tiene actividades que ver. */
    public const PERMISOS_DE_SOPORTE = [
        Permiso::GESTIONAR_TICKETS, Permiso::REGISTRAR_MANTENIMIENTO,
        Permiso::GESTIONAR_INVENTARIO_TI, Permiso::OPERAR_INVENTARIO_TI, Permiso::GESTIONAR_PRESTAMOS,
    ];

    /**
     * @return array{tecnico: array{id: int, nombre: string}, desde: string, hasta: string,
     *               resumen: array<string, int>, indicadores: array<string, mixed>, actividades: list<array<string, mixed>>}
     */
    public function generar(User $tecnico, Carbon $desde, Carbon $hasta): array
    {
        // Los tickets y las actividades ya llevan el tipo del mantenimiento que
        // dejaron: ese mantenimiento no se repite como fila aparte.
        $tickets = $this->tickets($tecnico, $desde, $hasta);
        $relevantes = $this->actividadesRelevantes($tecnico, $desde, $hasta);
        $actividades = collect()
            ->concat($tickets)
            ->concat($relevantes)
            ->concat($this->mantenimientos($tecnico, $desde, $hasta, $tickets->concat($relevantes)->pluck('id')->all()))
            ->concat($this->prestamos($tecnico, $desde, $hasta))
            ->concat($this->consumibles($tecnico, $desde, $hasta))
            ->concat($this->bajas($tecnico, $desde, $hasta))
            ->concat($this->constataciones($tecnico, $desde, $hasta))
            ->concat($this->escalamientos($tecnico, $desde, $hasta))
            ->concat($this->gestionesConElProveedor($tecnico, $desde, $hasta))
            // Por día y, dentro del día, por hora; lo que no tiene hora va al
            // principio. La hora solo ordena: el informe no la muestra (pedido
            // del 2026-12-11).
            ->sortBy(fn (array $a) => $a['fecha'] . ' ' . ($a['hora'] ?? '00:00') . ' ' . $a['tipo'] . ' ' . $a['referencia'])
            ->map(fn (array $a) => Arr::except($a, 'hora'))
            ->values();

        return [
            'tecnico'     => ['id' => $tecnico->id, 'nombre' => $tecnico->nombre_completo],
            'desde'       => $desde->toDateString(),
            'hasta'       => $hasta->toDateString(),
            'resumen'     => collect(self::TIPOS)->map(fn ($etiqueta, string $tipo) => $actividades->where('tipo', $tipo)->count())->all(),
            'indicadores' => $this->indicadores($tecnico, $desde, $hasta),
            'actividades' => $actividades->all(),
        ];
    }

    /**
     * Cómo resolvió sus tickets en el rango: cuántos, cuántos dentro del plazo
     * del SLA, en cuántas horas hábiles en promedio —sin la espera del
     * usuario—, cómo lo calificaron y cuántos se volvieron a abrir.
     *
     * @return array{resueltos: int, cumplimiento_sla: ?int, horas_resolucion: ?float, satisfaccion: ?float, encuestas: int, reabiertos: int}
     */
    private function indicadores(User $tecnico, Carbon $desde, Carbon $hasta): array
    {
        // Sin las actividades relevantes: no tienen SLA ni encuesta. Sin los
        // que resolvió el proveedor: la solución no es suya.
        $suyos = Ticket::deAtencion()->conSolucionDeTic()->where('resuelto_por', $tecnico->id);
        $m = $this->metricas->delPeriodo($suyos, $desde, $hasta);

        return [
            'resueltos'        => $m['resueltos'],
            'cumplimiento_sla' => $m['cumplimiento_sla'],
            'horas_resolucion' => $m['horas_resolucion'],
            'satisfaccion'     => $m['satisfaccion'],
            'encuestas'        => $m['encuestas'],
            'reabiertos'       => (clone $suyos)->whereBetween('resuelto_en', [$desde, $hasta])->where('reabierto_veces', '>', 0)->count(),
        ];
    }

    /**
     * Quienes hacen trabajo de soporte, para elegir de quién se ve el
     * informe. Activos y por nombre.
     *
     * @return list<array{id: int, nombre: string}>
     */
    public function tecnicos(): array
    {
        return User::permission(array_map(fn (Permiso $p) => $p->value, self::PERMISOS_DE_SOPORTE))
            ->where('activo', true)
            ->with('servidor:id,nombre,apellido')
            ->get()
            ->map(fn (User $u) => ['id' => $u->id, 'nombre' => $u->nombre_completo])
            ->sortBy('nombre', SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->all();
    }

    /** @return Collection<int, array<string, mixed>> */
    private function tickets(User $tecnico, Carbon $desde, Carbon $hasta): Collection
    {
        return Ticket::with([
            'categoria:id,nombre', 'solicitante:id,nombre,apellido', 'bien:id,codigo_institucional',
            'mantenimientos' => fn ($q) => $q->vigentes()->select('id', 'ticket_id', 'tipo_mantenimiento')->orderBy('id'),
        ])
            ->deAtencion()
            // El que resolvió el proveedor sale como gestión con el proveedor.
            ->conSolucionDeTic()
            ->where('resuelto_por', $tecnico->id)
            ->whereBetween('resuelto_en', [$desde, $hasta])
            ->get()
            ->map(fn (Ticket $t) => $this->fila('ticket', $t->resuelto_en, true, $t->codigo_ticket, $t->id,
                $t->asunto,
                collect([
                    $t->categoria?->nombre,
                    $t->solicitante ? "Solicitante: {$t->solicitante->apellido} {$t->solicitante->nombre}" : null,
                    $t->bien ? "Equipo {$t->bien->codigo_institucional}" : null,
                    $this->queHizo($t),
                    $t->solucion ? "Solución: {$t->solucion}" : null,
                ])->filter()->join(' · ')));
    }

    /**
     * El tipo de soporte (2026-12-19), que ya dice el mantenimiento si fue uno.
     * Los resueltos antes de existir dicen el mantenimiento que dejaron.
     */
    private function queHizo(Ticket $t): ?string
    {
        return $t->tipo_soporte?->etiqueta() ?? $this->mantenimientoDelTicket($t);
    }

    /** «Mantenimiento correctivo», o «… correctivo y preventivo» si se resolvió dos veces. */
    private function mantenimientoDelTicket(Ticket $t): ?string
    {
        $tipos = $t->mantenimientos->map(fn (MantenimientoBien $m) => mb_strtolower($m->tipo_mantenimiento->etiqueta()))->unique()->values();

        return $tipos->isEmpty() ? null : 'Mantenimiento ' . $tipos->join(', ', ' y ');
    }

    /**
     * Lo que le encargó el Jefe de TIC y realizó (2026-12-14), el día en que
     * lo hizo: el de `resuelto_en`, que es el que dio al registrarla ya hecha.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function actividadesRelevantes(User $tecnico, Carbon $desde, Carbon $hasta): Collection
    {
        return Ticket::with([
            'solicitante:id,nombre,apellido', 'bien:id,codigo_institucional',
            'mantenimientos' => fn ($q) => $q->vigentes()->select('id', 'ticket_id', 'tipo_mantenimiento')->orderBy('id'),
        ])
            ->actividadesRelevantes()
            ->where('resuelto_por', $tecnico->id)
            ->whereBetween('resuelto_en', [$desde, $hasta])
            ->get()
            ->map(fn (Ticket $t) => $this->fila('actividad', $t->resuelto_en, true, $t->codigo_ticket, $t->id,
                $t->asunto,
                collect([
                    $this->quienLaPidio($t),
                    $t->referencia_pedido ? "Referencia: {$t->referencia_pedido}" : null,
                    $t->bien ? "Equipo {$t->bien->codigo_institucional}" : null,
                    $this->queHizo($t),
                    $t->solucion ? "Lo realizado: {$t->solucion}" : null,
                ])->filter()->join(' · ')));
    }

    /** «Lo pidió Estupiñán Mariana el 10/12/2026». */
    private function quienLaPidio(Ticket $t): string
    {
        return collect([
            'Lo pidió',
            $t->solicitante ? "{$t->solicitante->apellido} {$t->solicitante->nombre}" : null,
            $t->pedido_en ? "el {$t->pedido_en->format('d/m/Y')}" : null,
        ])->filter()->join(' ');
    }

    /**
     * Sin los de los tickets que ya van en el informe: el del ticket lleva su
     * tipo. Si el ticket no está (otro lo resolvió, u otra fecha), el
     * mantenimiento sí sale, para no perderlo.
     *
     * @param  list<int>  $ticketsDelInforme
     * @return Collection<int, array<string, mixed>>
     */
    private function mantenimientos(User $tecnico, Carbon $desde, Carbon $hasta, array $ticketsDelInforme): Collection
    {
        return MantenimientoBien::with('bien:id,codigo_institucional,modelo,tipo_bien_id', 'bien.tipo:id,nombre')
            ->where('tecnico_id', $tecnico->id)
            ->whereNull('anulado_en')
            ->where(fn ($q) => $q->whereNull('ticket_id')->orWhereNotIn('ticket_id', $ticketsDelInforme))
            ->whereBetween('fecha_mantenimiento', [$desde->toDateString(), $hasta->toDateString()])
            ->get()
            ->map(fn (MantenimientoBien $m) => $this->fila('mantenimiento', $m->fecha_mantenimiento, false,
                (string) $m->bien?->codigo_institucional, $m->bien_informatico_id,
                "{$m->tipo_mantenimiento->etiqueta()}: {$m->descripcion}",
                $this->equipo($m->bien)));
    }

    /** @return Collection<int, array<string, mixed>> */
    private function prestamos(User $tecnico, Carbon $desde, Carbon $hasta): Collection
    {
        $relaciones = ['servidor:id,nombre,apellido', 'items.bien:id,codigo_institucional,modelo,tipo_bien_id', 'items.bien.tipo:id,nombre'];
        $equipos = fn (PrestamoEquipo $p) => $p->items->map(fn ($i) => $this->equipo($i->bien))->filter()->join('; ');
        $quien = fn (PrestamoEquipo $p) => $p->servidor ? "{$p->servidor->apellido} {$p->servidor->nombre}" : '';

        $entregados = PrestamoEquipo::with($relaciones)
            ->where('entregado_por', $tecnico->id)->whereBetween('entregado_en', [$desde, $hasta])->get()
            ->map(fn (PrestamoEquipo $p) => $this->fila('entrega', $p->entregado_en, true, $p->folio, $p->id,
                "Entregó en préstamo a {$quien($p)}", $equipos($p)));
        $recibidos = PrestamoEquipo::with($relaciones)
            ->where('recibido_por', $tecnico->id)->whereBetween('devuelto_en', [$desde, $hasta])->get()
            ->map(fn (PrestamoEquipo $p) => $this->fila('recepcion', $p->devuelto_en, true, $p->folio, $p->id,
                "Recibió la devolución de {$quien($p)}", $equipos($p)));

        return $entregados->concat($recibidos);
    }

    /** @return Collection<int, array<string, mixed>> */
    private function consumibles(User $tecnico, Carbon $desde, Carbon $hasta): Collection
    {
        return MovimientoConsumible::with('consumible:id,descripcion', 'bien:id,codigo_institucional', 'retira:id,nombre,apellido', 'ticket:id,codigo_ticket')
            ->where('tipo', TipoMovimientoConsumible::ENTREGA->value)
            ->where('registrado_por', $tecnico->id)
            ->whereNull('anulado_en')
            ->whereBetween('fecha', [$desde->toDateString(), $hasta->toDateString()])
            ->get()
            ->map(fn (MovimientoConsumible $m) => $this->fila('consumible', $m->fecha, false,
                (string) $m->consumible?->descripcion, $m->consumible_id,
                // La entrega se guarda en negativo, porque resta del saldo.
                'Entregó ' . abs($m->cantidad) . " × {$m->consumible?->descripcion}",
                collect([
                    $m->bien ? "Equipo {$m->bien->codigo_institucional}" : null,
                    $m->retira ? "Retiró: {$m->retira->apellido} {$m->retira->nombre}" : null,
                    $m->ticket ? "Ticket {$m->ticket->codigo_ticket}" : null,
                ])->filter()->join(' · ')));
    }

    /** @return Collection<int, array<string, mixed>> */
    private function bajas(User $tecnico, Carbon $desde, Carbon $hasta): Collection
    {
        return BajaBien::with('bien:id,codigo_institucional,modelo,tipo_bien_id', 'bien.tipo:id,nombre', 'ticket:id,codigo_ticket')
            ->where('informado_por', $tecnico->id)
            ->whereBetween('fecha_informe', [$desde->toDateString(), $hasta->toDateString()])
            ->get()
            // La que se propuso al resolver un ticket dice cuál (2026-12-16).
            ->map(fn (BajaBien $b) => $this->fila('baja', $b->fecha_informe, false, $b->numero(), $b->bien_informatico_id,
                "Propuso la baja por {$b->motivo->etiqueta()}" . ($b->ticket ? " (del ticket {$b->ticket->codigo_ticket})" : ''),
                $this->equipo($b->bien)));
    }

    /** Una fila por constatación y día: equipo por equipo llenaban el informe. */
    private function constataciones(User $tecnico, Carbon $desde, Carbon $hasta): Collection
    {
        return ConstatacionItem::with('constatacion:id,nombre')
            ->where('escaneado_por', $tecnico->id)
            ->whereBetween('escaneado_en', [$desde, $hasta])
            ->get()
            ->groupBy(fn (ConstatacionItem $i) => $i->constatacion_id . '|' . $i->escaneado_en->toDateString())
            ->map(function (Collection $items) {
                $primero = $items->sortBy('escaneado_en')->first();
                $n = $items->count();

                return $this->fila('constatacion', $primero->escaneado_en, false,
                    (string) $primero->constatacion?->nombre, $primero->constatacion_id,
                    "Escaneó {$n} " . ($n === 1 ? 'equipo' : 'equipos') . ' en la constatación física', '');
            })
            ->values();
    }

    /**
     * Lo que escaló al proveedor de un contrato, el día que lo escaló:
     * «Escaló TIC-… al proveedor (contrato …)».
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function escalamientos(User $tecnico, Carbon $desde, Carbon $hasta): Collection
    {
        return EscalamientoProveedor::with(self::RELACIONES_DEL_PROVEEDOR)
            ->where('escalado_por', $tecnico->id)
            ->whereBetween('escalado_en', [$desde, $hasta])
            ->get()
            ->map(fn (EscalamientoProveedor $e) => $this->fila('escalamiento', $e->escalado_en, true,
                (string) $e->ticket?->codigo_ticket, $e->ticket_id,
                "Escaló {$e->ticket?->codigo_ticket} al proveedor (contrato {$e->contrato?->proceso})",
                collect([
                    $e->numero, $e->contrato?->proveedor,
                    $e->ticket?->bien ? "Equipo {$e->ticket->bien->codigo_institucional}" : null,
                    $e->ticket?->asunto,
                ])->filter()->join(' · ')));
    }

    /**
     * Lo que gestionó con el proveedor como administrador del contrato, o su
     * suplente: el veredicto, el día que lo registró, o la devolución a TIC.
     * Recibirlo solo no cierra nada: sale cuando termina.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function gestionesConElProveedor(User $tecnico, Carbon $desde, Carbon $hasta): Collection
    {
        $veredictos = EscalamientoProveedor::with(self::RELACIONES_DEL_PROVEEDOR)
            ->where('veredicto_por', $tecnico->id)
            ->whereBetween('veredicto_en', [$desde, $hasta])
            ->get()
            ->map(fn (EscalamientoProveedor $e) => $this->fila('gestion_proveedor', $e->veredicto_en, true,
                (string) $e->ticket?->codigo_ticket, $e->ticket_id,
                "Gestionó con el proveedor {$e->ticket?->codigo_ticket}",
                collect([$e->numero, $e->contrato?->proveedor, "Veredicto: {$e->veredicto->etiqueta()}", $e->resolucion_proveedor])->filter()->join(' · ')));
        $devueltos = EscalamientoProveedor::with(self::RELACIONES_DEL_PROVEEDOR)
            ->where('devuelto_por', $tecnico->id)
            ->whereBetween('devuelto_en', [$desde, $hasta])
            ->get()
            ->map(fn (EscalamientoProveedor $e) => $this->fila('gestion_proveedor', $e->devuelto_en, true,
                (string) $e->ticket?->codigo_ticket, $e->ticket_id,
                "Devolvió {$e->ticket?->codigo_ticket} a TIC sin pasarlo al proveedor",
                collect([$e->numero, "Motivo: {$e->motivo_devolucion}"])->filter()->join(' · ')));

        return $veredictos->concat($devueltos);
    }

    /** @return array<string, mixed> */
    private function fila(string $tipo, Carbon $cuando, bool $conHora, string $referencia, ?int $id, string $descripcion, string $detalle): array
    {
        return [
            'tipo'          => $tipo,
            'tipo_etiqueta' => self::TIPOS[$tipo],
            'fecha'         => $cuando->toDateString(),
            'hora'          => $conHora ? $cuando->format('H:i') : null,
            'referencia'    => $referencia,
            'id'            => $id,
            'descripcion'   => $descripcion,
            'detalle'       => $detalle,
        ];
    }

    private function equipo(?BienInformatico $bien): string
    {
        return $bien ? trim("{$bien->codigo_institucional} · " . implode(' ', array_filter([$bien->tipo?->nombre, $bien->modelo])), ' ·') : '';
    }
}
