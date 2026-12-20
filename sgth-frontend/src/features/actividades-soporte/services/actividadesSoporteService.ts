import api from '@/lib/axios'
import type { ApiResponse } from '@/types/api'

/** Lo que el sistema registró al hacer el trabajo (`ActividadesSoporteService::TIPOS`). */
/** `actividad`: lo que encargó el Jefe de TIC y se realizó (2026-12-14). */
/** `escalamiento` y `gestion_proveedor`: lo que escaló al proveedor y lo que gestionó como administrador del contrato (2026-12-20). */
export type TipoActividadSoporte =
  | 'ticket' | 'actividad' | 'mantenimiento' | 'entrega' | 'recepcion' | 'consumible' | 'baja' | 'constatacion'
  | 'escalamiento' | 'gestion_proveedor'

export type ActividadSoporte = {
  tipo: TipoActividadSoporte
  tipo_etiqueta: string
  /** `YYYY-MM-DD`. Sin hora: el informe va por días (2026-12-11). */
  fecha: string
  /** Folio del ticket (también con el proveedor) o del préstamo, código del equipo, número de la baja o nombre de la constatación. */
  referencia: string
  /** Del ticket, el equipo, el préstamo o la constatación, para enlazarlo. */
  id: number | null
  descripcion: string
  detalle: string
}

/**
 * La calidad de sus tickets en el rango, sobre los que él resolvió
 * (`MetricasTickets`, como el reporte de la mesa de ayuda). Null si no hay con
 * qué calcularlo: ningún ticket con plazo, ninguno resuelto o ninguna encuesta.
 */
export type IndicadoresCalidad = {
  resueltos: number
  /** Porcentaje resuelto dentro del plazo del SLA. */
  cumplimiento_sla: number | null
  /** Promedio en horas hábiles, sin la espera del usuario. */
  horas_resolucion: number | null
  /** Promedio de 1 a 5 de las encuestas respondidas en el rango. */
  satisfaccion: number | null
  encuestas: number
  reabiertos: number
}

/** `GET tic/actividades-soporte`. */
export type InformeActividadesSoporte = {
  tecnico: { id: number; nombre: string }
  desde: string
  hasta: string
  resumen: Record<TipoActividadSoporte, number>
  indicadores: IndicadoresCalidad
  actividades: ActividadSoporte[]
}

export type FiltrosActividadesSoporte = { desde: string; hasta: string; tecnico_id: number | null }
export type FormatoInforme = 'excel' | 'pdf'

const URL = '/tic/actividades-soporte'

/** Sin `tecnico_id` vacío: sin él, el backend devuelve las propias. */
const parametros = ({ tecnico_id, ...rango }: FiltrosActividadesSoporte) => (tecnico_id ? { ...rango, tecnico_id } : rango)

/** Las actividades de soporte técnico (`ActividadesSoporteController`, 2026-12-11). */
export const actividadesSoporteService = {
  obtener: (filtros: FiltrosActividadesSoporte) =>
    api.get<ApiResponse<InformeActividadesSoporte>>(URL, { params: parametros(filtros) }).then((r) => r.data.datos),

  archivo: (filtros: FiltrosActividadesSoporte, formato: FormatoInforme) =>
    api.get<Blob>(URL, { params: { ...parametros(filtros), formato }, responseType: 'blob' }).then((r) => r.data),

  /** De quién se elige el informe: solo con `ver-actividades-soporte-todos`. */
  tecnicos: () => api.get<ApiResponse<{ id: number; nombre: string }[]>>(`${URL}/tecnicos`).then((r) => r.data.datos),
}
