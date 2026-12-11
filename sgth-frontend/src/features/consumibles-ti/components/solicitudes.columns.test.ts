import { describe, expect, it } from 'vitest'
import type { SolicitudBodega } from '../services/solicitudesService'
import { resumenItems } from './solicitudes.columns'

const item = (descripcion: string, solicitada: number, despachada: number | null) => ({
  id: 1, consumible_id: 1, codigo_bodega: null, descripcion, guarda_tic: false,
  cantidad_solicitada: solicitada, cantidad_despachada: despachada,
})
const solicitud = (items: SolicitudBodega['items']): Pick<SolicitudBodega, 'items'> => ({ items })

describe('resumenItems', () => {
  it('antes del despacho, lo pedido', () => {
    expect(resumenItems(solicitud([item('Teclado', 2, null)]))).toBe('2 × Teclado')
  })

  it('despachado en parte, cuánto salió de lo pedido', () => {
    expect(resumenItems(solicitud([item('Teclado', 2, 1), item('Mouse', 1, 1)]))).toBe('1 de 2 × Teclado; 1 × Mouse')
  })
})
