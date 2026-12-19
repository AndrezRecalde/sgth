<?php

namespace App\Services\Tic\Reportes;

use App\Enums\EstadoTicket;
use App\Enums\TipoSoporte;
use App\Models\Estructura\UnidadAdministrativa;
use App\Models\Helpdesk\CategoriaTicket;
use App\Models\Helpdesk\ProblemaFrecuente;
use App\Models\Helpdesk\TecnicoDtic;
use App\Models\Helpdesk\Ticket;
use App\Models\User;
use App\Services\Helpdesk\SubunidadesTic;
use App\Services\Helpdesk\Tickets\MetricasTickets;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * La mesa de ayuda en un rango, por técnico, por categoría (fase 4.2) y por
 * problema frecuente (2026-11-05): cuántos tickets recibió cada uno, cuántos
 * resolvió, cuántos dentro del plazo, cuánto tardó y cómo lo calificaron. Las
 * cifras salen de `MetricasTickets`, las mismas del tablero.
 *
 * Y los indicadores con nombre, fórmula y meta (pedido del 2026-12-11), para
 * el período, por subárea de TIC y por técnico: eficacia, eficiencia del
 * desempeño, efectividad y satisfacción de los usuarios. TIC no tiene una
 * matriz oficial: las fórmulas son las propuestas y aceptadas ese día, y las
 * metas están en `config/helpdesk.php`. Por técnico cuenta el asignado
 * (`tecnico_id`), como el resto de este reporte; el informe de actividades de
 * soporte cuenta, en cambio, a quien lo resolvió (`resuelto_por`).
 */
final class ReporteTicketsService
{
    /** Los indicadores del período, en el orden en que se muestran. */
    public const INDICADORES = [
        'eficacia' => [
            'nombre'  => 'Eficacia',
            'formula' => 'Casos recibidos en el período que quedaron resueltos al cierre ÷ casos recibidos (sin los anulados)',
        ],
        'eficiencia' => [
            'nombre'  => 'Eficiencia del desempeño',
            'formula' => 'Casos resueltos dentro del plazo del SLA ÷ casos resueltos que tenían plazo',
        ],
        'efectividad' => [
            'nombre'  => 'Efectividad',
            'formula' => 'Casos resueltos que no tuvieron que reabrirse ÷ casos resueltos',
        ],
        'satisfaccion' => [
            'nombre'  => 'Satisfacción de los usuarios',
            'formula' => 'Promedio de las calificaciones, de 1 a 5',
        ],
        'satisfaccion_alta' => [
            'nombre'  => 'Usuarios satisfechos',
            'formula' => 'Encuestas con nota 4 o 5 ÷ encuestas respondidas',
        ],
    ];

    public function __construct(
        private readonly MetricasTickets $metricas,
        private readonly SubunidadesTic $subunidades,
    ) {}

    /** @return array{desde: string, hasta: string, metas: array<string, float>, totales: array<string, mixed>, indicadores: list<array<string, mixed>>, por_area: list<array<string, mixed>>, por_tecnico: list<array<string, mixed>>, por_categoria: list<array<string, mixed>>, por_tipo_soporte: list<array<string, mixed>>, por_problema: list<array<string, mixed>>} */
    public function generar(CarbonInterface $desde, CarbonInterface $hasta): array
    {
        // La atención a usuarios: las actividades relevantes que encarga el
        // Jefe de TIC van en el informe de Actividades de soporte (2026-12-14).
        $enRango = fn () => Ticket::deAtencion()->where(fn ($q) => $q->whereBetween('created_at', [$desde, $hasta])->orWhereBetween('resuelto_en', [$desde, $hasta]));

        // Las subáreas de TIC que atienden (D6), aunque no hayan tenido casos,
        // y cualquier otra a la que se haya mandado un ticket del rango.
        $areas = UnidadAdministrativa::whereIn('id', $enRango()->whereNotNull('unidad_tic_id')->select('unidad_tic_id'))
            ->orWhereIn('id', $this->subunidades->ids())
            ->orderBy('nombre')->get(['id', 'nombre'])
            ->map(fn (UnidadAdministrativa $u) => ['area' => $u->nombre, ...$this->cifras(Ticket::where('unidad_tic_id', $u->id), $desde, $hasta)])
            ->when($enRango()->whereNull('unidad_tic_id')->exists(), fn ($c) => $c->push([
                'area' => 'Sin subárea', ...$this->cifras(Ticket::whereNull('unidad_tic_id'), $desde, $hasta),
            ]))
            ->values();

        // Los técnicos con trabajo en el rango y los registrados, aunque no
        // hayan tenido tickets: que alguien tenga cero también se ve.
        $tecnicos = User::with('servidor:id,nombre,apellido')
            ->whereIn('id', $enRango()->whereNotNull('tecnico_id')->select('tecnico_id'))
            ->orWhereIn('id', TecnicoDtic::where('estado', true)->select('user_id'))
            ->get()
            ->sortBy(fn (User $u) => $u->nombre_completo)
            ->map(fn (User $u) => [
                'tecnico'  => $u->nombre_completo,
                ...$this->cifras(Ticket::where('tecnico_id', $u->id), $desde, $hasta),
                'en_curso' => Ticket::deAtencion()->where('tecnico_id', $u->id)->whereIn('estado', EstadoTicket::enCurso())->count(),
            ])
            ->values();

        $categorias = CategoriaTicket::whereIn('id', $enRango()->select('categoria_id'))->orderBy('nombre')->get(['id', 'nombre'])
            ->map(fn (CategoriaTicket $c) => ['categoria' => $c->nombre, ...$this->cifras(Ticket::where('categoria_id', $c->id), $desde, $hasta)])
            ->values();

        // Qué hizo TIC (2026-12-19), con la categoría al lado en la pantalla:
        // la categoría es lo que pidió el usuario y el tipo, lo que encontró el
        // técnico. Todos los tipos aunque tengan cero; «Sin clasificar», los
        // resueltos antes de existir el tipo, solo si hay alguno en el rango.
        $tipos = collect(TipoSoporte::cases())
            ->map(fn (TipoSoporte $t) => ['tipo_soporte' => $t->etiqueta(), ...$this->cifras(Ticket::where('tipo_soporte', $t->value), $desde, $hasta)])
            ->when($enRango()->whereNotNull('resuelto_en')->whereNull('tipo_soporte')->exists(), fn ($c) => $c->push([
                'tipo_soporte' => 'Sin clasificar', ...$this->cifras(Ticket::whereNotNull('resuelto_en')->whereNull('tipo_soporte'), $desde, $hasta),
            ]))
            ->values();

        // Para la revisión trimestral de TIC: los usados en el rango y los
        // activos aunque nadie los haya usado, y al final el formulario libre.
        // Si «Otro problema» crece, falta un botón.
        $problemas = ProblemaFrecuente::whereIn('id', $enRango()->whereNotNull('problema_frecuente_id')->select('problema_frecuente_id'))
            ->orWhere('activo', true)
            ->orderBy('orden')->orderBy('id')->get(['id', 'nombre'])
            ->map(fn (ProblemaFrecuente $p) => ['problema' => $p->nombre, ...$this->cifras(Ticket::where('problema_frecuente_id', $p->id), $desde, $hasta)])
            ->push(['problema' => 'Otro problema (formulario libre)', ...$this->cifras(Ticket::whereNull('problema_frecuente_id'), $desde, $hasta)])
            ->values();

        $totales = $this->cifras(Ticket::query(), $desde, $hasta);

        return [
            'desde'         => $desde->toDateString(),
            'hasta'         => $hasta->toDateString(),
            'metas'         => $this->metas(),
            'totales'       => $totales,
            'indicadores'   => $this->indicadores($totales),
            'por_area'      => $areas->all(),
            'por_tecnico'   => $tecnicos->all(),
            'por_categoria' => $categorias->all(),
            'por_tipo_soporte' => $tipos->all(),
            'por_problema'  => $problemas->all(),
        ];
    }

    /** @return array<string, float> */
    public function metas(): array
    {
        return array_map(fn ($meta) => (float) $meta, (array) config('helpdesk.metas'));
    }

    /**
     * Las cifras del tablero, los reabiertos y los tres porcentajes que
     * `MetricasTickets` no da: eficacia, efectividad y usuarios satisfechos.
     * La eficiencia es `cumplimiento_sla`, y la satisfacción, `satisfaccion`.
     *
     * @param  Builder<Ticket>  $base
     * @return array<string, mixed>
     */
    private function cifras(Builder $base, CarbonInterface $desde, CarbonInterface $hasta): array
    {
        $base = (clone $base)->deAtencion();
        $cifras = $this->metricas->delPeriodo($base, $desde, $hasta);
        // Volvieron a abrirse después de darse por resueltos.
        $reabiertos = (clone $base)->whereBetween('resuelto_en', [$desde, $hasta])->where('reabierto_veces', '>', 0)->count();

        // Los que llegaron en el rango, sin los anulados (duplicados o mal
        // registrados), y de ellos los que estaban resueltos al cierre.
        $recibidos = (clone $base)->whereBetween('created_at', [$desde, $hasta])->where('estado', '!=', EstadoTicket::ANULADO->value);
        $validos = (clone $recibidos)->count();
        $alCierre = (clone $recibidos)->whereNotNull('resuelto_en')->where('resuelto_en', '<=', $hasta)->count();

        return [
            ...$cifras,
            'reabiertos'          => $reabiertos,
            'recibidos_validos'   => $validos,
            'resueltos_al_cierre' => $alCierre,
            'eficacia'            => $this->porcentaje($alCierre, $validos),
            'efectividad'         => $this->porcentaje($cifras['resueltos'] - $reabiertos, $cifras['resueltos']),
            'satisfaccion_alta'   => $this->porcentaje($cifras['satisfechos'], $cifras['encuestas']),
        ];
    }

    /**
     * Cada indicador con su fórmula, la cuenta, la meta y si la cumple. Se
     * compara el valor redondeado, el que se ve: un 90 % cumple una meta de 90.
     *
     * @param  array<string, mixed>  $t
     * @return list<array<string, mixed>>
     */
    private function indicadores(array $t): array
    {
        $cuentas = [
            'eficacia'          => [$t['resueltos_al_cierre'], $t['recibidos_validos'], $t['eficacia']],
            'eficiencia'        => [$t['en_plazo'], $t['con_plazo'], $t['cumplimiento_sla']],
            'efectividad'       => [$t['resueltos'] - $t['reabiertos'], $t['resueltos'], $t['efectividad']],
            'satisfaccion'      => [null, $t['encuestas'], $t['satisfaccion']],
            'satisfaccion_alta' => [$t['satisfechos'], $t['encuestas'], $t['satisfaccion_alta']],
        ];
        $metas = $this->metas();

        return collect(self::INDICADORES)->map(function (array $i, string $clave) use ($cuentas, $metas) {
            [$numerador, $denominador, $valor] = $cuentas[$clave];
            $meta = $metas[$clave] ?? null;

            return [
                'clave'       => $clave,
                'nombre'      => $i['nombre'],
                'formula'     => $i['formula'],
                'numerador'   => $numerador,
                'denominador' => $denominador,
                'valor'       => $valor,
                'unidad'      => $clave === 'satisfaccion' ? '/ 5' : '%',
                'meta'        => $meta,
                'cumple'      => $valor === null || $meta === null ? null : $valor >= $meta,
            ];
        })->values()->all();
    }

    private function porcentaje(int $parte, int $total): ?int
    {
        return $total === 0 ? null : (int) round(100 * $parte / $total);
    }
}
