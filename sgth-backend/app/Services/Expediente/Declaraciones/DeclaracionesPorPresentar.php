<?php

namespace App\Services\Expediente\Declaraciones;

use App\Enums\EstadoContrato;
use App\Enums\PasoDesvinculacion;
use App\Enums\TipoDeclaracion;
use App\Helpers\DiasHabilesHelper;
use App\Models\Expediente\ContratoServidor;
use App\Models\Expediente\DeclaracionJuramentada;
use App\Models\Expediente\Desvinculacion;
use App\Models\Expediente\DesvinculacionPaso;
use App\Models\Expediente\Servidor;
use App\Support\NombreDelServidor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Quién debería tener una declaración juramentada y no la tiene, por mes
 * (docs/diseno-declaraciones-juramentadas.md, 4.5): quien entró, quien salió y
 * a quien le toca la periódica. Son los mismos que contrasta la Contraloría
 * (Acuerdo 031-CG-2025, art. 12).
 *
 * El inicio y el fin son de cada vínculo, también de quien renueva o cambia de
 * contrato sin interrupción (Talento Humano, 2026-12-24). Un encargo, una
 * subrogación, un ascenso o un traslado no abren un vínculo y no los piden.
 */
final class DeclaracionesPorPresentar
{
    use DiasHabilesHelper;

    /** El término para presentar el fin de gestión (art. 2). */
    private const DIAS_HABILES_DEL_FIN = 20;

    private const ANIOS_ENTRE_PERIODICAS = 2;

    /** Las que ponen a contar los dos años de la periódica. */
    private const CUENTAN_PARA_LA_PERIODICA = [TipoDeclaracion::INICIO_GESTION, TipoDeclaracion::PERIODICA];

    /**
     * Cuántos días antes de entrar o de salir se admite una declaración como la
     * de ese vínculo. Una más vieja es de otro que el sistema no conoce, porque
     * la carga inicial trae solo el vigente.
     */
    private const DIAS_DE_ANTICIPACION = 60;

    /**
     * @param  string  $mes  `AAAA-MM`
     * @return Collection<int, DeclaracionPorPresentar>  por su límite y, el mismo día, por apellidos
     */
    public function delMes(string $mes): Collection
    {
        $desde = Carbon::createFromFormat('!Y-m', $mes);

        return $this->deLosVinculos($desde)
            ->concat($this->periodicas($desde))
            ->sortBy(fn (DeclaracionPorPresentar $f) => $f->limite->toDateString().' '
                .Str::lower(Str::ascii(NombreDelServidor::de($f->servidor))))
            ->values();
    }

    /**
     * La de ese tipo que se registró para un vínculo, o null si falta. La usa
     * también el paso «Declaración» de la desvinculación: con dos reglas, una
     * pantalla la daría por presentada y la otra la seguiría pidiendo.
     */
    public static function registrada(int $servidorId, int $contratoId, TipoDeclaracion $tipo): ?DeclaracionJuramentada
    {
        $suyas = DeclaracionJuramentada::query()
            ->where('servidor_id', $servidorId)->where('tipo_declaracion', $tipo->value)
            ->orderByDesc('fecha_declaracion')->orderByDesc('id')->get();

        if ($suyas->isEmpty()) {
            return null;
        }

        $contratos = VinculoDeLaDeclaracion::contratosDe([$servidorId])->get($servidorId, collect());
        $vinculo = $contratos->firstWhere('id', $contratoId);

        return $vinculo ? self::laDe($vinculo, $tipo, $suyas, $contratos) : null;
    }

    /**
     * El inicio de los vínculos que empiezan ese mes y el fin de los que
     * terminaron. El inicio sale también antes del ingreso, que es cuando se
     * presenta; el fin, solo cuando el vínculo ya terminó: el plazo de un
     * contrato vigente puede prorrogarse.
     *
     * @return Collection<int, DeclaracionPorPresentar>
     */
    private function deLosVinculos(Carbon $desde): Collection
    {
        $mes = [$desde->toDateString(), $desde->copy()->endOfMonth()->toDateString()];
        $hoy = today()->toDateString();

        $empiezan = $this->vinculos(fn (Builder $q) => $q->whereBetween('fecha_inicio', $mes));
        $terminan = $this->vinculos(fn (Builder $q) => $q->whereBetween('fecha_fin', $mes)->where('fecha_fin', '<=', $hoy))
            ->diffKeys($this->finesQueNoAplican());

        $servidorIds = $empiezan->concat($terminan)->unique()->values();
        $servidores = Servidor::whereKey($servidorIds)->get()->keyBy('id');
        $contratos = VinculoDeLaDeclaracion::contratosDe($servidorIds);
        $declaraciones = DeclaracionJuramentada::whereIn('servidor_id', $servidorIds)
            ->orderByDesc('fecha_declaracion')->orderByDesc('id')->get()->groupBy('servidor_id');

        $faltan = function (Collection $vinculos, TipoDeclaracion $tipo) use ($servidores, $contratos, $declaraciones) {
            return $vinculos->map(function (int $servidorId, int $contratoId) use ($tipo, $servidores, $contratos, $declaraciones) {
                $suyos = $contratos->get($servidorId, collect());
                $vinculo = $suyos->firstWhere('id', $contratoId);

                return self::laDe($vinculo, $tipo, $declaraciones->get($servidorId, collect()), $suyos)
                    ? null
                    : $this->fila($tipo, $servidores->get($servidorId), $vinculo);
            })->filter()->values();
        };

        return $faltan($empiezan, TipoDeclaracion::INICIO_GESTION)
            ->concat($faltan($terminan, TipoDeclaracion::FIN_GESTION));
    }

    private function fila(TipoDeclaracion $tipo, Servidor $servidor, ContratoServidor $vinculo): DeclaracionPorPresentar
    {
        $fecha = self::fechaDelHecho($vinculo, $tipo);

        return new DeclaracionPorPresentar($tipo, $servidor, $vinculo, $fecha, $tipo === TipoDeclaracion::FIN_GESTION
            ? $this->calcularDiasHabiles($fecha, self::DIAS_HABILES_DEL_FIN)
            : $fecha);
    }

    /**
     * Quien cumple ese mes dos años desde su última declaración de inicio o
     * periódica registrada en el SGTH: del sistema anterior no hay un listado
     * (D7). Solo quien ese día sigue con su vínculo; quien ya salió presenta la
     * de fin.
     *
     * @return Collection<int, DeclaracionPorPresentar>
     */
    private function periodicas(Carbon $desde): Collection
    {
        $tipos = array_column(self::CUENTAN_PARA_LA_PERIODICA, 'value');
        $primero = $desde->copy()->subYears(self::ANIOS_ENTRE_PERIODICAS);

        $ultimas = DeclaracionJuramentada::query()
            ->whereIn('tipo_declaracion', $tipos)
            ->whereBetween('fecha_declaracion', [$primero->toDateString(), $primero->copy()->endOfMonth()->toDateString()])
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('declaraciones_juramentadas as otra')
                ->whereColumn('otra.servidor_id', 'declaraciones_juramentadas.servidor_id')
                ->whereNull('otra.deleted_at')
                ->whereIn('otra.tipo_declaracion', $tipos)
                ->whereRaw('(otra.fecha_declaracion, otra.id) > (declaraciones_juramentadas.fecha_declaracion, declaraciones_juramentadas.id)'))
            ->whereHas('servidor')->with('servidor')
            ->get();

        $contratos = VinculoDeLaDeclaracion::contratosDe($ultimas->pluck('servidor_id'));

        return $ultimas->map(function (DeclaracionJuramentada $ultima) use ($contratos) {
            // La del 29 de febrero vence el 28 del segundo año.
            $limite = $ultima->fecha_declaracion->copy()->addYearsNoOverflow(self::ANIOS_ENTRE_PERIODICAS);
            $vinculo = $contratos->get($ultima->servidor_id, collect())
                ->last(fn (ContratoServidor $c) => $c->estado === EstadoContrato::VIGENTE
                    && ($c->fecha_fin === null || $c->fecha_fin->gte($limite)));

            return $vinculo
                ? new DeclaracionPorPresentar(TipoDeclaracion::PERIODICA, $ultima->servidor, $vinculo, $ultima->fecha_declaracion, $limite)
                : null;
        })->filter()->values();
    }

    /**
     * De qué servidor es cada vínculo que cumple la condición. Sin los
     * cancelados, los anulados ni los de fichas eliminadas.
     *
     * @param  callable(Builder<ContratoServidor>): mixed  $condicion
     * @return Collection<int, int>  servidor por contrato
     */
    private function vinculos(callable $condicion): Collection
    {
        return ContratoServidor::query()
            ->where('estado', '!=', EstadoContrato::CANCELADO->value)
            ->whereHas('servidor')
            ->tap($condicion)
            ->pluck('servidor_id', 'id');
    }

    /**
     * Las salidas en que Talento Humano marcó que la declaración no aplica, por
     * ejemplo por fallecimiento. No cuenta el «no aplica» que el sistema pone
     * solo a los servicios profesionales: ellos también la presentan, y son 8
     * de los 11 fines de gestión que se informaron en enero de 2026.
     *
     * @return Collection<int, int>  por contrato
     */
    private function finesQueNoAplican(): Collection
    {
        return Desvinculacion::query()
            ->where('estado', '!=', Desvinculacion::CANCELADA)
            ->whereHas('pasos', fn (Builder $q) => $q
                ->where('paso', PasoDesvinculacion::DECLARACION->value)
                ->where('estado', DesvinculacionPaso::NO_APLICA)
                ->whereNotNull('registrado_por'))
            ->pluck('contrato_id', 'contrato_id');
    }

    /**
     * @param  Collection<int, DeclaracionJuramentada>  $declaraciones  las del servidor
     * @param  Collection<int, ContratoServidor>  $contratos  los del servidor
     */
    private static function laDe(
        ContratoServidor $vinculo,
        TipoDeclaracion $tipo,
        Collection $declaraciones,
        Collection $contratos,
    ): ?DeclaracionJuramentada {
        $desde = self::fechaDelHecho($vinculo, $tipo)?->copy()->subDays(self::DIAS_DE_ANTICIPACION)->toDateString();

        return $declaraciones->first(fn (DeclaracionJuramentada $d) => $d->tipo_declaracion === $tipo
            && VinculoDeLaDeclaracion::de($d, $contratos)?->id === $vinculo->id
            // La que se registró para ese vínculo vale con cualquier fecha.
            && ($d->contrato_id === $vinculo->id || $desde === null || $d->fecha_declaracion->toDateString() >= $desde));
    }

    private static function fechaDelHecho(ContratoServidor $vinculo, TipoDeclaracion $tipo): ?Carbon
    {
        return $tipo === TipoDeclaracion::FIN_GESTION ? $vinculo->fecha_fin : $vinculo->fecha_inicio;
    }
}
