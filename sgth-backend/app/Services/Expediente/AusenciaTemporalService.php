<?php

namespace App\Services\Expediente;

use App\Enums\EstadoAccionPersonal;
use App\Enums\EstadoContrato;
use App\Enums\EstadoSubrogacion;
use App\Enums\TipoAusenciaTitular;
use App\Models\Expediente\ContratoServidor;
use App\Models\Expediente\MovimientoPersonal;
use App\Models\Expediente\Subrogacion;
use Illuminate\Support\Collection;

/**
 * Ausencias temporales: quién no está y desde cuándo, y si el hueco ya está
 * cubierto.
 *
 * Talento Humano necesita esto para contratar personal de apoyo mientras el
 * titular está en comisión de servicios o con licencia sin remuneración. La
 * ausencia no es un estado guardado — se deriva del período de la acción de
 * personal, de modo que al vencer desaparece sola del listado sin que ninguna
 * tarea tenga que apagarla.
 */
class AusenciaTemporalService
{
    /**
     * @param  array{fecha?: ?string, cubiertas?: ?bool, unidad_id?: ?int}  $filtros
     * @return list<array<string, mixed>>
     */
    public function listar(array $filtros = []): array
    {
        $fecha = $filtros['fecha'] ?? now()->toDateString();

        $ausencias = MovimientoPersonal::query()
            ->esAusenciaTemporal()
            // En curso y por venir: un reemplazo se contrata antes de que el
            // titular se vaya (N6).
            ->ausenciaEnCursoOPorVenirEn($fecha)
            ->with([
                'servidor:id,nombre,apellido,cedula',
                // finEfectivo() los mira para cortar la ausencia en el cese (T5).
                'servidor.contratos:id,servidor_id,estado,fecha_inicio,fecha_fin',
                'unidadOrigen:id,nombre',
                'puestoOrigen.cargo:id,nombre',
                'unidadDestino:id,nombre',
                'reintegro',
            ])
            // Primero las que ya corren, después las que vienen; el id
            // desempata para que el orden no dependa del plan de la consulta.
            ->orderBy('fecha_inicio')
            ->orderBy('fecha_fin')
            ->orderBy('id')
            ->get();

        $reemplazos = $this->reemplazosDe($ausencias->pluck('id')->all());
        $subrogaciones = $this->subrogacionesDe($ausencias->pluck('id')->all());

        $filas = $ausencias->map(function (MovimientoPersonal $ausencia) use ($reemplazos, $subrogaciones, $fecha) {
            $reemplazo = $reemplazos->get($ausencia->id);

            return [
                'id'               => $ausencia->id,
                'codigo_registro'  => $ausencia->codigo_registro,
                'tipo_movimiento'  => $ausencia->tipo_movimiento?->value,
                'subtipo_movimiento' => $ausencia->subtipo_movimiento?->value,
                'etiqueta'         => $ausencia->etiquetaAusencia(),
                'desde'            => $ausencia->fecha_inicio?->toDateString(),
                // Todavía no empieza: el reemplazo se prepara ahora, no cuando
                // el titular ya se fue (N6).
                'por_venir'        => $ausencia->fecha_inicio !== null
                    && $ausencia->fecha_inicio->toDateString() > $fecha,
                // La fecha en que termina de verdad: si el titular ya tiene su
                // reintegro, el día anterior al regreso (fase 2.4).
                'hasta'            => $ausencia->finEfectivo()?->toDateString(),
                'dias_restantes'   => $this->diasRestantes($ausencia),
                'reintegro'        => $this->reintegroDe($ausencia),
                'servidor'         => [
                    'id'       => $ausencia->servidor?->id,
                    'nombre'   => trim(($ausencia->servidor?->apellido ?? '').' '.($ausencia->servidor?->nombre ?? '')),
                    'cedula'   => $ausencia->servidor?->cedula,
                ],
                // Los ids acompañan a los nombres para que el formulario de
                // reemplazo pueda preseleccionar el puesto del ausente: el
                // suplente entra a esa misma plaza, no a otra.
                'unidad'           => $ausencia->unidadOrigen?->nombre,
                'unidad_id'        => $ausencia->unidad_origen_id,
                'puesto'           => $ausencia->puestoOrigen?->cargo?->nombre,
                'puesto_id'        => $ausencia->puesto_origen_id,
                'destino'          => $ausencia->unidadDestino?->nombre,
                // Una jefatura se cubre con subrogación o encargo, no con un
                // reemplazo contratado [TH 19; fase 3.1].
                'es_jefatura'      => (bool) $ausencia->puestoOrigen?->es_jefe,
                'reemplazo'        => $reemplazo,
                // Quien la subroga: la jefatura se cubre así, y salía «sin
                // cubrir» con la subrogación activa (hallazgo T14).
                'subrogacion'      => $subrogaciones->get($ausencia->id),
            ];
        });

        // Cubierta, por contrato de reemplazo o por subrogación.
        if (array_key_exists('cubiertas', $filtros) && $filtros['cubiertas'] !== null) {
            $filas = $filas->filter(
                fn (array $f) => ((bool) $f['reemplazo'] || (bool) $f['subrogacion']) === (bool) $filtros['cubiertas']
            );
        }

        return $filas->values()->all();
    }

    /**
     * Reemplazo vigente por ausencia. Solo se consideran los contratos ya
     * materializados: un ingreso en borrador todavía puede anularse, y
     * mostrarlo como cobertura le haría creer a Talento Humano que el hueco
     * está resuelto cuando aún no lo está.
     *
     * @param  list<int>  $ausenciaIds
     * @return Collection<int, array<string, mixed>>
     */
    private function reemplazosDe(array $ausenciaIds): Collection
    {
        if ($ausenciaIds === []) {
            return collect();
        }

        return ContratoServidor::whereIn('cubre_movimiento_id', $ausenciaIds)
            ->where('estado', EstadoContrato::VIGENTE->value)
            ->with('servidor:id,nombre,apellido,cedula')
            ->get()
            ->keyBy('cubre_movimiento_id')
            ->map(fn (ContratoServidor $c) => [
                'contrato_id'       => $c->id,
                'numero_contrato'   => $c->numero_contrato,
                'tipo_nombramiento' => $c->tipo_nombramiento?->value,
                'desde'             => $c->fecha_inicio?->toDateString(),
                'hasta'             => $c->fecha_fin?->toDateString(),
                'servidor'          => [
                    'id'     => $c->servidor?->id,
                    'nombre' => trim(($c->servidor?->apellido ?? '').' '.($c->servidor?->nombre ?? '')),
                    'cedula' => $c->servidor?->cedula,
                ],
            ]);
    }

    /**
     * La subrogación que cubre cada ausencia: la que nació de ella (fase 5.2),
     * pendiente o activa, con su acción ya emitida. Como en el reemplazo, una en
     * borrador todavía puede anularse y no se cuenta: haría creer que el hueco
     * está resuelto. La registrada que aún no rige sí, porque la ausencia por
     * venir sale en el listado justamente para cubrirla antes (N6).
     */
    private function subrogacionesDe(array $ausenciaIds): Collection
    {
        if ($ausenciaIds === []) {
            return collect();
        }

        return Subrogacion::where('ausencia_tipo', TipoAusenciaTitular::ACCION_PERSONAL->value)
            ->whereIn('ausencia_id', $ausenciaIds)
            ->whereIn('estado', [EstadoSubrogacion::PENDIENTE->value, EstadoSubrogacion::ACTIVA->value])
            ->whereHas('movimientoPersonal', fn ($m) => $m->whereIn('estado', [
                EstadoAccionPersonal::REGISTRADA->value, EstadoAccionPersonal::NOTIFICADA->value,
            ]))
            ->with('subrogante:id,nombre,apellido,cedula')
            ->orderBy('id')
            ->get()
            ->keyBy('ausencia_id')
            ->map(fn (Subrogacion $s) => [
                'id'       => $s->id,
                'tipo'     => $s->tipo->value,
                'estado'   => $s->estado->value,
                'desde'    => $s->fecha_inicio?->toDateString(),
                'hasta'    => $s->fecha_fin?->toDateString(),
                'servidor' => [
                    'id'     => $s->subrogante?->id,
                    'nombre' => trim(($s->subrogante?->apellido ?? '').' '.($s->subrogante?->nombre ?? '')),
                    'cedula' => $s->subrogante?->cedula,
                ],
            ]);
    }

    /** Null cuando la ausencia no tiene fecha de fin pactada. */
    private function diasRestantes(MovimientoPersonal $ausencia): ?int
    {
        $fin = $ausencia->finEfectivo();

        if (! $fin) {
            return null;
        }

        return (int) now()->startOfDay()->diffInDays($fin, false);
    }

    /**
     * El reintegro de la ausencia, en trámite o emitido, para que la pantalla
     * no ofrezca preparar otro.
     *
     * @return array{id: int, estado: string, codigo_registro: ?string, fecha_regreso: ?string}|null
     */
    private function reintegroDe(MovimientoPersonal $ausencia): ?array
    {
        $reintegro = $ausencia->reintegro;

        if (! $reintegro) {
            return null;
        }

        return [
            'id'              => $reintegro->id,
            'estado'          => $reintegro->estado->value,
            'codigo_registro' => $reintegro->codigo_registro,
            'fecha_regreso'   => $reintegro->fecha_efectiva?->toDateString(),
        ];
    }
}
