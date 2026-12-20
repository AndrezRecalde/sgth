<?php

namespace App\Services\Tic\Reportes;

use App\Enums\EstadoTicket;
use App\Enums\Permiso;
use App\Enums\VeredictoProveedor;
use App\Models\Expediente\Servidor;
use App\Models\Helpdesk\EscalamientoProveedor;
use App\Models\InventarioTi\ContratoVigencia;
use App\Models\User;
use App\Services\Helpdesk\Sla\CalendarioHabil;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Los requerimientos al proveedor de cada contrato en un período (PR E,
 * docs/diseno-mantenimientos-y-proveedor-tic.md, I2): cuántos hubo, cuántos
 * resolvió el proveedor, cuántos no cubrió y cuántos días tardó. Le sirve al
 * administrador para su informe de cumplimiento.
 *
 * - Entran los escalados en el período.
 * - Los días van desde el requerimiento impreso, la fecha del oficio, o desde
 *   la recepción si no se imprimió, hasta la fecha en que atendió el proveedor
 *   (D16); en calendario y en hábiles (D17). Los que siguen con el proveedor
 *   cuentan hasta hoy y no entran en el promedio.
 * - Quien ve toda la mesa ve todos los contratos; el administrador, los que
 *   administra hoy (D18).
 */
final class ReporteContratosService
{
    private const SITUACIONES = [
        'por_recibir'   => 'Por recibir',
        'con_proveedor' => 'Con el proveedor',
        'devuelto'      => 'Devuelto a TIC',
        'anulado'       => 'Ticket anulado',
    ];

    public function __construct(private readonly CalendarioHabil $calendario) {}

    /**
     * Los contratos que `$user` puede elegir en el reporte.
     *
     * @return list<array{id: int, proceso: string, proveedor: ?string, vigente: bool}>
     */
    public function disponibles(User $user): array
    {
        return $this->contratosDe($user)->orderBy('proceso')->get()
            ->map(fn (ContratoVigencia $c) => [
                'id'        => $c->id,
                'proceso'   => $c->proceso,
                'proveedor' => $c->proveedor,
                'vigente'   => $c->fecha_fin === null || $c->fecha_fin->greaterThanOrEqualTo(today()),
            ])->values()->all();
    }

    /** @return array<string, mixed> */
    public function generar(CarbonInterface $desde, CarbonInterface $hasta, ?int $contratoId, User $user): array
    {
        $todos = $user->can(Permiso::VER_TICKETS_TODOS->value);
        $suyos = $todos ? null : $this->contratosDe($user)->pluck('id')->all();
        if ($suyos === [] || ($contratoId !== null && $suyos !== null && ! in_array($contratoId, $suyos, true))) {
            throw new AuthorizationException('No administra ese contrato.');
        }

        $filas = EscalamientoProveedor::query()
            ->with([
                'contrato' => fn ($q) => $q->withTrashed()->with('administrador:id,nombre,apellido'),
                'ticket'   => fn ($q) => $q->withTrashed()->select('id', 'codigo_ticket', 'asunto', 'estado', 'bien_informatico_id'),
                'ticket.bien' => fn ($q) => $q->withTrashed()->select('id', 'codigo_institucional', 'tipo_bien_id', 'modelo'),
                'ticket.bien.tipo:id,nombre',
            ])
            ->whereBetween('escalado_en', [$desde, $hasta])
            ->when($contratoId, fn (Builder $q, int $id) => $q->where('contrato_vigencia_id', $id))
            ->when($suyos !== null, fn (Builder $q) => $q->whereIn('contrato_vigencia_id', $suyos))
            ->orderBy('escalado_en')->orderBy('id')
            ->get()
            ->map(fn (EscalamientoProveedor $e) => $this->fila($e));

        $contratos = $filas->groupBy('contrato_id')->map(fn (Collection $grupo) => $grupo->first()['contrato_modelo']);
        if ($contratoId !== null && ! $contratos->has($contratoId)) {
            $contratos->put($contratoId, ContratoVigencia::withTrashed()->with('administrador:id,nombre,apellido')->findOrFail($contratoId));
        }

        return [
            'desde'          => $desde->toDateString(),
            'hasta'          => $hasta->toDateString(),
            'contrato_id'    => $contratoId,
            'totales'        => $this->cifras($filas),
            'contratos'      => $contratos
                ->map(fn (ContratoVigencia $c) => [...$this->contrato($c), ...$this->cifras($filas->where('contrato_id', $c->id))])
                ->sortBy('proceso')->values()->all(),
            'requerimientos' => $filas->map(fn (array $f) => collect($f)->except('contrato_modelo')->all())->values()->all(),
        ];
    }

    /** @return Builder<ContratoVigencia> */
    private function contratosDe(User $user): Builder
    {
        return ContratoVigencia::query()
            ->unless($user->can(Permiso::VER_TICKETS_TODOS->value), fn (Builder $q) => $q
                ->where('administrador_id', $user->servidor_id ?? 0));
    }

    /** @return array<string, mixed> */
    private function fila(EscalamientoProveedor $e): array
    {
        $situacion = $this->situacion($e);
        [$inicio, $desde] = $this->inicio($e);
        $hasta = $e->atendido_en ?? ($situacion === 'con_proveedor' ? today() : null);
        $bien = $e->ticket?->bien;

        return [
            'id'                => $e->id,
            'numero'            => $e->numero,
            'contrato_id'       => $e->contrato_vigencia_id,
            'contrato'          => $e->contrato?->proceso,
            'ticket_id'         => $e->ticket_id,
            'folio'             => $e->ticket?->codigo_ticket,
            'asunto'            => $e->ticket?->asunto,
            'equipo'            => $bien ? trim("{$bien->codigo_institucional} · " . ($bien->tipo?->nombre ?? 'Equipo') . ($bien->modelo ? " {$bien->modelo}" : '')) : null,
            'escalado_en'       => $e->escalado_en->toIso8601String(),
            'recibido_en'       => $e->recibido_en?->toIso8601String(),
            'requerimiento_en'  => $e->documento_generado_en?->toIso8601String(),
            'atendido_en'       => $e->atendido_en?->toDateString(),
            'situacion'         => $situacion,
            'situacion_etiqueta' => $e->veredicto?->etiqueta() ?? self::SITUACIONES[$situacion],
            'veredicto'         => $e->veredicto?->value,
            'tecnico_proveedor' => $e->tecnico_proveedor,
            'dias_desde'        => $inicio && $hasta ? $desde : null,
            'dias'              => $inicio && $hasta ? max(0, (int) $inicio->diffInDays($hasta->copy()->startOfDay())) : null,
            'dias_habiles'      => $inicio && $hasta ? $this->calendario->diasEntre($inicio, $hasta) : null,
            'en_curso'          => $situacion === 'con_proveedor',
            'contrato_modelo'   => $e->contrato,
        ];
    }

    private function situacion(EscalamientoProveedor $e): string
    {
        return match (true) {
            $e->veredicto !== null => $e->veredicto->value,
            $e->devuelto_en !== null => 'devuelto',
            $e->ticket?->estado === EstadoTicket::ANULADO => 'anulado',
            $e->recibido_en !== null => 'con_proveedor',
            default => 'por_recibir',
        };
    }

    /**
     * Desde cuándo corren los días del proveedor (D16): el requerimiento, o la
     * recepción si no se imprimió. Un requerimiento impreso después de que el
     * proveedor atendió no fue el que se le envió: cuenta la recepción.
     *
     * @return array{0: ?Carbon, 1: ?string}
     */
    private function inicio(EscalamientoProveedor $e): array
    {
        $requerimiento = $e->documento_generado_en?->copy()->startOfDay();
        if ($requerimiento && ($e->atendido_en === null || $requerimiento->lessThanOrEqualTo($e->atendido_en))) {
            return [$requerimiento, 'requerimiento'];
        }

        return $e->recibido_en ? [$e->recibido_en->copy()->startOfDay(), 'recepcion'] : [null, null];
    }

    /** @return array<string, int|float|null> */
    private function cifras(Collection $filas): array
    {
        $cuantos = fn (string ...$situaciones) => $filas->whereIn('situacion', $situaciones)->count();
        // Los días que tardó, de los que el proveedor ya respondió.
        $cerrados = $filas->filter(fn (array $f) => $f['veredicto'] !== null && $f['dias'] !== null);
        $promedio = fn (string $campo) => $cerrados->isEmpty() ? null : round((float) $cerrados->avg($campo), 1);

        return [
            'requerimientos'      => $filas->count(),
            'resueltos'           => $cuantos(VeredictoProveedor::ATENDIDO->value, VeredictoProveedor::REEMPLAZADO->value),
            'atendidos'           => $cuantos(VeredictoProveedor::ATENDIDO->value),
            'reemplazados'        => $cuantos(VeredictoProveedor::REEMPLAZADO->value),
            'no_cubiertos'        => $cuantos(VeredictoProveedor::NO_CUBIERTO->value),
            'sin_arreglo'         => $cuantos(VeredictoProveedor::SIN_ARREGLO->value),
            'devueltos'           => $cuantos('devuelto'),
            'anulados'            => $cuantos('anulado'),
            'en_curso'            => $cuantos('por_recibir', 'con_proveedor'),
            'dias_promedio'       => $promedio('dias'),
            'dias_maximo'         => $cerrados->max('dias'),
            'dias_habiles_promedio' => $promedio('dias_habiles'),
            'dias_habiles_maximo' => $cerrados->max('dias_habiles'),
        ];
    }

    /** @return array<string, mixed> */
    private function contrato(ContratoVigencia $c): array
    {
        $admin = $c->administrador;

        return [
            'id'            => $c->id,
            'proceso'       => $c->proceso,
            'tipo'          => $c->tipo_contrato?->etiqueta(),
            'proveedor'     => $c->proveedor,
            'administrador' => $admin instanceof Servidor ? trim("{$admin->apellido} {$admin->nombre}") : null,
            'fecha_inicio'  => $c->fecha_inicio?->toDateString(),
            'fecha_fin'     => $c->fecha_fin?->toDateString(),
        ];
    }
}
