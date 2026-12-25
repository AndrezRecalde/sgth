import { describe, expect, it } from 'vitest'
import { alCorregirla, alEliminarla, estadoDe } from './envioDeLaDeclaracion'

const POR_SUBIR = { id: 3, generado_en: '2026-02-03', subido_en: null }
const SUBIDO = { ...POR_SUBIR, subido_en: '2026-02-05' }

describe('en qué va una declaración frente a la Contraloría', () => {
  it('sale del archivo que la lleva', () => {
    expect([null, POR_SUBIR, SUBIDO].map(estadoDe)).toEqual(['por_informar', 'en_archivo', 'informada'])
  })

  it('informada, corregirla o eliminarla aquí no cambia lo que ya tiene la Contraloría', () => {
    expect(alCorregirla(SUBIDO)).toBe('Se informó a la Contraloría el 05/02/2026. Corregirla aquí no la corrige allá.')
    expect(alEliminarla(SUBIDO)).toContain('Se informó a la Contraloría el 05/02/2026, y eliminarla aquí no la quita de allá.')
  })

  it('en un archivo por subir, dice que hay que generar otro', () => {
    expect(alCorregirla(POR_SUBIR)).toContain('Va en el archivo generado el 03/02/2026, que no cambia al corregirla.')
    expect(alEliminarla(POR_SUBIR)).toContain('descártelo y genere otro')
  })

  it('por informar, solo dice que no irá en el archivo', () => {
    expect(alEliminarla(null)).toBe('No irá en el archivo de la Contraloría, y no se puede deshacer.')
  })
})
