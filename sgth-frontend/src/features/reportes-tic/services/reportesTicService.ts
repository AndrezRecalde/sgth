import api from '@/lib/axios'
import type { ApiResponse } from '@/types/api'
import type { ContratoDisponible, ReporteContratos } from './tiposReporteContratos'

export type NombreReporteTic = 'inventario' | 'obsolescencia' | 'tickets' | 'satisfaccion' | 'consumos' | 'saldo-consumibles' | 'contratos'
export type FormatoArchivo = 'excel' | 'pdf'
export type ParametrosReporte = Record<string, string | number | null | undefined>

export type EquipoInventario = {
  id: number
  codigo_institucional: string
  tipo: string
  marca: string | null
  modelo: string | null
  numero_serie: string | null
  estado: string
  condicion: string | null
  custodio: string | null
  usuario: string | null
  unidad_id: number | null
  unidad: string | null
  ubicacion: string | null
  fecha_compra: string | null
}

/** `ReporteInventarioService`: los equipos en servicio por unidad o ubicación. */
export type ReporteInventario = {
  agrupado_por: 'unidad' | 'ubicacion'
  total: number
  grupos: { nombre: string; total: number; equipos: EquipoInventario[] }[]
}

/** `ReporteObsolescenciaService`. */
export type ReporteObsolescencia = {
  corte: string
  resumen: { tipo: string; anios_vida_util: number | null; en_servicio: number; cumplida: number; proxima: number; sin_fecha: number }[]
  equipos: {
    id: number
    codigo_institucional: string
    tipo: string | null
    marca: string | null
    modelo: string | null
    fecha_compra: string | null
    anios: number | null
    fin_vida_util: string
    situacion: 'cumplida' | 'proxima'
    estado: string
    condicion: string | null
    correctivos: number
    custodio: string | null
    unidad: string | null
  }[]
  totales: { en_servicio: number; cumplida: number; proxima: number; sin_fecha: number }
}

/**
 * Las cifras de un grupo de tickets en el rango (`MetricasTickets`, los
 * reabiertos y los indicadores del 2026-12-11). La eficiencia del desempeño es
 * `cumplimiento_sla`.
 */
export type CifrasTickets = {
  abiertos: number
  resueltos: number
  cumplimiento_sla: number | null
  /** Las dos partes de `cumplimiento_sla`. */
  en_plazo: number
  con_plazo: number
  horas_resolucion: number | null
  /** Horas hábiles desde que se abrió hasta que tuvo técnico (2026-11-06). */
  horas_asignacion: number | null
  satisfaccion: number | null
  encuestas: number
  /** Encuestas con nota 4 o 5. */
  satisfechos: number
  reabiertos: number
  /** Los recibidos sin los anulados, y de ellos los resueltos al cierre del rango. */
  recibidos_validos: number
  resueltos_al_cierre: number
  /** En porcentaje; `null` si no hubo casos con qué calcularlo. */
  eficacia: number | null
  efectividad: number | null
  satisfaccion_alta: number | null
}

export type ClaveIndicador = 'eficacia' | 'eficiencia' | 'efectividad' | 'satisfaccion' | 'satisfaccion_alta'

/** Un indicador del período con su fórmula, su cuenta y su meta. */
export type IndicadorTickets = {
  clave: ClaveIndicador
  nombre: string
  formula: string
  /** `null` en la satisfacción, que es un promedio. */
  numerador: number | null
  denominador: number
  valor: number | null
  unidad: '%' | '/ 5'
  meta: number | null
  /** `null` si no hubo datos. */
  cumple: boolean | null
}

/** `ReporteTicketsService`. */
export type ReporteTickets = {
  desde: string
  hasta: string
  /** Las metas de `config/helpdesk.php`: en porcentaje, salvo la satisfacción (de 1 a 5). */
  metas: Record<ClaveIndicador, number>
  totales: CifrasTickets
  indicadores: IndicadorTickets[]
  /** Las subáreas de TIC que atienden, aunque no hayan tenido casos, y al final «Sin subárea» si hubo. */
  por_area: (CifrasTickets & { area: string })[]
  /** Por técnico asignado (`tecnico_id`), no por quien lo resolvió. */
  por_tecnico: (CifrasTickets & { tecnico: string; en_curso: number })[]
  por_categoria: (CifrasTickets & { categoria: string })[]
  /**
   * Qué hizo TIC (2026-12-19): todos los tipos, aunque tengan cero, y al final
   * «Sin clasificar» si hubo resueltos antes de existir el tipo.
   */
  por_tipo_soporte: (CifrasTickets & { tipo_soporte: string })[]
  /** Los problemas frecuentes usados o activos, y al final «Otro problema (formulario libre)». */
  por_problema: (CifrasTickets & { problema: string })[]
}

/** `ReporteSatisfaccionService`. */
export type ReporteSatisfaccion = {
  desde: string
  hasta: string
  encuestas: number
  promedio: number | null
  /** De 5 a 1 estrellas. */
  distribucion: Record<'1' | '2' | '3' | '4' | '5', number>
  por_tecnico: { tecnico: string; encuestas: number; promedio: number | null }[]
  por_categoria: { categoria: string; encuestas: number; promedio: number | null }[]
  comentarios: { id: number; ticket_id: number; folio: string | null; fecha: string; calificacion: number; tecnico: string | null; categoria: string | null; comentario: string }[]
}

export type AgrupacionConsumos = 'impresora' | 'area' | 'consumible'

/** `ReporteConsumosService` (5.4d): las entregas del período, agrupadas. */
export type ReporteConsumos = {
  desde: string
  hasta: string
  agrupado_por: AgrupacionConsumos
  cantidad: number
  entregas: number
  /** Cada grupo con el desglose por consumible (o por área, si se agrupa por consumible). */
  grupos: { nombre: string; cantidad: number; entregas: number; desglose: { nombre: string; cantidad: number }[] }[]
  filas: {
    id: number
    fecha: string
    consumible: string | null
    codigo_bodega: string | null
    tipo: string | null
    guarda_tic: boolean
    cantidad: number
    equipo: string | null
    equipo_modelo: string
    unidad: string | null
    retira: string | null
    ticket: string | null
  }[]
}

/** `ReporteSaldoConsumiblesService` (5.4d): lo que guarda TIC al cierre de una fecha. */
export type ReporteSaldoConsumibles = {
  fecha: string
  consumibles: number
  unidades: number
  bajo_minimo: number
  filas: {
    id: number
    codigo_bodega: string | null
    descripcion: string
    tipo: string
    presentacion: string
    activo: boolean
    saldo: number
    stock_minimo: number
    bajo_minimo: boolean
    ultimo_movimiento: string | null
  }[]
}

export type ReportesTic = {
  inventario: ReporteInventario
  obsolescencia: ReporteObsolescencia
  tickets: ReporteTickets
  satisfaccion: ReporteSatisfaccion
  consumos: ReporteConsumos
  'saldo-consumibles': ReporteSaldoConsumibles
  contratos: ReporteContratos
}

const URL = '/tic/reportes'

/** Sin los vacíos: el backend valida lo que llega. */
const limpios = (p: ParametrosReporte) => Object.fromEntries(Object.entries(p).filter(([, v]) => v !== null && v !== undefined && v !== ''))

/** Los reportes de Tecnologías (`ReporteTicController`, fase 4.2). */
export const reportesTicService = {
  obtener: <R extends NombreReporteTic>(reporte: R, parametros: ParametrosReporte) =>
    api.get<ApiResponse<ReportesTic[R]>>(`${URL}/${reporte}`, { params: limpios(parametros) }).then((r) => r.data.datos),

  archivo: (reporte: NombreReporteTic, parametros: ParametrosReporte, formato: FormatoArchivo) =>
    api.get<Blob>(`${URL}/${reporte}`, { params: { ...limpios(parametros), formato }, responseType: 'blob' }).then((r) => r.data),

  /** Los contratos del reporte por contrato que el usuario puede elegir (D18). */
  contratosDisponibles: () =>
    api.get<ApiResponse<ContratoDisponible[]>>(`${URL}/contratos/disponibles`).then((r) => r.data.datos),
}
