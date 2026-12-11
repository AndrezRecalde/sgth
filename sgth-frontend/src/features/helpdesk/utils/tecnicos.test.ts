import { describe, expect, it } from 'vitest'
import type { CatalogosHelpdesk } from '../services/tipos'
import { tecnicosPorSubunidad } from './tecnicos'

const catalogos = (tecnicos: CatalogosHelpdesk['tecnicos']): CatalogosHelpdesk => ({
  categorias: [], problemas: [], prioridades: [],
  subunidades: [{ id: 1, nombre: 'Soporte Técnico' }, { id: 2, nombre: 'Infraestructura y Redes' }],
  tecnicos,
})

describe('tecnicosPorSubunidad', () => {
  const tecnicos = [
    { id: 10, nombre: 'Ana Sin Área', unidad_tic_id: null, nivel: null },
    { id: 11, nombre: 'Beto Soporte', unidad_tic_id: 1, nivel: 1 },
    { id: 12, nombre: 'Caro Redes', unidad_tic_id: 2, nivel: 2 },
  ]

  it('pone primero el área del ticket y al final a los sin subunidad', () => {
    expect(tecnicosPorSubunidad(catalogos(tecnicos), 1).map((g) => g.group))
      .toEqual(['Soporte Técnico', 'Infraestructura y Redes', 'Sin subunidad asignada'])
  })

  it('sin área del ticket, las subunidades en orden alfabético y los sin subunidad al final', () => {
    expect(tecnicosPorSubunidad(catalogos(tecnicos)).map((g) => g.group))
      .toEqual(['Infraestructura y Redes', 'Soporte Técnico', 'Sin subunidad asignada'])
  })

  it('dice lo que cada técnico tiene en curso cuando el catálogo lo trae', () => {
    const grupos = tecnicosPorSubunidad(catalogos([{ id: 11, nombre: 'Beto Soporte', unidad_tic_id: 1, nivel: 1, en_curso: 3 }]))
    expect(grupos[0].items[0].label).toBe('Beto Soporte · nivel 1 · 3 en curso')
  })

  it('sin la carga (el Portal), solo el nombre y el nivel', () => {
    expect(tecnicosPorSubunidad(catalogos(tecnicos), 1)[0].items[0].label).toBe('Beto Soporte · nivel 1')
  })
})
