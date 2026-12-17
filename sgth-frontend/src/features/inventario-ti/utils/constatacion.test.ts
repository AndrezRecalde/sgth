import { describe, expect, it } from 'vitest'
import { unidadesDeConstatacion } from './constatacion'

const unidad = (id: number, nombre: string) => ({ id, nombre })

describe('unidadesDeConstatacion', () => {
  it('sin unidades se recorre el piso entero, y lo dice', () => {
    expect(unidadesDeConstatacion({ unidades: [] })).toBe('Todas las unidades')
  })

  it('nombra la dirección con sus subunidades', () => {
    expect(unidadesDeConstatacion({ unidades: [unidad(15, 'Gestión de TIC')] })).toBe('Gestión de TIC, con sus subunidades')
  })

  it('varias, separadas por comas y la última con «y»', () => {
    expect(unidadesDeConstatacion({ unidades: [unidad(10, 'Gestión Administrativa'), unidad(12, 'Gestión Ambiental'), unidad(15, 'Gestión de TIC')] }))
      .toBe('Gestión Administrativa, Gestión Ambiental y Gestión de TIC, con sus subunidades')
  })
})
