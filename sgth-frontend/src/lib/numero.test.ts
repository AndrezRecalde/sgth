import { describe, expect, it } from 'vitest'
import { numeroDe } from './numero'

/*
| El `NumberInput` de Mantine entrega texto mientras el valor termina en cero
| después del punto o en el punto: «1850.40» llegaba como cadena y el patrón
| `typeof v === 'number' ? v : undefined` lo dejaba vacío (hallazgo T6).
*/
describe('numeroDe', () => {
  it('el número pasa tal cual', () => {
    expect(numeroDe(1850.4)).toBe(1850.4)
    expect(numeroDe(0)).toBe(0)
  })

  it('el texto con cero decimal es el mismo número', () => {
    expect(numeroDe('1850.40')).toBe(1850.4)
    expect(numeroDe('1850.0')).toBe(1850)
    expect(numeroDe('2.50')).toBe(2.5)
  })

  it('el punto al final, mientras se escribe, también', () => {
    expect(numeroDe('1850.')).toBe(1850)
  })

  it('vacío, o lo que no es número, no es nada', () => {
    expect(numeroDe('')).toBeUndefined()
    expect(numeroDe('  ')).toBeUndefined()
    expect(numeroDe('-')).toBeUndefined()
    expect(numeroDe(null)).toBeUndefined()
    expect(numeroDe(undefined)).toBeUndefined()
    expect(numeroDe(Number.NaN)).toBeUndefined()
  })

  it('el campo que vacío vale otra cosa lo dice con ??', () => {
    expect(numeroDe('') ?? 0).toBe(0)
    expect(numeroDe('3.50') ?? 0).toBe(3.5)
  })
})
