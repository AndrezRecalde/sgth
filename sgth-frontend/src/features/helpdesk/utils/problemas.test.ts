import { describe, expect, it } from 'vitest'
import type { CatalogosHelpdesk, ProblemaOfrecido } from '../services/tipos'
import { ordenarProblemas } from './problemas'

const problema = (id: number, categoria_id: number): ProblemaOfrecido => ({
  id, nombre: `Problema ${id}`, descripcion: '', categoria_id, categoria: null, unidad_tic: null, prioridad: 'media', tipo_ticket: 'incidente',
})

const catalogos: CatalogosHelpdesk = {
  categorias: [
    { id: 1, nombre: 'Red e internet', es_hardware: false, descripcion: null, unidad_tic_id: null },
    { id: 2, nombre: 'Hardware', es_hardware: true, descripcion: null, unidad_tic_id: null },
  ],
  problemas: [problema(10, 1), problema(11, 2), problema(12, 1), problema(13, 2)],
  prioridades: [], subunidades: [], tecnicos: [],
}

describe('ordenarProblemas', () => {
  it('sin equipo, en el orden de TIC', () => {
    expect(ordenarProblemas(catalogos, false).map((p) => p.id)).toEqual([10, 11, 12, 13])
  })

  it('desde un equipo, los de hardware primero y cada grupo en el orden de TIC', () => {
    expect(ordenarProblemas(catalogos, true).map((p) => p.id)).toEqual([11, 13, 10, 12])
  })

  it('sin catálogo todavía, ninguno', () => {
    expect(ordenarProblemas(undefined, true)).toEqual([])
  })
})
