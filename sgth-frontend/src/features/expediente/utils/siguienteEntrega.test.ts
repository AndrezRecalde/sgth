import { describe, expect, it } from 'vitest'
import { siguienteEntrega } from './siguienteEntrega'

const bandeja = [{ id: 4 }, { id: 7 }, { id: 9 }]

describe('siguienteEntrega', () => {
  it('abre la que le sigue en la bandeja', () => {
    expect(siguienteEntrega(bandeja, 4)?.id).toBe(7)
  })

  it('al llegar al final vuelve a la primera', () => {
    expect(siguienteEntrega(bandeja, 9)?.id).toBe(4)
  })

  it('si era la única, no abre otra', () => {
    expect(siguienteEntrega([{ id: 4 }], 4)).toBeNull()
  })

  it('si ya no está en la bandeja, abre la primera', () => {
    expect(siguienteEntrega(bandeja, 99)?.id).toBe(4)
  })
})
