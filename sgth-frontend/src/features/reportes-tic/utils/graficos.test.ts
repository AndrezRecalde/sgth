import { describe, expect, it } from 'vitest'
import type { CifrasTickets } from '../services/reportesTicService'
import { areasConCasos, cargaPorTecnico, paretoProblemas, partesUsadas, partirEnLineas, posicionEnBarra } from './graficos'

/*
| Los datos de los gráficos del reporte de la mesa de ayuda (2026-12-12): los
| mismos que dibuja el PDF.
*/

const cifras = (c: Partial<CifrasTickets>): CifrasTickets => ({
  abiertos: 0, resueltos: 0, cumplimiento_sla: null, en_plazo: 0, con_plazo: 0, horas_resolucion: null, horas_asignacion: null,
  satisfaccion: null, encuestas: 0, satisfechos: 0, reabiertos: 0, recibidos_validos: 0, resueltos_al_cierre: 0,
  eficacia: null, efectividad: null, satisfaccion_alta: null, ...c,
})

describe('cargaPorTecnico', () => {
  it('separa dentro, fuera y sin plazo, suma lo que tiene en curso hoy y ordena de mayor a menor', () => {
    const carga = cargaPorTecnico([
      { ...cifras({ resueltos: 3, en_plazo: 2, con_plazo: 3 }), tecnico: 'Ana', en_curso: 0 },
      { ...cifras({ resueltos: 4, en_plazo: 1, con_plazo: 2 }), tecnico: 'Bruno', en_curso: 1 },
      { ...cifras({}), tecnico: 'Carla', en_curso: 0 },
    ])

    expect(carga).toEqual([
      { tecnico: 'Bruno', dentro: 1, fuera: 1, sinPlazo: 2, enCurso: 1, total: 5 },
      { tecnico: 'Ana', dentro: 2, fuera: 1, sinPlazo: 0, enCurso: 0, total: 3 },
    ])
    expect(partesUsadas(carga).map((p) => p.etiqueta)).toEqual(['Dentro del plazo', 'Fuera del plazo', 'Sin plazo', 'En curso hoy'])
    expect(partesUsadas(carga.slice(1)).map((p) => p.clave)).toEqual(['dentro', 'fuera'])
  })
})

describe('areasConCasos', () => {
  it('deja fuera las subáreas sin casos recibidos ni resueltos', () => {
    const areas = areasConCasos([
      { ...cifras({ abiertos: 2 }), area: 'Soporte' },
      { ...cifras({}), area: 'Desarrollo' },
      { ...cifras({ resueltos: 1 }), area: 'Redes' },
    ])

    expect(areas.map((a) => a.area)).toEqual(['Soporte', 'Redes'])
  })
})

describe('paretoProblemas', () => {
  it('ordena de mayor a menor, acumula y marca los que llegan al 80 %', () => {
    const pareto = paretoProblemas([
      { ...cifras({ abiertos: 10 }), problema: 'Impresora' },
      { ...cifras({ abiertos: 50 }), problema: 'No enciende' },
      { ...cifras({ abiertos: 0 }), problema: 'Proyector' },
      { ...cifras({ abiertos: 25 }), problema: 'Sin internet' },
      { ...cifras({ abiertos: 15 }), problema: 'Otro problema (formulario libre)' },
    ])

    expect(pareto).toEqual([
      { problema: 'No enciende', casos: 50, parte: 50, acumulado: 50, principal: true },
      { problema: 'Sin internet', casos: 25, parte: 25, acumulado: 75, principal: true },
      // Antes de él van 75 %: es el que cruza el 80 %, así que entra.
      { problema: 'Otro problema (formulario libre)', casos: 15, parte: 15, acumulado: 90, principal: true },
      { problema: 'Impresora', casos: 10, parte: 10, acumulado: 100, principal: false },
    ])
  })

  it('sin casos, no hay barras', () => {
    expect(paretoProblemas([{ ...cifras({}), problema: 'Impresora' }])).toEqual([])
  })
})

describe('partirEnLineas', () => {
  it('parte por palabras, sin cortar ninguna aunque sea más larga que la línea', () => {
    expect(partirEnLineas('Infraestructura y Redes', 12)).toBe('Infraestructura\ny Redes')
    expect(partirEnLineas('Otro problema (formulario libre)', 16)).toBe('Otro problema\n(formulario\nlibre)')
    expect(partirEnLineas('Soporte Técnico', 16)).toBe('Soporte Técnico')
  })
})

describe('posicionEnBarra', () => {
  it('lleva la cifra a porcentaje de la barra sin salirse de ella', () => {
    expect(posicionEnBarra(4.3, 5)).toBeCloseTo(86)
    expect(posicionEnBarra(120, 100)).toBe(100)
    expect(posicionEnBarra(null, 100)).toBe(0)
  })
})
