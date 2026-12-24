<?php

namespace App\Services\Expediente\Declaraciones;

use App\Enums\EstadoContrato;
use App\Enums\TipoDeclaracion;
use App\Models\Expediente\ContratoServidor;
use App\Models\Expediente\DeclaracionJuramentada;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Con qué vínculo se informa cada declaración juramentada
 * (docs/diseno-declaraciones-juramentadas.md, 6.1).
 *
 * Hasta el 2026-12-24 se elegía solo por la fecha, sin mirar el tipo. Quien
 * pasaba de un contrato a un nombramiento presentaba su fin de gestión unos
 * días después, y salía con el nombramiento y el cargo nuevos; y el inicio de
 * gestión presentado antes de entrar salía con los anteriores.
 */
final class VinculoDeLaDeclaracion
{
    /**
     * Hasta cuántos días después de terminar un vínculo se entiende que el fin
     * de gestión es de ese y no del que siguió. El plazo legal es un término de
     * 20 días —hábiles: algo más de un mes con feriados—; se deja el doble
     * para quien lo presenta tarde.
     */
    private const DIAS_DEL_FIN_DE_GESTION = 60;

    /**
     * Los vínculos de esos servidores, en una sola consulta y agrupados por
     * servidor. Sin los cancelados ni los anulados (borrados).
     *
     * El puesto y el cargo, también si ya se eliminaron: el vínculo fue con ellos.
     *
     * @param  iterable<int>  $servidorIds
     * @return Collection<int, Collection<int, ContratoServidor>>
     */
    public static function contratosDe(iterable $servidorIds): Collection
    {
        return ContratoServidor::query()
            ->whereIn('servidor_id', collect($servidorIds)->unique()->values())
            ->where('estado', '!=', EstadoContrato::CANCELADO->value)
            ->with([
                'puesto' => fn ($q) => $q->withTrashed(),
                'puesto.cargo' => fn ($q) => $q->withTrashed(),
                'puesto.grupoOcupacional',
            ])
            ->orderBy('fecha_inicio')->orderBy('id')
            ->get()
            ->groupBy('servidor_id');
    }

    /**
     * El que eligió Talento Humano al registrarla y, si no eligió, el propuesto.
     *
     * @param  Collection<int, ContratoServidor>  $contratos  los del servidor
     */
    public static function de(DeclaracionJuramentada $declaracion, Collection $contratos): ?ContratoServidor
    {
        $elegido = $declaracion->contrato_id
            ? $contratos->firstWhere('id', $declaracion->contrato_id)
            : null;

        return $elegido ?? self::proponer(
            $contratos,
            $declaracion->tipo_declaracion,
            $declaracion->fecha_declaracion->toDateString(),
        );
    }

    /**
     * El vínculo que corresponde según el tipo de la declaración:
     *
     * - inicio: el que empieza más cerca de su fecha, antes o después;
     * - fin: el último que terminó hasta ese día. Si terminó hace más de
     *   `DIAS_DEL_FIN_DE_GESTION`, manda el vigente: su salida aún no se registra;
     * - periódica: el vigente ese día.
     *
     * Si no hay ninguno así, el último que empezó antes y, si tampoco, el
     * primero que empezó después.
     *
     * @param  Collection<int, ContratoServidor>  $contratos  los del servidor
     */
    public static function proponer(Collection $contratos, TipoDeclaracion $tipo, string $fecha): ?ContratoServidor
    {
        // Del más nuevo al más viejo: en un empate gana el último que empezó.
        $recientes = $contratos
            ->filter(fn (ContratoServidor $c) => $c->fecha_inicio !== null)
            ->sortByDesc(fn (ContratoServidor $c) => $c->fecha_inicio->toDateString().str_pad((string) $c->id, 12, '0', STR_PAD_LEFT))
            ->values();

        $vigente = $recientes->first(fn (ContratoServidor $c) => $c->fecha_inicio->toDateString() <= $fecha
            && ($c->fecha_fin === null || $c->fecha_fin->toDateString() >= $fecha));

        $propio = match ($tipo) {
            TipoDeclaracion::INICIO_GESTION => $recientes
                ->sortBy(fn (ContratoServidor $c) => abs($c->fecha_inicio->diffInDays(Carbon::parse($fecha))))
                ->first(),
            TipoDeclaracion::FIN_GESTION => self::recienTerminado($recientes, $fecha) ?? $vigente,
            TipoDeclaracion::PERIODICA   => $vigente,
        };

        return $propio
            ?? $recientes->first(fn (ContratoServidor $c) => $c->fecha_inicio->toDateString() <= $fecha)
            ?? $recientes->last();
    }

    /** @param  Collection<int, ContratoServidor>  $recientes */
    private static function recienTerminado(Collection $recientes, string $fecha): ?ContratoServidor
    {
        $desde = Carbon::parse($fecha)->subDays(self::DIAS_DEL_FIN_DE_GESTION)->toDateString();

        return $recientes
            ->filter(fn (ContratoServidor $c) => $c->fecha_fin !== null
                && $c->fecha_fin->toDateString() <= $fecha
                && $c->fecha_fin->toDateString() >= $desde)
            ->sortByDesc(fn (ContratoServidor $c) => $c->fecha_fin->toDateString())
            ->first();
    }
}
