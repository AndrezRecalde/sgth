import { describe, expect, it } from 'vitest'
import { cuentaIndicador, debajoDeMeta, estadoIndicador, metaIndicador, valorIndicador } from './indicadores'

describe('valorIndicador', () => {
  it('el porcentaje entero y la satisfacción con un decimal, con punto', () => {
    expect(valorIndicador(67, '%')).toBe('67 %')
    expect(valorIndicador(4, '/ 5')).toBe('4.0 / 5')
    expect(valorIndicador(4.3, '/ 5')).toBe('4.3 / 5')
  })

  it('sin datos, una raya', () => {
    expect(valorIndicador(null, '%')).toBe('—')
  })
})

describe('metaIndicador', () => {
  it('la meta como mínimo', () => {
    expect(metaIndicador({ meta: 90, unidad: '%' })).toBe('≥ 90 %')
    expect(metaIndicador({ meta: 87.5, unidad: '%' })).toBe('≥ 87.5 %')
    expect(metaIndicador({ meta: 4, unidad: '/ 5' })).toBe('≥ 4.0 / 5')
  })
})

describe('cuentaIndicador', () => {
  it('numerador de denominador', () => {
    expect(cuentaIndicador({ clave: 'eficacia', numerador: 4, denominador: 6 })).toBe('4 de 6')
  })

  it('el promedio de satisfacción cuenta encuestas', () => {
    expect(cuentaIndicador({ clave: 'satisfaccion', numerador: null, denominador: 1 })).toBe('1 encuesta')
    expect(cuentaIndicador({ clave: 'satisfaccion', numerador: null, denominador: 3 })).toBe('3 encuestas')
  })

  it('sin denominador, dice qué faltó', () => {
    expect(cuentaIndicador({ clave: 'eficacia', numerador: 0, denominador: 0 })).toBe('Sin casos recibidos')
    expect(cuentaIndicador({ clave: 'efectividad', numerador: 0, denominador: 0 })).toBe('Sin casos resueltos')
    expect(cuentaIndicador({ clave: 'satisfaccion_alta', numerador: 0, denominador: 0 })).toBe('Sin encuestas')
  })
})

describe('debajoDeMeta', () => {
  it('marca lo que no llega, no lo que la iguala ni lo que no tiene dato', () => {
    expect(debajoDeMeta(89, 90)).toBe(true)
    expect(debajoDeMeta(90, 90)).toBe(false)
    expect(debajoDeMeta(null, 90)).toBe(false)
    expect(debajoDeMeta(50, undefined)).toBe(false)
  })
})

describe('estadoIndicador', () => {
  it('cumple, no cumple o sin datos, con su tono', () => {
    expect(estadoIndicador(true)).toEqual({ etiqueta: 'Cumple', tono: 'success' })
    expect(estadoIndicador(false)).toEqual({ etiqueta: 'No cumple', tono: 'danger' })
    expect(estadoIndicador(null)).toEqual({ etiqueta: 'Sin datos', tono: 'neutral' })
  })
})
