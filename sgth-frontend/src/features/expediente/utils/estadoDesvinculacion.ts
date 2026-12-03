import type { SemanticTone } from '@/config/design.tokens'
import type { EstadoDesvinculacion, EstadoPasoDesvinculacion } from '../services/desvinculacionService'

/*
| El estado de una desvinculación y el de cada paso, con su tono (regla 06:
| el tono sale de un mapa del módulo, a tono semántico). Eran dos mapas
| locales sin tipar, uno en el panel y otro en el detalle.
*/

export const ETIQUETA_DESVINCULACION: Record<EstadoDesvinculacion, string> = {
  abierta: 'Abierta',
  cerrada: 'Completa',
  cancelada: 'Cancelada',
}

/**
 * Una desvinculación se cancela cuando se anula la cesación que la abrió:
 * terminó porque se anuló, y eso es `danger` en la regla 06 («cancelado»).
 * Iba en `neutral`, como un borrador.
 */
export const TONO_DESVINCULACION: Record<EstadoDesvinculacion, SemanticTone> = {
  abierta: 'warning',
  cerrada: 'success',
  cancelada: 'danger',
}

export const ETIQUETA_PASO: Record<EstadoPasoDesvinculacion, string> = {
  hecho: 'Hecho',
  no_aplica: 'No aplica',
  pendiente: 'Pendiente',
}

export const TONO_PASO: Record<EstadoPasoDesvinculacion, SemanticTone> = {
  hecho: 'success',
  no_aplica: 'neutral',
  pendiente: 'warning',
}
