import { describe, expect, it } from 'vitest'
import { pareceBorrosa, varianzaDelLaplaciano } from './nitidez'

const ANCHO = 120
const ALTO = 80

/**
 * Franjas de 3 px entre dos grises: muchos bordes, como un texto, con el
 * contraste de una foto real y no el del blanco sobre negro, que ni movido
 * baja del umbral.
 */
function nitida(): Uint8ClampedArray {
  const rgba = new Uint8ClampedArray(ANCHO * ALTO * 4)
  for (let y = 0; y < ALTO; y++) {
    for (let x = 0; x < ANCHO; x++) {
      const v = Math.floor(x / 3) % 2 === 0 ? 160 : 100
      rgba.set([v, v, v, 255], (y * ANCHO + x) * 4)
    }
  }
  return rgba
}

/** La misma imagen pasada por un desenfoque horizontal de 13 px, como una foto movida. */
function desenfocar(rgba: Uint8ClampedArray, radio = 6): Uint8ClampedArray {
  const salida = new Uint8ClampedArray(rgba.length)
  for (let y = 0; y < ALTO; y++) {
    for (let x = 0; x < ANCHO; x++) {
      let suma = 0
      let n = 0
      for (let dx = -radio; dx <= radio; dx++) {
        const xx = Math.min(ANCHO - 1, Math.max(0, x + dx))
        suma += rgba[(y * ANCHO + xx) * 4]
        n++
      }
      const v = suma / n
      salida.set([v, v, v, 255], (y * ANCHO + x) * 4)
    }
  }
  return salida
}

describe('varianzaDelLaplaciano', () => {
  it('una imagen lisa da 0', () => {
    expect(varianzaDelLaplaciano(new Uint8ClampedArray(ANCHO * ALTO * 4).fill(128), ANCHO, ALTO)).toBe(0)
  })

  it('distingue la imagen nítida de la misma desenfocada', () => {
    const imagen = nitida()
    const enfocada = varianzaDelLaplaciano(imagen, ANCHO, ALTO)
    const movida = varianzaDelLaplaciano(desenfocar(imagen), ANCHO, ALTO)

    expect(enfocada).toBeGreaterThan(movida * 10)
    expect(pareceBorrosa(enfocada)).toBe(false)
    expect(pareceBorrosa(movida)).toBe(true)
  })

  it('no revienta con una imagen demasiado chica para medir', () => {
    expect(varianzaDelLaplaciano(new Uint8ClampedArray(4 * 4), 2, 2)).toBe(0)
  })
})
