/**
 * Lo que el Historial de la ficha suma desde el 2026-12-19 (D15,
 * docs/diseno-mantenimientos-y-proveedor-tic.md §3A), a partir de
 * `ActividadDelEquipoService`.
 */
import type { EstadoTicket, TipoSoporte } from '@/features/helpdesk/services/tipos'
import type { EstadoPrestamo } from '@/features/prestamos-ti/services/tipos'

/** Un ticket ligado al equipo, también las actividades relevantes y los anulados. */
export type TicketDelEquipo = {
  id: number
  codigo_ticket: string
  fecha: string | null
  asunto: string
  estado: EstadoTicket
  estado_etiqueta: string
  tecnico: string | null
  /** Nulo hasta que se resuelve, y en los resueltos antes del 2026-12-19. */
  tipo_soporte: TipoSoporte | null
  tipo_soporte_etiqueta: string | null
  actividad_relevante: boolean
  /** Dejó un mantenimiento sin anular en la ficha del equipo. */
  dejo_mantenimiento: boolean
  /** El folio abre el ticket en la bandeja: quien atiende la mesa de ayuda y lo puede ver. */
  puede_abrir: boolean
}

/** Un préstamo en que el equipo salió o tiene fecha para salir. */
export type PrestamoDelEquipo = {
  id: number
  folio: string
  servidor: string | null
  estado: EstadoPrestamo
  estado_etiqueta: string
  /** El horario del equipo en el préstamo. */
  inicio: string | null
  fin: string | null
  condicion_devolucion: string | null
  novedad: string | null
}

export type ConstatacionDelEquipo = {
  id: number
  nombre: string
  fecha: string
  en_curso: boolean
  resultado: string
  resultado_etiqueta: string
}

export type ActividadDelEquipo = {
  tickets: TicketDelEquipo[]
  /** Los últimos 12 meses, sin lo anulado. */
  resumen: { tickets: number; mantenimientos: number }
  /** Null si quien consulta no ve los préstamos, o si el equipo no se presta ni se prestó nunca. */
  prestamos: PrestamoDelEquipo[] | null
  constatacion: {
    /** La última en que se encontró. */
    encontrado: ConstatacionDelEquipo | null
    /** Una posterior que lo dio por no encontrado. */
    no_encontrado_despues: ConstatacionDelEquipo | null
  }
}
