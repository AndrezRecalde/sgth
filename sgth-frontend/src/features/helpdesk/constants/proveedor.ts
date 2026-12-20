import type { SemanticTone } from '@/config/design.tokens'
import type { VeredictoProveedor } from '../services/tiposProveedor'

/**
 * Lo que dijo el proveedor (§4.6), con lo que pasa con el ticket. Atendido o
 * reemplazado lo dejan resuelto, con un correctivo del proveedor en la ficha
 * del equipo; los otros dos lo devuelven al técnico de TIC.
 */
export const VEREDICTOS: { value: VeredictoProveedor; label: string; description: string; resuelve: boolean }[] = [
  { value: 'atendido', label: 'Atendido', description: 'Lo reparó: el ticket queda resuelto y el mantenimiento, en la ficha del equipo.', resuelve: true },
  { value: 'reemplazado', label: 'Reemplazado', description: 'Cambió el equipo o una parte: igual que atendido. Si cambió la serie, corríjala en la ficha.', resuelve: true },
  { value: 'no_cubierto', label: 'No cubierto', description: 'No entra en el contrato: vuelve al técnico de TIC, que decide qué sigue.', resuelve: false },
  { value: 'sin_arreglo', label: 'Sin arreglo', description: 'No tiene arreglo: vuelve al técnico, que lo resuelve y propone la baja si corresponde.', resuelve: false },
]

export const resuelveElTicket = (v: VeredictoProveedor | null) => VEREDICTOS.some((o) => o.value === v && o.resuelve)

export const TONO_VEREDICTO: Record<VeredictoProveedor, SemanticTone> = {
  atendido: 'success', reemplazado: 'success', no_cubierto: 'warning', sin_arreglo: 'danger',
}

/** Cómo queda el equipo con el mantenimiento del proveedor, como al resolver. */
export const ESTADOS_EQUIPO_TRAS_PROVEEDOR = [
  { value: 'en_uso', label: 'En uso' },
  { value: 'disponible', label: 'Disponible' },
  { value: 'en_mantenimiento', label: 'Sigue en mantenimiento' },
  { value: 'en_garantia', label: 'En garantía' },
]

/** El informe técnico del proveedor (`EscalamientoProveedorController::veredicto`). */
export const INFORME_PROVEEDOR = { mimes: ['application/pdf'], maxMb: 20, formatos: 'PDF — máx. 20 MB' }
