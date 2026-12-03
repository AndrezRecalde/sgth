import type { SemanticTone } from '@/config/design.tokens'
import type { EstadoSolicitudAccion } from '../services/misSolicitudesService'

/**
 * El tono de una solicitud de acción de personal (renuncia, licencia sin
 * remuneración, jubilación), en un solo sitio para el Portal y para la bandeja
 * de Talento Humano. Estaba copiado igual en los dos: el día que uno cambiara,
 * el mismo estado saldría de dos colores (regla 06; revisión de diseño de
 * Acciones de Personal, 2026-12-02).
 */
export const TONO_SOLICITUD_ACCION: Record<EstadoSolicitudAccion, SemanticTone> = {
  pendiente: 'warning',
  atendida: 'success',
  rechazada: 'danger',
  retirada: 'neutral',
}
