import { describe, expect, it } from 'vitest'
import { cifra } from './IndicadoresCalidad'

describe('cifra', () => {
  it('con coma decimal y su unidad', () => {
    expect(cifra(3.5, ' h')).toBe('3,5 h')
    expect(cifra(50, ' %')).toBe('50 %')
  })

  it('sin con qué calcularla, un guion', () => {
    expect(cifra(null, ' / 5')).toBe('—')
  })
})
