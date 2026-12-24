import { describe, expect, it } from 'vitest'
import type { EstadoTicket } from '../services/tipos'
import { etapasParaElSolicitante } from './seguimiento'

/** Un paso por minuto, como los deja el historial: cada uno sabe de qué estado viene. */
const historial = (...estados: EstadoTicket[]) => estados.map((estado_nuevo, n) => ({
  estado_anterior: estados[n - 1] ?? null, estado_nuevo, etiqueta: '', usuario: null, detalle: null,
  fecha: `2026-12-20T10:0${n}:00-05:00`,
}))
const etapas = (...estados: EstadoTicket[]) => etapasParaElSolicitante(historial(...estados)).map((h) => h.estado_nuevo)

describe('etapasParaElSolicitante', () => {
  it('junta los dos pasos del proveedor en una sola etapa', () => {
    expect(etapas('abierto', 'asignado', 'en_proceso', 'por_proveedor', 'con_proveedor', 'resuelto'))
      .toEqual(['abierto', 'asignado', 'en_proceso', 'por_proveedor', 'resuelto'])
  })

  it('no repite «En atención» al cambiar la categoría, y deja la fecha en que empezó', () => {
    const visto = etapasParaElSolicitante(historial('abierto', 'asignado', 'en_proceso', 'en_proceso', 'en_proceso', 'resuelto'))
    expect(visto.map((h) => h.estado_nuevo)).toEqual(['abierto', 'asignado', 'en_proceso', 'resuelto'])
    expect(visto[2].fecha).toBe('2026-12-20T10:02:00-05:00')
  })

  it.each<EstadoTicket>(['abierto', 'asignado', 'pendiente_usuario', 'por_proveedor'])(
    'tampoco repite «%s», que se anota otra vez si cambia la categoría, el plazo o el técnico',
    (estado) => expect(etapas(estado, estado, 'anulado')).toEqual([estado, 'anulado']),
  )

  it('vuelve a mostrar una etapa a la que el ticket regresó', () => {
    const idaYVuelta: EstadoTicket[] = ['abierto', 'asignado', 'en_proceso', 'pendiente_usuario', 'en_proceso', 'resuelto', 'asignado', 'en_proceso']
    expect(etapas(...idaYVuelta)).toEqual(idaYVuelta)
  })

  it('sin historial no hay etapas', () => {
    expect(etapas()).toEqual([])
  })
})
