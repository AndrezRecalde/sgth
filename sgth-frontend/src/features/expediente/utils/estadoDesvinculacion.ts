import type { SemanticTone } from '@/config/design.tokens'
import type {
  EstadoDesvinculacion, EstadoPasoDesvinculacion, PasoDesvinculacion,
} from '../services/desvinculacionService'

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

/**
 * El ejemplo del campo «Por qué no aplica», uno por paso. Era uno solo, «No
 * tenía bienes a su cargo», y salía también en la declaración patrimonial o en
 * el certificado, donde no encaja (prueba en el navegador, 2026-12-04).
 */
export const EJEMPLO_NO_APLICA: Record<PasoDesvinculacion, string> = {
  vacaciones: 'Ej. Gozó todos sus días antes de salir',
  indemnizacion: 'Ej. Su causal de salida no tiene compensación',
  bienes: 'Ej. No tenía bienes a su cargo',
  credencial: 'Ej. Nunca se le imprimió la credencial',
  usuario: 'Ej. Nunca tuvo usuario en el sistema',
  certificado: 'Ej. No lo pidió al salir',
  declaracion: 'Ej. Salió por fallecimiento',
  reingreso: 'Ej. No cobró indemnización',
}
