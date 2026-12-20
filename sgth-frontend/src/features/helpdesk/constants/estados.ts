import type { SemanticTone } from '@/config/design.tokens'
import type { EstadoSla, EstadoTicket, PrioridadTicket } from '../services/tipos'

/**
 * El tono de cada estado (regla 06): lo que está en manos de TIC informa, lo
 * que espera al usuario —o al administrador del contrato— advierte, lo
 * resuelto está bien y lo cerrado queda neutro.
 */
export const TONO_ESTADO_TICKET: Record<EstadoTicket, SemanticTone> = {
  abierto:           'info',
  asignado:          'info',
  en_proceso:        'info',
  pendiente_usuario: 'warning',
  por_proveedor:     'warning',
  con_proveedor:     'info',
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
  // Una sola etapa y sin nombres (§4.5): para el servidor, lo atiende el proveedor.
  por_proveedor:     'Con el proveedor',
  con_proveedor:     'Con el proveedor',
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

/**
 * En la columna Estado de la bandeja, los dos del proveedor en corto: «Por
 * recibir del administrador» no cabe. El contrato va debajo.
 */
export const ESTADO_EN_LA_BANDEJA: Partial<Record<EstadoTicket, string>> = {
  por_proveedor: 'Por recibir',
  con_proveedor: 'Con el proveedor',
}

/** Los que siguen en la cola de alguien (`EstadoTicket::enCurso`). */
export const ESTADOS_EN_CURSO: EstadoTicket[] = ['abierto', 'asignado', 'en_proceso', 'pendiente_usuario', 'por_proveedor', 'con_proveedor']

/** Con el proveedor: de ahí sale con el administrador del contrato, o anulado. */
export const conElProveedor = (estado: EstadoTicket) => estado === 'por_proveedor' || estado === 'con_proveedor'

export const ETIQUETA_PRIORIDAD: Record<PrioridadTicket, string> = {
  urgente: 'Urgente', alta: 'Alta', media: 'Media', baja: 'Baja',
}

/**
 * El nivel es del ticket, no del técnico: nace en 1 y sube al escalarlo o al
 * vencer su plazo (D6, el proveedor como nivel 3).
 */
export const ETIQUETA_NIVEL_TICKET: Record<number, string> = { 1: 'Mesa de ayuda', 2: 'Especialista', 3: 'Proveedor' }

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
