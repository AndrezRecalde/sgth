/**
 * ¿La foto está movida? (docs/diseno-actualizacion-documentos-identidad.md,
 * 6.3 y regla 13).
 *
 * Se mide con la varianza del laplaciano: el laplaciano resalta los bordes, y
 * en una foto nítida —letras, números, el contorno de la cédula— sus valores
 * varían mucho; en una movida, poco. Es una medida conocida y barata, pero se
 * equivoca con fotos de poco contraste. Por eso solo advierte y no bloquea.
 *
 * Recibe los píxeles y no el lienzo, para probarla en Vitest, que no tiene
 * canvas. La muestra conviene que tenga siempre el mismo ancho (800 px), para
 * que el umbral signifique lo mismo en cualquier foto.
 */

/**
 * Por debajo, la guía advierte que la foto parece borrosa (T7). Es un valor
 * de partida: se ajusta en el piloto, comparando las fotos validadas con las
 * rechazadas por «No se lee», con lo que guarda `medidas_captura`.
 */
export const UMBRAL_NITIDEZ = 80

/** El ancho de la muestra con que se mide. */
export const ANCHO_MUESTRA_NITIDEZ = 800

/**
 * La varianza del laplaciano de una imagen RGBA (como la de `getImageData`).
 * Una imagen lisa da 0.
 */
export function varianzaDelLaplaciano(rgba: Uint8ClampedArray, ancho: number, alto: number): number {
  if (ancho < 3 || alto < 3) return 0

  const gris = new Float32Array(ancho * alto)
  for (let i = 0; i < ancho * alto; i++) {
    gris[i] = 0.299 * rgba[i * 4] + 0.587 * rgba[i * 4 + 1] + 0.114 * rgba[i * 4 + 2]
  }

  let suma = 0
  let sumaDeCuadrados = 0
  let n = 0
  for (let y = 1; y < alto - 1; y++) {
    for (let x = 1; x < ancho - 1; x++) {
      const i = y * ancho + x
      const l = gris[i - ancho] + gris[i + ancho] + gris[i - 1] + gris[i + 1] - 4 * gris[i]
      suma += l
      sumaDeCuadrados += l * l
      n++
    }
  }

  const media = suma / n
  return sumaDeCuadrados / n - media * media
}

export function pareceBorrosa(nitidez: number): boolean {
  return nitidez < UMBRAL_NITIDEZ
}
