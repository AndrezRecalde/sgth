<?php

namespace App\Services\Reporteria;

use App\Contracts\Reporteria\ReporteriaServiceInterface;
use App\Enums\EstadoTicket;
use App\Enums\RegimenLaboral;
use App\Exceptions\ReporteNoDisponibleException;
use App\Models\Dispensario\InventarioMedicina;
use App\Models\Dispensario\LoteMedicina;
use App\Models\Helpdesk\Ticket;
use App\Services\Estructura\MasaSalarialService;
use App\Services\Helpdesk\Tickets\MetricasTickets;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class ReporteriaService implements ReporteriaServiceInterface
{
    public function obtenerKpisDashboard(): array
    {
        // TTL de 5 minutos como indica el requerimiento
        return Cache::remember('sgth:dashboard:kpis', 300, function () {
            return [
                'personal' => $this->calcularKpisPersonal(),
                'asistencia' => $this->calcularKpisAsistencia(),
                'helpdesk' => $this->calcularKpisHelpdesk(),
                'dispensario' => $this->calcularKpisDispensario()
            ];
        });
    }

    private function calcularKpisPersonal(): array
    {
        // Mock de datos calculados
        // Aquí irían las consultas Eloquent como: Servidor::where('estado', true)->count()
        return [
            'total_servidores_activos' => DB::table('servidores')->whereNull('deleted_at')->count(),
            // Se arma desde el enum en vez de enumerar dos claves a mano.
            // Estaban escritas en MAYÚSCULAS contra una columna que guarda
            // minúsculas, así que ambos contadores devolvían cero desde
            // siempre; y al agregarse el tercer régimen en 2026 nadie se
            // acordó de este archivo. Recorriendo los casos, un régimen nuevo
            // aparece solo.
            'servidores_por_regimen' => collect(RegimenLaboral::cases())
                ->mapWithKeys(fn (RegimenLaboral $regimen) => [
                    $regimen->value => DB::table('servidores')
                        ->whereNull('deleted_at')
                        ->where('regimen_laboral', $regimen->value)
                        ->count(),
                ])
                ->all(),
            'servidores_por_unidad' => DB::table('servidores')
                ->join('unidades_administrativas', 'servidores.unidad_administrativa_id', '=', 'unidades_administrativas.id')
                ->select('unidades_administrativas.nombre', DB::raw('count(*) as total'))
                ->groupBy('unidades_administrativas.nombre')
                ->pluck('total', 'nombre')
                ->toArray(),
            'nuevos_ingresos_mes' => DB::table('movimientos_personal')
                ->where('tipo_movimiento', 'ingreso')
                ->whereMonth('fecha_efectiva', now()->month)
                ->whereYear('fecha_efectiva', now()->year)
                ->count()
        ];
    }

    private function calcularKpisAsistencia(): array
    {
        return [
            'faltas_injustificadas_mes' => DB::table('permisos_servidor')
                ->where('estado', 'falta_injustificada')
                ->whereMonth('fecha', now()->month)
                ->whereYear('fecha', now()->year)
                ->count(),
            'permisos_pendientes' => DB::table('permisos_servidor')
                ->where('estado', 'pendiente')
                ->count(),
            // Quienes llegan al 75 % de su tope de acumulación: 45 de 60 en
            // LOSEP, o de tres años de vacaciones en el Código del Trabajo.
            // Antes era «45 días» para todos, calculado servidor por servidor
            // con varias consultas cada uno; ahora es una consulta agregada.
            'vacaciones_proximas_vencer' => app(\App\Services\Asistencia\TopeAcumulacionService::class)
                ->enSeguimiento()
                ->map(fn (array $f) => ['servidor_id' => $f['servidor_id']])
                ->values()
                ->toArray(),
            'servidores_en_comision' => DB::table('viaticos')
                ->where('estado', 'en_comision')
                ->count()
        ];
    }

    /**
     * El tiempo de resolución era un 3.5 fijo, y los vencidos contaban los
     * tickets en pausa esperando al usuario (fase 4.1). Ahora salen de las
     * mismas cifras que el tablero de TIC: el mes en curso, en horas hábiles.
     */
    private function calcularKpisHelpdesk(): array
    {
        $mes = app(MetricasTickets::class)->delPeriodo(Ticket::query(), now()->startOfMonth(), now());

        return [
            // La atención a usuarios, sin las actividades que encarga el Jefe de TIC.
            'tickets_abiertos' => Ticket::deAtencion()->whereIn('estado', EstadoTicket::enCurso())->count(),
            'tickets_vencidos_sla' => Ticket::vencidos()->count(),
            'tiempo_promedio_resolucion' => $mes['horas_resolucion'] ?? 0,
            'satisfaccion_promedio' => $mes['satisfaccion'] ?? 0,
        ];
    }

    private function calcularKpisDispensario(): array
    {
        return [
            'citas_hoy' => DB::table('agendas_medicas')
                ->whereDate('fecha', now()->toDateString())
                ->count(),
            // Los dos se miden sobre los lotes, que es donde están ahora las
            // existencias y su caducidad. El crítico cuenta lo entregable: unas
            // unidades vencidas no evitan una rotura de stock, la disimulan.
            'medicamentos_stock_critico' => InventarioMedicina::bajoMinimo()
                ->count(),
            'medicamentos_por_caducar' => LoteMedicina::conStock()
                ->whereNotNull('fecha_caducidad')
                ->whereDate('fecha_caducidad', '<', now()->addDays(60))
                ->count()
        ];
    }

    private function cacheReporte(string $tipo, array $parametros, \Closure $callback): array
    {
        $hash = md5(json_encode($parametros));
        $key = "sgth:reporte:{$tipo}:{$hash}";

        // TTL 30 minutos (1800 segundos). Usamos tags para poder invalidar masivamente por los Observers
        return Cache::tags(['reporteria', "modulo_{$tipo}"])->remember($key, 1800, $callback);
    }

    public function generarReporteAdHoc(array $configuracion): array
    {
        $modulo = $configuracion['modulo'] ?? 'general';
        return $this->cacheReporte($modulo, $configuracion, function () use ($modulo) {
            return [
                'metadata' => [
                    'modulo' => $modulo,
                    'total_registros' => 100,
                    'generado_en' => now()->toDateTimeString()
                ],
                'datos' => [
                    ['id' => 1, 'dato' => 'Fila de ejemplo 1'],
                    ['id' => 2, 'dato' => 'Fila de ejemplo 2'],
                ]
            ];
        });
    }


    /**
     * El distributivo: quién ocupa cada puesto y con qué remuneración.
     *
     * Consultaba `servidores.nombres`, `servidores.apellidos` y `servidores.rmu`,
     * y ninguna de las tres existe: las de nombre son singulares y la
     * remuneración vive en el grupo ocupacional del puesto, no en la persona.
     * Reventaba con un error de Postgres, que es lo que tenía parada la tarea
     * de LOTAIP.
     *
     * Y traía `limit(10) // Simulado`. Un distributivo recortado a diez
     * servidores no es un distributivo: es la lista completa o no es nada.
     *
     * Desde el 2026-11-17 (docs/diseno-masa-salarial.md, D10) lee de la masa
     * salarial: un renglón por vínculo vigente hoy, con la remuneración del
     * vínculo y no la del grado del puesto —un ocasional, un obrero o una
     * autoridad electa cobran distinto del grado, y en desarrollo 7 de 11
     * vínculos lo hacían— y a partir de los contratos, no de
     * `servidores.puesto_id`, que es una copia. Así el distributivo y la masa
     * salarial no pueden decir cifras distintas.
     */
    public function generarDistributivoSueldos(array $filtros): array
    {
        return $this->cacheReporte('distributivo_sueldos', $filtros, function () {
            $masa = app(MasaSalarialService::class)->al(CarbonImmutable::today());

            $datos = collect($masa['detalle'])
                ->sortBy([['unidad', 'asc'], ['servidor', 'asc'], ['contrato_id', 'asc']])
                ->map(fn (array $vinculo) => [
                    'cedula'            => $vinculo['cedula'],
                    'servidor'          => $vinculo['servidor'],
                    'unidad'            => $vinculo['unidad'],
                    'denominacion'      => $vinculo['puesto'],
                    'grado'             => $vinculo['grado'],
                    'regimen'           => $vinculo['regimen_etiqueta'],
                    'tipo_nombramiento' => $vinculo['tipo_nombramiento_etiqueta'],
                    'rmu'               => $vinculo['remuneracion'],
                ])
                ->values()
                ->all();

            return [
                'metadata' => [
                    'reporte' => 'Distributivo de Sueldos',
                    'fecha'   => $masa['corte'],
                    'total_servidores' => count($datos),
                    // Que alguien no salga no puede ser silencioso: si son
                    // muchos, lo que falla es la carga de los vínculos.
                    'servidores_sin_vinculo'    => count($masa['por_completar']['servidores_sin_vinculo'] ?? []),
                    'vinculos_sin_remuneracion' => $masa['por_completar']['vinculos_sin_remuneracion'],
                ],
                'datos' => $datos,
            ];
        });
    }

    /**
     * Los tres reportes que salían del rol de pagos, que el SGTH ya no calcula
     * (2026-10-20): es informativo, y lo pagado, lo aportado al IESS y lo
     * retenido los tiene Financiero en su sistema. Se niegan diciendo por qué,
     * en vez de caer en el reporte ad hoc de ejemplo.
     */
    private const SIN_NOMINA = 'el SGTH no calcula la nómina: ';

    public function generarNominaConsolidada(array $filtros): array
    {
        throw new ReporteNoDisponibleException(
            'Nómina consolidada',
            self::SIN_NOMINA.'lo que se pagó a cada servidor está en el sistema de Financiero.'
        );
    }

    public function generarPlanillaIess(array $filtros): array
    {
        throw new ReporteNoDisponibleException(
            'Planilla IESS',
            self::SIN_NOMINA.'la planilla la presenta Financiero desde su sistema.'
        );
    }

    public function generarFormulario107(array $filtros): array
    {
        throw new ReporteNoDisponibleException(
            'Formulario 107 SRI',
            self::SIN_NOMINA.'los ingresos gravados y las retenciones los tiene Financiero.'
        );
    }

    /**
     * El PAC no es información de este sistema.
     *
     * El Plan Anual de Contratación es de compras públicas: no hay tabla de PAC
     * en esta base, ni debería haberla en talento humano. El reporte se declaró
     * aquí por error.
     */
    public function generarInformePac(array $filtros): array
    {
        throw new ReporteNoDisponibleException(
            'Avance PAC',
            'el Plan Anual de Contratación pertenece a compras públicas y no '
            . 'existe en este sistema; el reporte está declarado en el módulo '
            . 'equivocado.'
        );
    }

    /**
     * Los viáticos del periodo, con lo anticipado y lo calculado.
     *
     * Se excluyen los rechazados y los cancelados: no representan gasto, y
     * mezclarlos falsea cualquier suma que se haga sobre esta lista.
     */
    public function generarReporteViaticos(array $filtros): array
    {
        return $this->cacheReporte('reporte_viaticos', $filtros, function () use ($filtros) {
            $consulta = DB::table('viaticos')
                ->join('servidores', 'viaticos.servidor_id', '=', 'servidores.id')
                ->leftJoin('unidades_administrativas', 'servidores.unidad_administrativa_id', '=', 'unidades_administrativas.id')
                ->leftJoin('partidas_presupuestarias', 'viaticos.partida_presupuestaria_id', '=', 'partidas_presupuestarias.id')
                ->whereNull('viaticos.deleted_at')
                ->whereNotIn('viaticos.estado', ['rechazado', 'cancelado']);

            if (! empty($filtros['desde'])) {
                $consulta->whereDate('viaticos.datetime_salida', '>=', $filtros['desde']);
            }

            if (! empty($filtros['hasta'])) {
                $consulta->whereDate('viaticos.datetime_salida', '<=', $filtros['hasta']);
            }

            $datos = $consulta
                ->select(
                    'viaticos.codigo_viatico',
                    'servidores.cedula',
                    'servidores.nombre',
                    'servidores.apellido',
                    'unidades_administrativas.nombre as unidad',
                    'viaticos.zona',
                    'viaticos.estado',
                    'viaticos.datetime_salida',
                    'viaticos.datetime_llegada',
                    'viaticos.noches',
                    'viaticos.monto_calculado',
                    'viaticos.monto_anticipo',
                    'partidas_presupuestarias.codigo as partida_presupuestaria',
                )
                ->orderByDesc('viaticos.datetime_salida')
                ->get();

            return [
                'metadata' => [
                    'reporte' => 'Reporte Consolidado de Viáticos',
                    'desde'   => $filtros['desde'] ?? null,
                    'hasta'   => $filtros['hasta'] ?? null,
                    'total_viaticos'  => $datos->count(),
                    'suma_calculado'  => round((float) $datos->sum('monto_calculado'), 2),
                    'suma_anticipos'  => round((float) $datos->sum('monto_anticipo'), 2),
                ],
                'datos' => $datos->toArray(),
            ];
        });
    }

    /**
     * Accidentes de trabajo del periodo, con el reposo que causaron.
     *
     * Los días de reposo se suman aparte porque son la magnitud que mide la
     * gravedad de lo ocurrido: diez accidentes leves y uno que costó un mes no
     * se parecen, y contando accidentes solamente parecerían lo mismo.
     */
    public function generarReporteAccidentabilidad(array $filtros): array
    {
        return $this->cacheReporte('reporte_accidentabilidad', $filtros, function () use ($filtros) {
            $consulta = DB::table('accidentes_trabajo')
                ->join('servidores', 'accidentes_trabajo.servidor_id', '=', 'servidores.id')
                ->leftJoin('unidades_administrativas', 'servidores.unidad_administrativa_id', '=', 'unidades_administrativas.id')
                ->whereNull('accidentes_trabajo.deleted_at');

            if (! empty($filtros['desde'])) {
                $consulta->whereDate('accidentes_trabajo.fecha_accidente', '>=', $filtros['desde']);
            }

            if (! empty($filtros['hasta'])) {
                $consulta->whereDate('accidentes_trabajo.fecha_accidente', '<=', $filtros['hasta']);
            }

            $datos = $consulta
                ->select(
                    'accidentes_trabajo.fecha_accidente',
                    'servidores.cedula',
                    'servidores.nombre',
                    'servidores.apellido',
                    'unidades_administrativas.nombre as unidad',
                    'accidentes_trabajo.tipo_evento',
                    'accidentes_trabajo.gravedad',
                    'accidentes_trabajo.lugar_accidente',
                    'accidentes_trabajo.requirio_atencion_medica',
                    'accidentes_trabajo.dias_reposo_medico',
                    'accidentes_trabajo.estado',
                )
                ->orderByDesc('accidentes_trabajo.fecha_accidente')
                ->get();

            return [
                'metadata' => [
                    'reporte' => 'Indicadores SSO y Accidentabilidad',
                    'desde'   => $filtros['desde'] ?? null,
                    'hasta'   => $filtros['hasta'] ?? null,
                    'total_accidentes'  => $datos->count(),
                    'dias_reposo_total' => (int) $datos->sum('dias_reposo_medico'),
                    'con_atencion_medica' => $datos
                        ->where('requirio_atencion_medica', true)->count(),
                    'por_gravedad' => $datos->groupBy('gravedad')
                        ->map->count()->all(),
                ],
                'datos' => $datos->toArray(),
            ];
        });
    }
}
