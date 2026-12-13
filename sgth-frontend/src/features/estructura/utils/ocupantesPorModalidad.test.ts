import { describe, expect, it } from 'vitest'
import {
  ocupantesPorModalidad, ordenarOcupantes, plazaDelOcupante, resumenDeOcupantes, type OcupanteDelPuesto,
} from './ocupantesPorModalidad'

let siguiente = 1

function ocupante(tipo_nombramiento: string | undefined, cambios: Partial<OcupanteDelPuesto> = {}): OcupanteDelPuesto {
  const id = siguiente++
  return {
    id, nombre: `Servidor ${id}`, cedula: '0800000000', tipo_nombramiento, modalidad: null,
    ocupa_plaza: false, es_reemplazo: false, ...cambios,
  }
}

describe('los ocupantes de un puesto, por modalidad', () => {
  it('cuenta en singular y en plural', () => {
    const ocupantes = [
      ocupante('nombramiento_permanente'), ocupante('nombramiento_permanente'), ocupante('servicios_profesionales'),
    ]

    expect(resumenDeOcupantes(ocupantes)).toBe('2 permanentes · 1 profesional')
  })

  it('cuenta aparte, con su modalidad, el reemplazo de un ausente', () => {
    const ocupantes = [
      ocupante('servicios_ocasionales', { es_reemplazo: true }),
      ocupante('nombramiento_permanente'),
      ocupante('servicios_ocasionales'),
      ocupante('nombramiento_permanente'),
    ]

    expect(resumenDeOcupantes(ocupantes)).toBe('2 permanentes · 1 ocasional · 1 ocasional en reemplazo')
  })

  it('pone primero las modalidades que llenan una plaza, sin importar el orden del API', () => {
    const ocupantes = [
      ocupante('servicios_profesionales'), ocupante('codigo_trabajo'), ocupante('nombramiento_provisional'),
      ocupante('libre_nombramiento_remocion'), ocupante('eleccion_popular'), ocupante('nombramiento_permanente'),
    ]

    expect(ocupantesPorModalidad(ocupantes).map((g) => g.texto)).toEqual([
      '1 permanente', '1 provisional', '1 de libre nombramiento', '1 de elección popular',
      '1 de Código del Trabajo', '1 profesional',
    ])
  })

  it('las que no tienen plural no lo inventan', () => {
    expect(resumenDeOcupantes([ocupante('codigo_trabajo'), ocupante('codigo_trabajo')])).toBe('2 de Código del Trabajo')
  })

  it('una modalidad desconocida se nombra con su etiqueta, y la falta de modalidad se dice', () => {
    const ocupantes = [
      ocupante('pasantia_nueva', { modalidad: 'Pasantía nueva' }),
      ocupante(undefined),
    ]

    expect(resumenDeOcupantes(ocupantes)).toBe('1 Pasantía nueva · 1 sin modalidad')
  })

  it('sin ocupantes no hay grupos', () => {
    expect(ocupantesPorModalidad([])).toEqual([])
  })
})

describe('la lista de «Ver ocupantes»', () => {
  it('sigue el orden de los grupos y, dentro de cada uno, el apellido', () => {
    const ocupantes = [
      ocupante('servicios_profesionales', { nombre: 'Andrade Luis' }),
      ocupante('nombramiento_permanente', { nombre: 'Quiñónez Rosa' }),
      ocupante('nombramiento_permanente', { nombre: 'Cortez Ana', es_reemplazo: true }),
      ocupante('nombramiento_permanente', { nombre: 'Ángulo Pedro' }),
    ]

    expect(ordenarOcupantes(ocupantes).map((o) => o.nombre)).toEqual([
      'Ángulo Pedro', 'Quiñónez Rosa', 'Cortez Ana', 'Andrade Luis',
    ])
  })

  it('dice si cada uno llena una plaza, y el reemplazo no la llena', () => {
    expect(plazaDelOcupante(ocupante('nombramiento_permanente', { ocupa_plaza: true }))).toBe('Ocupa una plaza')
    expect(plazaDelOcupante(ocupante('servicios_profesionales'))).toBe('No ocupa plaza')
    expect(plazaDelOcupante(ocupante('servicios_ocasionales', { es_reemplazo: true }))).toBe('En reemplazo')
  })
})
