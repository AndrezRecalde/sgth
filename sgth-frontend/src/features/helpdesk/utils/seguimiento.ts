import { conElProveedor } from '../constants/estados'
import type { Ticket } from '../services/tipos'

type Paso = NonNullable<Ticket['historial']>[number]

/**
 * El «Seguimiento» del Portal. Para el servidor, el proveedor es una sola
 * etapa (§4.5): que el administrador del contrato lo reciba no le cambia
 * nada, así que el segundo paso del proveedor no se repite.
 */
export function etapasParaElSolicitante(historial: Paso[]): Paso[] {
  return historial.filter((h, n) => !(n > 0 && conElProveedor(h.estado_nuevo) && conElProveedor(historial[n - 1].estado_nuevo)))
}
