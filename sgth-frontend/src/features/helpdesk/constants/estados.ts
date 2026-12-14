import type { SemanticTone } from '@/config/design.tokens'
import type { EstadoSla, EstadoTicket, MedioPedidoActividad, PrioridadTicket, TipoTicket } from '../services/tipos'

/**
 * El tono de cada estado (regla 06): lo que está en manos de TIC informa, lo
 * que espera al usuario advierte, lo resuelto está bien y lo cerrado queda
 * neutro.
 */
export const TONO_ESTADO_TICKET: Record<EstadoTicket, SemanticTone> = {
  abierto:           'info',
  asignado:          'info',
  en_proceso:        'info',
  pendiente_usuario: 'warning',
  resuelto:          'success',
  cerrado:           'neutral',
  anulado:           'neutral',
}

/** Cómo se lee el estado en el Portal, desde quien abrió el ticket. */
export const ESTADO_PARA_EL_SOLICITANTE: Record<EstadoTicket, string> = {
  abierto:           'Recibido',
  asignado:          'Asignado',
  en_proceso:        'En atención',
  pendiente_usuario: 'Esperando su respuesta',
  resuelto:          'Resuelto: confírmelo',
  cerrado:           'Cerrado',
  anulado:           'Anulado',
}

/**
 * Los pasos del «Seguimiento» del Portal. Como el estado de hoy, salvo
 * «resuelto»: el paso pasado no le pide nada («Resuelto: confírmelo» quedaba
 * escrito en un ticket ya cerrado).
 */
export const ETAPA_PARA_EL_SOLICITANTE: Record<EstadoTicket, string> = {
  ...ESTADO_PARA_EL_SOLICITANTE,
  resuelto: 'Resuelto',
}

export const ETIQUETA_PRIORIDAD: Record<PrioridadTicket, string> = {
  urgente: 'Urgente', alta: 'Alta', media: 'Media', baja: 'Baja',
}

/** El tipo de ticket: lo pone el problema frecuente, nunca el servidor. */
export const TIPOS_TICKET: { value: TipoTicket; label: string; descripcion: string }[] = [
  { value: 'incidente', label: 'Incidente', descripcion: 'Algo dejó de funcionar' },
  { value: 'solicitud', label: 'Solicitud', descripcion: 'Se pide algo nuevo: una instalación, un acceso' },
]

export const ETIQUETA_TIPO_TICKET: Record<TipoTicket, string> = { incidente: 'Incidente', solicitud: 'Solicitud' }

/** Cómo pidió el Jefe de TIC una actividad relevante (`MedioPedidoActividad`). */
export const MEDIOS_PEDIDO: { value: MedioPedidoActividad; label: string }[] = [
  { value: 'verbal', label: 'De palabra' },
  { value: 'correo', label: 'Por correo' },
  { value: 'memorando', label: 'Por memorando' },
]

/** Lo que identifica el pedido escrito; uno de palabra no lleva referencia. */
export const REFERENCIA_PEDIDO: Record<MedioPedidoActividad, { etiqueta: string; ejemplo: string } | null> = {
  verbal: null,
  correo: { etiqueta: 'Asunto del correo', ejemplo: 'Opcional. Ej.: Respaldo antes de la migración' },
  memorando: { etiqueta: 'Número del memorando', ejemplo: 'Opcional. Ej.: GADPE-TIC-2026-0145-M' },
}

/** De la más a la menos urgente, como se leen las tablas del SLA. */
export const PRIORIDADES: PrioridadTicket[] = ['urgente', 'alta', 'media', 'baja']

export const TONO_PRIORIDAD: Record<PrioridadTicket, SemanticTone> = {
  baja: 'neutral', media: 'info', alta: 'warning', urgente: 'danger',
}

export const SLA_LABELS: Record<EstadoSla, { etiqueta: string; tono: SemanticTone }> = {
  en_plazo:   { etiqueta: 'En plazo', tono: 'success' },
  por_vencer: { etiqueta: 'Por vencer', tono: 'warning' },
  vencido:    { etiqueta: 'Vencido', tono: 'danger' },
  pausado:    { etiqueta: 'En pausa', tono: 'neutral' },
  cumplido:   { etiqueta: 'Cumplido', tono: 'success' },
  incumplido: { etiqueta: 'Fuera de plazo', tono: 'danger' },
}

/** Los estados que el solicitante filtra en «Mis tickets». */
export const FILTROS_MIS_TICKETS: { value: 'en_curso' | 'resueltos' | 'cerrados'; label: string }[] = [
  { value: 'en_curso', label: 'En curso' },
  { value: 'resueltos', label: 'Por confirmar' },
  { value: 'cerrados', label: 'Cerrados' },
]

/** Los archivos que acepta la conversación (`config/helpdesk.php`). */
export const ADJUNTOS_TICKET = {
  mimes: [
    'image/jpeg', 'image/png', 'image/webp', 'application/pdf', 'text/plain',
    'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
  ],
  maxMb: 10,
  formatos: 'Imagen, PDF, texto, Word o Excel — máx. 10 MB',
}
