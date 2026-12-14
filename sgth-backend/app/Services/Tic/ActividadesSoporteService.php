<?php

namespace App\Services\Tic;

use App\Enums\Permiso;
use App\Enums\TipoMovimientoConsumible;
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
 * - Tickets que resolvió (`resuelto_por`, `resuelto_en`).
 * - Actividades relevantes que le encargó el Jefe de TIC y realizó
 *   (2026-12-14), aparte de los tickets y fuera de los indicadores.
 * - Mantenimientos a su nombre, sin los anulados.
 * - Préstamos que entregó y que recibió de vuelta.
 * - Consumibles que entregó, sin las entregas anuladas.
 * - Bajas que propuso con su informe técnico.
 * - Constataciones: una fila por recorrido y día, con cuántos equipos
 *   escaneó; equipo por equipo llenaban el informe.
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
        $actividades = collect()
            ->concat($this->tickets($tecnico, $desde, $hasta))
            ->concat($this->actividadesRelevantes($tecnico, $desde, $hasta))
            ->concat($this->mantenimientos($tecnico, $desde, $hasta))
            ->concat($this->prestamos($tecnico, $desde, $hasta))
            ->concat($this->consumibles($tecnico, $desde, $hasta))
            ->concat($this->bajas($tecnico, $desde, $hasta))
            ->concat($this->constataciones($tecnico, $desde, $hasta))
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
        // Sin las actividades relevantes: no tienen SLA ni encuesta.
        $suyos = Ticket::deAtencion()->where('resuelto_por', $tecnico->id);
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
        return Ticket::with('categoria:id,nombre', 'solicitante:id,nombre,apellido', 'bien:id,codigo_institucional')
            ->deAtencion()
            ->where('resuelto_por', $tecnico->id)
            ->whereBetween('resuelto_en', [$desde, $hasta])
            ->get()
            ->map(fn (Ticket $t) => $this->fila('ticket', $t->resuelto_en, true, $t->codigo_ticket, $t->id,
                $t->asunto,
                collect([
                    $t->categoria?->nombre,
                    $t->solicitante ? "Solicitante: {$t->solicitante->apellido} {$t->solicitante->nombre}" : null,
                    $t->bien ? "Equipo {$t->bien->codigo_institucional}" : null,
                    $t->solucion ? "Solución: {$t->solucion}" : null,
                ])->filter()->join(' · ')));
    }

    /**
     * Lo que le encargó el Jefe de TIC y realizó (2026-12-14), el día en que
     * lo hizo: el de `resuelto_en`, que es el que dio al registrarla ya hecha.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function actividadesRelevantes(User $tecnico, Carbon $desde, Carbon $hasta): Collection
    {
        return Ticket::with('solicitante:id,nombre,apellido', 'bien:id,codigo_institucional')
            ->actividadesRelevantes()
            ->where('resuelto_por', $tecnico->id)
            ->whereBetween('resuelto_en', [$desde, $hasta])
            ->get()
            ->map(fn (Ticket $t) => $this->fila('actividad', $t->resuelto_en, true, $t->codigo_ticket, $t->id,
                $t->asunto,
                collect([
                    $this->comoSePidio($t),
                    $t->bien ? "Equipo {$t->bien->codigo_institucional}" : null,
                    $t->solucion ? "Lo realizado: {$t->solucion}" : null,
                ])->filter()->join(' · ')));
    }

    /** «Lo pidió Estupiñán Jefe por correo («Respaldo de servidores») el 10/12/2026». */
    private function comoSePidio(Ticket $t): string
    {
        return collect([
            'Lo pidió',
            $t->solicitante ? "{$t->solicitante->apellido} {$t->solicitante->nombre}" : null,
            $t->medio_pedido ? mb_strtolower($t->medio_pedido->etiqueta()) : null,
            $t->referencia_pedido ? "(«{$t->referencia_pedido}»)" : null,
            $t->pedido_en ? "el {$t->pedido_en->format('d/m/Y')}" : null,
        ])->filter()->join(' ');
    }

    /** @return Collection<int, array<string, mixed>> */
    private function mantenimientos(User $tecnico, Carbon $desde, Carbon $hasta): Collection
    {
        return MantenimientoBien::with('bien:id,codigo_institucional,modelo,tipo_bien_id', 'bien.tipo:id,nombre')
            ->where('tecnico_id', $tecnico->id)
            ->whereNull('anulado_en')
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
        return BajaBien::with('bien:id,codigo_institucional,modelo,tipo_bien_id', 'bien.tipo:id,nombre')
            ->where('informado_por', $tecnico->id)
            ->whereBetween('fecha_informe', [$desde->toDateString(), $hasta->toDateString()])
            ->get()
            ->map(fn (BajaBien $b) => $this->fila('baja', $b->fecha_informe, false, $b->numero(), $b->bien_informatico_id,
                "Propuso la baja por {$b->motivo->etiqueta()}", $this->equipo($b->bien)));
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
