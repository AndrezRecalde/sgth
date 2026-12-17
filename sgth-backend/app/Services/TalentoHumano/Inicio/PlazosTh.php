<?php

namespace App\Services\TalentoHumano\Inicio;

use App\Contracts\Disciplinario\DisciplinarioServiceInterface;
use App\Enums\Permiso;
use App\Enums\SituacionConvenio;
use App\Models\Disciplinario\Sumario;
use App\Models\Expediente\ContratoServidor;
use App\Models\Expediente\MovimientoPersonal;
use App\Models\Expediente\Subrogacion;
use App\Models\Pasantias\ConvenioInstitucionEducativa;
use App\Models\User;
use App\Services\Asistencia\TopeAcumulacionService;
use App\Services\Expediente\PeriodoDePruebaService;
use App\Services\Expediente\VencimientosService;
use App\Services\Pasantias\ReportesPasantias;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * «Próximos plazos» del Inicio de Talento Humano: lo que vence en los próximos
 * 30 días, por persona, y lo que se sigue sin fecha propia, agregado
 * (docs/diseno-inicio-talento-humano.md, 4.3; D2). Cada clase de plazo sale
 * con la guarda de su listado: la del período de prueba, las ausencias y las
 * subrogaciones va hoy por rol, como sus rutas.
 *
 * Las reglas no se escriben de nuevo: vienen de VencimientosService,
 * PeriodoDePruebaService, DisciplinarioService::plazosLegalesEnCurso,
 * TopeAcumulacionService, ReportesPasantias y el convenio. Las cédulas siguen
 * la regla de PedidoDeDocumentos, que es por servidor, en una sola consulta.
 */
final class PlazosTh
{
    /** La ventana de «Próximos plazos» (D2). */
    public const DIAS = 30;

    /** Las cédulas se piden 60 días antes de caducar (PedidoDeDocumentos::DIAS_ANTES_DE_CADUCAR). */
    public const DIAS_CEDULA = 60;

    private const ROLES_PRUEBA_Y_AUSENCIAS = ['admin-uath', 'asistente-uath'];

    private const ROLES_SUBROGACIONES = ['admin-uath', 'asistente-uath', 'auditor'];

    public function __construct(
        private readonly VencimientosService $vencimientos,
        private readonly PeriodoDePruebaService $periodos,
        private readonly DisciplinarioServiceInterface $disciplinario,
        private readonly TopeAcumulacionService $tope,
        private readonly ReportesPasantias $pasantias,
    ) {}

    /**
     * @return array{proximos: list<array{tipo: string, fecha: string, dias_restantes: int, servidor: ?array{id: int, nombre: string}, unidad: ?string, detalle: ?string, referencia_id: int}>, en_seguimiento: list<array{tipo: string, total: int}>}|null
     */
    public function para(User $user): ?array
    {
        $hoy = today();
        $hasta = $hoy->copy()->addDays(self::DIAS);

        [
            'contratos' => $veContratos, 'prueba' => $vePrueba, 'subrogaciones' => $veSubrogaciones,
            'sumarios' => $veSumarios, 'pasantias' => $vePasantias, 'cedulas' => $veCedulas, 'tope' => $veTope,
        ] = $this->queVe($user);

        if (! ($veContratos || $vePrueba || $veSubrogaciones || $veSumarios || $vePasantias || $veCedulas || $veTope)) {
            return null;
        }

        $proximos = [
            ...($veContratos ? $this->contratos($hoy, $hasta) : []),
            ...($vePrueba ? $this->periodosDePrueba($hoy, $hasta) : []),
            ...($vePrueba ? $this->ausencias($hoy, $hasta) : []),
            ...($veSubrogaciones ? $this->subrogaciones($hoy, $hasta) : []),
            ...($vePasantias ? $this->convenios($hoy) : []),
            ...($veSumarios ? $this->sumarios($hoy, $hasta) : []),
        ];

        // Por fecha; el tipo y la referencia desempatan, para que el orden no
        // cambie de una carga a otra.
        usort($proximos, fn (array $a, array $b) => [$a['fecha'], $a['tipo'], $a['referencia_id']]
            <=> [$b['fecha'], $b['tipo'], $b['referencia_id']]);

        $seguimiento = array_values(array_filter([
            $veCedulas ? ['tipo' => 'cedulas_por_caducar', 'total' => $this->cedulasPorCaducar($hoy)] : null,
            $veTope ? ['tipo' => 'vacaciones_cerca_del_tope', 'total' => $this->tope->enSeguimiento()->count()] : null,
            $vePasantias ? ['tipo' => 'pasantias_por_cerrar', 'total' => $this->pasantias->tarjetas($hoy)['por_cerrar']] : null,
        ]));

        return ['proximos' => $proximos, 'en_seguimiento' => $seguimiento];
    }

    /**
     * ¿Ve algún plazo con fecha? Los agregados —cédulas, vacaciones cerca del
     * tope, pasantías por cerrar— no tienen una: la tarjeta «Vencen en 30
     * días» sale solo a quien ve alguno que sí (diseño, 4.3).
     */
    public function veAlgunoConFecha(User $user): bool
    {
        $ve = $this->queVe($user);

        return $ve['contratos'] || $ve['prueba'] || $ve['subrogaciones'] || $ve['sumarios'] || $ve['pasantias'];
    }

    /**
     * Qué clases de plazo ve el usuario: la guarda del listado de cada una.
     *
     * @return array{contratos: bool, prueba: bool, subrogaciones: bool, sumarios: bool, pasantias: bool, cedulas: bool, tope: bool}
     */
    private function queVe(User $user): array
    {
        return [
            'contratos'     => $user->can(Permiso::VER_EXPEDIENTE_TODOS->value),
            'prueba'        => $user->hasAnyRole(self::ROLES_PRUEBA_Y_AUSENCIAS),
            'subrogaciones' => $user->hasAnyRole(self::ROLES_SUBROGACIONES),
            'sumarios'      => $user->can(Permiso::VER_SUMARIOS->value),
            'pasantias'     => $user->can(Permiso::VER_PASANTIAS->value),
            'cedulas'       => $user->can(Permiso::GESTIONAR_CAMPANAS_DOCUMENTOS->value),
            // Los mismos permisos que `asistencia/periodos-vacaciones/excedentes`.
            'tope'          => $user->canAny([
                Permiso::VER_ASISTENCIA_TODOS->value,
                Permiso::GESTIONAR_VACACIONES->value,
                Permiso::APROBAR_VACACIONES->value,
            ]),
        ];
    }

    /** @return list<array{tipo: string, fecha: string, dias_restantes: int, servidor: ?array{id: int, nombre: string}, unidad: ?string, detalle: ?string, referencia_id: int}> */
    private function contratos(Carbon $hoy, Carbon $hasta): array
    {
        return $this->vencimientos->contratosPorVencer($hoy->toDateString(), $hasta->toDateString())
            ->map(fn (ContratoServidor $c) => $this->fila(
                'contrato',
                $c->fecha_fin,
                $hoy,
                $c->servidor ? ['id' => $c->servidor->id, 'nombre' => $this->nombre($c->servidor->apellido, $c->servidor->nombre)] : null,
                $c->unidadAdministrativa?->nombre,
                $c->tipo_nombramiento?->etiqueta(),
                $c->id,
            ))
            ->values()
            ->all();
    }

    /** @return list<array{tipo: string, fecha: string, dias_restantes: int, servidor: ?array{id: int, nombre: string}, unidad: ?string, detalle: ?string, referencia_id: int}> */
    private function periodosDePrueba(Carbon $hoy, Carbon $hasta): array
    {
        return collect($this->periodos->listar())
            ->filter(fn (array $p) => ! $p['concluida'] && $p['hasta'] !== null && $p['hasta'] <= $hasta->toDateString())
            ->map(fn (array $p) => $this->fila(
                'periodo_de_prueba',
                Carbon::parse($p['hasta']),
                $hoy,
                ['id' => $p['servidor']['id'], 'nombre' => $p['servidor']['nombre']],
                $p['unidad'] ?? null,
                $p['motivo_etiqueta'] ?? null,
                $p['contrato_id'],
            ))
            ->values()
            ->all();
    }

    /** @return list<array{tipo: string, fecha: string, dias_restantes: int, servidor: ?array{id: int, nombre: string}, unidad: ?string, detalle: ?string, referencia_id: int}> */
    private function ausencias(Carbon $hoy, Carbon $hasta): array
    {
        return $this->vencimientos->ausenciasPorVencer($hoy->toDateString(), $hasta->toDateString())
            ->map(fn (MovimientoPersonal $m) => $this->fila(
                'reintegro',
                $m->fecha_fin,
                $hoy,
                $m->servidor ? ['id' => $m->servidor->id, 'nombre' => $this->nombre($m->servidor->apellido, $m->servidor->nombre)] : null,
                null,
                $m->etiqueta(),
                $m->id,
            ))
            ->values()
            ->all();
    }

    /** @return list<array{tipo: string, fecha: string, dias_restantes: int, servidor: ?array{id: int, nombre: string}, unidad: ?string, detalle: ?string, referencia_id: int}> */
    private function subrogaciones(Carbon $hoy, Carbon $hasta): array
    {
        return Subrogacion::activaEnFecha($hoy)
            ->whereNotNull('fecha_fin')
            ->whereDate('fecha_fin', '<=', $hasta->toDateString())
            ->with(['subrogante:id,nombre,apellido', 'unidadAdministrativa:id,nombre'])
            ->orderBy('fecha_fin')
            ->orderBy('id')
            ->get()
            ->map(fn (Subrogacion $s) => $this->fila(
                'subrogacion',
                Carbon::parse($s->fecha_fin),
                $hoy,
                $s->subrogante ? ['id' => $s->subrogante->id, 'nombre' => $this->nombre($s->subrogante->apellido, $s->subrogante->nombre)] : null,
                $s->unidadAdministrativa?->nombre,
                $s->tipo?->etiqueta(),
                $s->id,
            ))
            ->values()
            ->all();
    }

    /**
     * Los convenios por vencer, con la misma regla que ReportesPasantias: la
     * situación del convenio, que mira su fin efectivo y avisa 60 días antes.
     *
     * @return list<array{tipo: string, fecha: string, dias_restantes: int, servidor: null, unidad: null, detalle: ?string, referencia_id: int}>
     */
    private function convenios(Carbon $hoy): array
    {
        return ConvenioInstitucionEducativa::with('institucion:id,nombre')
            ->get()
            ->filter(fn (ConvenioInstitucionEducativa $c) => $c->situacionEn($hoy) === SituacionConvenio::POR_VENCER
                && $c->finEfectivo() !== null)
            ->map(fn (ConvenioInstitucionEducativa $c) => $this->fila(
                'convenio_de_pasantia',
                $c->finEfectivo(),
                $hoy,
                null,
                null,
                $c->institucion?->nombre,
                $c->id,
            ))
            ->values()
            ->all();
    }

    /**
     * Los plazos procesales de los sumarios que vencen en la ventana o ya
     * vencieron. Sin el nombre del sumariado (D11): el número del sumario y su
     * unidad; el nombre se ve al abrirlo.
     *
     * @return list<array{tipo: string, fecha: string, dias_restantes: int, servidor: null, unidad: ?string, detalle: ?string, referencia_id: int}>
     */
    private function sumarios(Carbon $hoy, Carbon $hasta): array
    {
        $plazos = array_values(array_filter(
            $this->disciplinario->plazosLegalesEnCurso(),
            fn (array $p) => $p['fecha_limite'] <= $hasta->toDateString(),
        ));

        $unidades = Sumario::whereIn('id', array_column($plazos, 'sumario_id'))
            ->with('servidor:id,unidad_administrativa_id', 'servidor.unidadAdministrativa:id,nombre')
            ->get(['id', 'servidor_id'])
            ->mapWithKeys(fn (Sumario $s) => [$s->id => $s->servidor?->unidadAdministrativa?->nombre]);

        return array_map(fn (array $p) => $this->fila(
            'sumario',
            Carbon::parse($p['fecha_limite']),
            $hoy,
            null,
            $unidades[$p['sumario_id']] ?? null,
            $p['plazo'],
            $p['sumario_id'],
        ), $plazos);
    }

    /**
     * Las cédulas que caducan en los próximos 60 días y que el servidor no ha
     * renovado: la última cédula de cada servidor activo, con la regla de
     * PedidoDeDocumentos (vence en la ventana y se cargó antes de que empezara
     * el aviso). Las caducadas y las que faltan no entran: las pide la campaña.
     */
    private function cedulasPorCaducar(Carbon $hoy): int
    {
        $hasta = $hoy->copy()->addDays(self::DIAS_CEDULA)->toDateString();

        $ultimas = DB::table('documentos_servidor as d')
            ->join('servidores as s', 's.id', '=', 'd.servidor_id')
            ->where('s.estado', true)
            ->whereNull('s.deleted_at')
            ->whereNull('d.deleted_at')
            ->where('d.tipo_documento', 'cedula_identidad')
            ->selectRaw('distinct on (d.servidor_id) d.servidor_id, d.fecha_vencimiento, d.created_at')
            ->orderBy('d.servidor_id')
            ->orderByDesc('d.created_at')
            ->orderByDesc('d.id');

        return DB::query()->fromSub($ultimas, 'u')
            ->whereBetween('u.fecha_vencimiento', [$hoy->toDateString(), $hasta])
            ->whereRaw("u.created_at < u.fecha_vencimiento - interval '".self::DIAS_CEDULA." days'")
            ->count();
    }

    /** @return array{tipo: string, fecha: string, dias_restantes: int, servidor: ?array{id: int, nombre: string}, unidad: ?string, detalle: ?string, referencia_id: int} */
    private function fila(string $tipo, Carbon $fecha, Carbon $hoy, ?array $servidor, ?string $unidad, ?string $detalle, int $referencia): array
    {
        return [
            'tipo'           => $tipo,
            'fecha'          => $fecha->toDateString(),
            'dias_restantes' => (int) $hoy->diffInDays($fecha->copy()->startOfDay(), false),
            'servidor'       => $servidor,
            'unidad'         => $unidad,
            'detalle'        => $detalle,
            'referencia_id'  => $referencia,
        ];
    }

    private function nombre(?string $apellido, ?string $nombre): string
    {
        return trim(($apellido ?? '').' '.($nombre ?? ''));
    }
}
