import { ETAPA_PARA_EL_SOLICITANTE } from '../constants/estados'
import type { Ticket } from '../services/tipos'

type Paso = NonNullable<Ticket['historial']>[number]

const etapa = (p: Paso) => ETAPA_PARA_EL_SOLICITANTE[p.estado_nuevo]

/**
 * El «Seguimiento» del Portal: una etapa por cada vez que cambia lo que lee el
 * servidor, con la fecha en que empezó. El historial anota también lo que no
 * mueve el ticket —otra categoría, el plazo vencido, otro técnico—, y sin su
 * detalle se leía «En atención» repetido. Lo mismo con el proveedor, que para
 * el servidor es una sola etapa (§4.5). TIC ve el historial completo.
 */
export function etapasParaElSolicitante(historial: Paso[]): Paso[] {
  return historial.filter((h, n) => n === 0 || etapa(h) !== etapa(historial[n - 1]))
}
