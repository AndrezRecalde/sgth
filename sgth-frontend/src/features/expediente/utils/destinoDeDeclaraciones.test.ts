import { describe, expect, it } from 'vitest'
import { destinoDeDeclaraciones } from './destinoDeDeclaraciones'

describe('destinoDeDeclaraciones', () => {
  it('lee la pestaña, el mes y los filtros de la dirección', () => {
    expect(destinoDeDeclaraciones({ pestana: 'por-presentar', mes: '2026-12' }))
      .toMatchObject({ pestana: 'por-presentar', mes: '2026-12' })
    expect(destinoDeDeclaraciones({ estado: 'por_informar', desde: '2026-11-03', hasta: '2026-12-31' }))
      .toMatchObject({ estado: 'por_informar', desde: '2026-11-03', hasta: '2026-12-31' })
  })

  it('lo que no se entiende se ignora', () => {
    expect(destinoDeDeclaraciones({ pestana: 'otra', mes: '2026-13', estado: 'toString', desde: 'ayer', hasta: '' }))
      .toEqual({})
  })
})
