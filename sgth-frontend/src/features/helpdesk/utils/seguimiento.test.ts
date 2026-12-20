import { describe, expect, it } from 'vitest'
import type { EstadoTicket } from '../services/tipos'
import { etapasParaElSolicitante } from './seguimiento'

const paso = (estado_nuevo: EstadoTicket) => ({ estado_anterior: null, estado_nuevo, etiqueta: '', usuario: null, detalle: null, fecha: '2026-12-20T10:00:00-05:00' })

describe('etapasParaElSolicitante', () => {
  it('junta los dos pasos del proveedor en una sola etapa', () => {
    const historial = ['abierto', 'asignado', 'en_proceso', 'por_proveedor', 'con_proveedor', 'resuelto'].map((e) => paso(e as EstadoTicket))
    expect(etapasParaElSolicitante(historial).map((h) => h.estado_nuevo))
      .toEqual(['abierto', 'asignado', 'en_proceso', 'por_proveedor', 'resuelto'])
  })

  it('deja lo demás como está, también dos veces asignado', () => {
    const historial = ['abierto', 'asignado', 'asignado', 'por_proveedor', 'asignado'].map((e) => paso(e as EstadoTicket))
    expect(etapasParaElSolicitante(historial)).toHaveLength(5)
  })
})
