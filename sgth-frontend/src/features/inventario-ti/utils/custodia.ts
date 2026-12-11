import type { BienInformatico } from '../services/tipos'

/**
 * Por qué el equipo no se entrega en custodia, o null si se puede. Uno de
 * baja, extraviado o del grupo de préstamo no se entrega: se dice el motivo en
 * vez de ofrecer un botón que el backend rechazaría.
 */
export function motivoNoEntregable(bien: Pick<BienInformatico, 'estado_operativo' | 'estado_etiqueta' | 'prestable'>): string | null {
  if (bien.estado_operativo === 'dado_de_baja' || bien.estado_operativo === 'extraviado') {
    return `El equipo está ${bien.estado_etiqueta.toLowerCase()}: no se entrega.`
  }
  return bien.prestable ? 'Es un equipo de préstamo: se presta, no se entrega en custodia.' : null
}
