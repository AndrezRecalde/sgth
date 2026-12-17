<?php

namespace App\Services\TalentoHumano\Inicio;

use App\Enums\EstadoAccionPersonal;
use App\Enums\EstadoConvocatoria;
use App\Enums\EstadoPermiso;
use App\Enums\EstadoSumario;
use App\Enums\EstadoVacacion;
use App\Enums\EstadoVistoBueno;
use App\Enums\Permiso;
use App\Enums\TipoMovimientoPersonal;
use App\Enums\TipoPermiso;
use App\Models\Asistencia\Licencia;
use App\Models\Asistencia\PermisoServidor;
use App\Models\Asistencia\Vacacion;
use App\Models\Disciplinario\Sumario;
use App\Models\Disciplinario\VistoBueno;
use App\Models\Expediente\MovimientoPersonal;
use App\Models\Expediente\Servidor;
use App\Models\Seleccion\Convocatoria;
use App\Models\User;
use App\Contracts\Disciplinario\DisciplinarioServiceInterface;
use App\Services\Asistencia\ConsolidadoPermisoService;
use App\Services\Dispensario\CoberturaCertificacionService;
use App\Services\Estructura\PlantillaService;
use App\Services\Pasantias\ReportesPasantias;
use Illuminate\Support\Facades\Cache;

/**
 * El Inicio de Talento Humano (docs/diseno-inicio-talento-humano.md, 4.4):
 * `GET sgth/inicio`, por bloques como el de Tecnologías. Un bloque para el que
 * el usuario no tiene permiso va en null, y la pantalla no lo pinta; dentro de
 * «Por atender», «Próximos plazos» y «Procesos en curso», cada fila o tarjeta
 * sale solo con el permiso del listado al que lleva.
 *
 * La plantilla y la asistencia del mes son cifras institucionales y se
 * guardan 5 minutos para todos. Las bandejas y los plazos van sin caché.
 */
final class TableroThService
{
    private const CACHE_SEGUNDOS = 300;

    /** Movimientos del mes: qué tipos de acción cuentan como cada uno. */
    private const MOVIMIENTOS = [
        'ingresos'  => [TipoMovimientoPersonal::INGRESO],
        'salidas'   => [TipoMovimientoPersonal::CESACION_FUNCIONES, TipoMovimientoPersonal::DESTITUCION],
        'traslados' => [
            TipoMovimientoPersonal::TRASLADO,
            TipoMovimientoPersonal::TRASPASO,
            TipoMovimientoPersonal::TRASPASO_PUESTO,
            TipoMovimientoPersonal::CAMBIO_ADMINISTRATIVO,
        ],
    ];

    public function __construct(
        private readonly BandejasTh $bandejas,
        private readonly PlazosTh $plazos,
        private readonly PlantillaService $plantillaService,
        private readonly ConsolidadoPermisoService $consolidado,
        private readonly ReportesPasantias $pasantias,
        private readonly CoberturaCertificacionService $cobertura,
        private readonly DisciplinarioServiceInterface $disciplinario,
    ) {}

    /**
     * @return array{hoy: ?array<string, mixed>, por_atender: ?list<array<string, mixed>>, plazos: ?array<string, mixed>, plantilla: ?array<string, mixed>, asistencia_mes: ?array<string, mixed>, procesos: ?array<string, mixed>}
     */
    public function para(User $user): array
    {
        $plazos = $this->plazos->para($user);

        return [
            'hoy'            => $this->hoy($user, $plazos),
            'por_atender'    => $this->bandejas->para($user),
            'plazos'         => $plazos,
            'plantilla'      => $user->can(Permiso::VER_ESTRUCTURA->value) ? $this->plantilla($user) : null,
            'asistencia_mes' => $user->can(Permiso::VER_PERMISOS_TODOS->value) ? $this->asistenciaDelMes() : null,
            'procesos'       => $this->procesos($user),
        ];
    }

    /**
     * Las cuatro tarjetas de arriba, cada una con su permiso.
     *
     * @param  array{proximos: list<array{dias_restantes: int}>}|null  $plazos
     * @return array{servidores_activos: ?array{total: int, sin_vinculo: int}, ausentes_hoy: ?array{total: int, vacaciones: int, licencias: int, permisos: int, actos: int}, ocupacion: ?array{porcentaje: float, vacantes: int}, vencen_en_30_dias: ?array{total: int, vencidos: int, proximos_7_dias: int}}|null
     */
    private function hoy(User $user, ?array $plazos): ?array
    {
        $estructura = $user->can(Permiso::VER_ESTRUCTURA->value);
        $plazas = $estructura ? $this->resumenDePlantilla()['plazas'] : null;

        $tarjetas = [
            'servidores_activos' => $estructura ? $this->servidoresActivos() : null,
            'ausentes_hoy'       => $user->can(Permiso::VER_ASISTENCIA_TODOS->value) ? $this->ausentesHoy() : null,
            'ocupacion'          => $plazas ? ['porcentaje' => (float) $plazas['ocupacion'], 'vacantes' => (int) $plazas['vacantes']] : null,
            'vencen_en_30_dias'  => $plazos !== null && $this->plazos->veAlgunoConFecha($user)
                ? $this->vencen($plazos['proximos'])
                : null,
        ];

        return array_filter($tarjetas) === [] ? null : $tarjetas;
    }

    /**
     * Los servidores activos con vínculo vigente. El vínculo es el de la
     * relación `contratoVigente`, que mira el estado y no la fecha: un
     * contrato vencido sigue vigente hasta que Talento Humano aprueba la
     * cesación (ConsolidadoPermisoService).
     *
     * @return array{total: int, sin_vinculo: int}
     */
    private function servidoresActivos(): array
    {
        return [
            'total'       => Servidor::where('estado', true)->has('contratoVigente')->count(),
            'sin_vinculo' => Servidor::where('estado', true)->doesntHave('contratoVigente')->count(),
        ];
    }

    /**
     * Personas distintas fuera hoy, por cuatro vías (D6): vacación confirmada
     * que cubre hoy (`registrada` o, si la tarea de las 05:45 no corrió,
     * `gozada`), licencia sin anular, permiso concedido para hoy y ausencia
     * por acto vigente. Sin las marcaciones. Solo servidores activos.
     *
     * @return array{total: int, vacaciones: int, licencias: int, permisos: int, actos: int}
     */
    private function ausentesHoy(): array
    {
        $hoy = today()->toDateString();

        $vias = [
            'vacaciones' => Vacacion::whereIn('estado', EstadoVacacion::confirmadas())
                ->whereDate('fecha_inicio', '<=', $hoy)->whereDate('fecha_fin', '>=', $hoy)
                ->pluck('servidor_id'),
            'licencias' => Licencia::whereNull('anulado_en')
                ->whereDate('fecha_inicio', '<=', $hoy)->whereDate('fecha_fin', '>=', $hoy)
                ->pluck('servidor_id'),
            'permisos' => PermisoServidor::whereDate('fecha', $hoy)
                ->whereIn('estado', EstadoPermiso::concedidos())
                ->pluck('servidor_id'),
            'actos' => MovimientoPersonal::query()->esAusenciaTemporal()->ausenciaVigenteEn($hoy)
                ->pluck('servidor_id'),
        ];

        $activos = Servidor::where('estado', true)
            ->whereIn('id', collect($vias)->flatten()->unique()->values())
            ->pluck('id')
            ->flip();

        $deActivos = fn ($ids) => $ids->unique()->filter(fn ($id) => $activos->has($id))->count();

        return [
            'total'      => $activos->count(),
            'vacaciones' => $deActivos($vias['vacaciones']),
            'licencias'  => $deActivos($vias['licencias']),
            'permisos'   => $deActivos($vias['permisos']),
            'actos'      => $deActivos($vias['actos']),
        ];
    }

    /**
     * @param  list<array{dias_restantes: int}>  $proximos
     * @return array{total: int, vencidos: int, proximos_7_dias: int}
     */
    private function vencen(array $proximos): array
    {
        $dias = array_column($proximos, 'dias_restantes');

        return [
            'total'           => count($dias),
            'vencidos'        => count(array_filter($dias, fn (int $d) => $d < 0)),
            'proximos_7_dias' => count(array_filter($dias, fn (int $d) => $d >= 0 && $d <= 7)),
        ];
    }

    /**
     * La plantilla, de la misma fuente que su pantalla: así las dos cifras no
     * pueden diferir. Los movimientos del mes piden además ver el expediente.
     *
     * @return array{plazas: array{total: int, ocupadas: int, vacantes: int, ocupacion: float}, por_regimen: list<array<string, mixed>>, por_modalidad: list<array<string, mixed>>, movimientos: ?array{ingresos: int, salidas: int, traslados: int}}
     */
    private function plantilla(User $user): array
    {
        $resumen = $this->resumenDePlantilla();

        return [
            'plazas'        => $resumen['plazas'],
            'por_regimen'   => $resumen['por_regimen'],
            'por_modalidad' => $resumen['por_modalidad'],
            'movimientos'   => $user->can(Permiso::VER_EXPEDIENTE_TODOS->value) ? $this->movimientosDelMes() : null,
        ];
    }

    /** @return array<string, mixed> */
    private function resumenDePlantilla(): array
    {
        return Cache::remember('sgth:inicio:plantilla', self::CACHE_SEGUNDOS, fn () => $this->plantillaService->resumen());
    }

    /**
     * Ingresos, salidas y traslados del mes, contando solo las acciones
     * registradas o notificadas: los borradores y las anuladas no son
     * movimientos. Así fallaba `nuevos_ingresos_mes` en el tablero viejo,
     * `reporteria/dashboard`, que se retiró el 2026-12-16 (D9 del diseño).
     *
     * @return array{ingresos: int, salidas: int, traslados: int}
     */
    private function movimientosDelMes(): array
    {
        return Cache::remember('sgth:inicio:movimientos:'.today()->format('Y-m-d'), self::CACHE_SEGUNDOS, function () {
            $base = MovimientoPersonal::whereIn('estado', [
                EstadoAccionPersonal::REGISTRADA->value,
                EstadoAccionPersonal::NOTIFICADA->value,
            ])->whereBetween('fecha_efectiva', [today()->startOfMonth()->toDateString(), today()->endOfMonth()->toDateString()]);

            return array_map(
                fn (array $tipos) => (clone $base)->whereIn('tipo_movimiento', array_map(fn ($t) => $t->value, $tipos))->count(),
                self::MOVIMIENTOS,
            );
        });
    }

    /**
     * Los permisos concedidos del mes, por tipo, frente a los mismos días del
     * mes anterior (D7): el 16, contra el 1 al 16 del mes pasado. Con la misma
     * consulta del Consolidado de permisos. Y las faltas injustificadas.
     *
     * @return array{desde: string, hasta: string, por_tipo: list<array{tipo: string, etiqueta: string, mes: int, mes_anterior: int}>, faltas_injustificadas: int}
     */
    private function asistenciaDelMes(): array
    {
        $hoy = today();

        return Cache::remember('sgth:inicio:asistencia:'.$hoy->format('Y-m-d'), self::CACHE_SEGUNDOS, function () use ($hoy) {
            $desde = $hoy->copy()->startOfMonth();
            $anteriorDesde = $desde->copy()->subMonthNoOverflow();
            $anteriorHasta = $hoy->copy()->subMonthNoOverflow()->min($anteriorDesde->copy()->endOfMonth());

            $total = fn (string $de, string $a, TipoPermiso $tipo) => (int) $this->consolidado
                ->generar($de, $a, $tipo->value)['totales']['total_permisos'];

            return [
                'desde'    => $desde->toDateString(),
                'hasta'    => $hoy->toDateString(),
                'por_tipo' => array_map(fn (TipoPermiso $tipo) => [
                    'tipo'         => $tipo->value,
                    'etiqueta'     => $tipo->etiqueta(),
                    'mes'          => $total($desde->toDateString(), $hoy->toDateString(), $tipo),
                    'mes_anterior' => $total($anteriorDesde->toDateString(), $anteriorHasta->toDateString(), $tipo),
                ], TipoPermiso::cases()),
                'faltas_injustificadas' => PermisoServidor::where('estado', EstadoPermiso::FALTA_INJUSTIFICADA->value)
                    ->whereBetween('fecha', [$desde->toDateString(), $hoy->toDateString()])
                    ->count(),
            ];
        });
    }

    /**
     * Las cuatro tarjetas de procesos largos, cada una con su permiso.
     *
     * @return array{reclutamiento: ?array{publicadas: int, en_evaluacion: int, en_evaluacion_medica: int}, pasantias: ?array{en_curso: int, por_iniciar: int, por_cerrar: int, sin_tutor: int}, disciplinario: ?array{sumarios_en_tramite: int, con_plazo_vencido: int, vistos_buenos_en_tramite: int}, certificaciones: ?array{total: int, al_dia: int, por_vencer: int, vencida: int, sin_evaluacion: int}}|null
     */
    private function procesos(User $user): ?array
    {
        $tarjetas = [
            'reclutamiento'  => $user->can(Permiso::VER_POSTULANTES->value) ? $this->reclutamiento() : null,
            'pasantias'      => $user->can(Permiso::VER_PASANTIAS->value) ? $this->pasantiasEnCurso() : null,
            'disciplinario'  => $user->can(Permiso::VER_SUMARIOS->value) ? $this->disciplinario() : null,
            'certificaciones' => $user->can(Permiso::VER_CERTIFICACIONES_MEDICAS->value) ? $this->cobertura->resumen() : null,
        ];

        return array_filter($tarjetas) === [] ? null : $tarjetas;
    }

    /**
     * Las convocatorias en curso, sin los contenedores de Reclutamiento
     * Express. `en_evaluacion` solo queda en datos antiguos; se cuenta igual.
     *
     * @return array{publicadas: int, en_evaluacion: int, en_evaluacion_medica: int}
     */
    private function reclutamiento(): array
    {
        $porEstado = Convocatoria::where('es_contenedor_permanente', false)
            ->whereIn('estado', [
                EstadoConvocatoria::PUBLICADA->value,
                EstadoConvocatoria::EN_EVALUACION->value,
                EstadoConvocatoria::EN_EVALUACION_MEDICA->value,
            ])
            ->selectRaw('estado, count(*) as total')
            ->groupBy('estado')
            ->pluck('total', 'estado');

        return [
            'publicadas'           => (int) ($porEstado[EstadoConvocatoria::PUBLICADA->value] ?? 0),
            'en_evaluacion'        => (int) ($porEstado[EstadoConvocatoria::EN_EVALUACION->value] ?? 0),
            'en_evaluacion_medica' => (int) ($porEstado[EstadoConvocatoria::EN_EVALUACION_MEDICA->value] ?? 0),
        ];
    }

    /** @return array{en_curso: int, por_iniciar: int, por_cerrar: int, sin_tutor: int} */
    private function pasantiasEnCurso(): array
    {
        $tarjetas = $this->pasantias->tarjetas(today());

        return [
            'en_curso'    => $tarjetas['en_curso'],
            'por_iniciar' => $tarjetas['por_iniciar'],
            'por_cerrar'  => $tarjetas['por_cerrar'],
            'sin_tutor'   => $tarjetas['sin_tutor'],
        ];
    }

    /**
     * Sumarios en trámite (todo lo que no está resuelto ni cerrado, como en
     * DisciplinarioService::abrirSumario), los que tienen un plazo vencido, y
     * los vistos buenos que siguen abiertos.
     *
     * @return array{sumarios_en_tramite: int, con_plazo_vencido: int, vistos_buenos_en_tramite: int}
     */
    private function disciplinario(): array
    {
        $vencidos = array_filter($this->disciplinario->plazosLegalesEnCurso(), fn (array $p) => $p['vencido']);

        return [
            'sumarios_en_tramite' => Sumario::whereNotIn('estado', [
                EstadoSumario::RESUELTO->value,
                EstadoSumario::CERRADO->value,
            ])->count(),
            'con_plazo_vencido'        => count(array_unique(array_column($vencidos, 'sumario_id'))),
            'vistos_buenos_en_tramite' => VistoBueno::whereIn('estado', [
                EstadoVistoBueno::SOLICITADO->value,
                EstadoVistoBueno::NOTIFICADO->value,
                EstadoVistoBueno::EN_INVESTIGACION->value,
            ])->count(),
        ];
    }
}
