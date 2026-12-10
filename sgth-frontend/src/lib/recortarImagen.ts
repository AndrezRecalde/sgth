import type { Area } from 'react-easy-crop'
import { ANCHO_MUESTRA_NITIDEZ } from './nitidez'

/**
 * Recortar una imagen elegida con `react-easy-crop` y entregarla como JPEG.
 *
 * Nació en Comunicación Social para la foto de la credencial
 * (`features/comunicacion/utils/recortarFoto.ts`) y se movió aquí para la guía
 * de captura de la cédula y la papeleta
 * (docs/diseno-actualizacion-documentos-identidad.md, 6.3), que además gira.
 *
 * El navegador ya aplica la orientación de la cámara al dibujar, igual que la
 * aplicó al mostrarla para recortar, así que el archivo sale derecho y sin
 * metadatos: tampoco lleva la ubicación GPS que guarda el celular.
 */

export type Rotacion = 0 | 90 | 180 | 270

interface Opciones {
  rotacion?: Rotacion
  /** Tope del ancho del resultado. */
  anchoMaximo?: number
  /** Tope del lado largo del resultado. */
  ladoLargoMaximo?: number
}

export interface ImagenRecortada {
  blob: Blob
  ancho: number
  alto: number
  /** El lienzo del resultado, para medirlo sin volver a decodificar el JPEG. */
  lienzo: HTMLCanvasElement
}

/**
 * Lo más grande que se dibuja de una vez. El lienzo de Safari en iPhone no
 * pasa de unos 16,7 millones de píxeles, y una foto de 48 MP lo supera.
 */
const AREA_MAXIMA = 16_000_000

const CALIDAD = 0.92

export function cargarImagen(url: string): Promise<HTMLImageElement> {
  return new Promise((resolver, rechazar) => {
    const imagen = new Image()
    imagen.onload = () => resolver(imagen)
    imagen.onerror = () => rechazar(new Error('La imagen no se pudo leer.'))
    imagen.src = url
  })
}

function lienzoDe(ancho: number, alto: number): [HTMLCanvasElement, CanvasRenderingContext2D] {
  const lienzo = document.createElement('canvas')
  lienzo.width = ancho
  lienzo.height = alto
  const contexto = lienzo.getContext('2d')
  if (!contexto) throw new Error('El navegador no permite recortar la imagen.')
  return [lienzo, contexto]
}

/** El lado largo que tendría el recorte, sin el tope: con él se decide si alcanza el mínimo. */
export function ladoLargoDelRecorte(imagen: { ancho: number; alto: number }, area: Area): number {
  const escala = Math.min(1, Math.sqrt(AREA_MAXIMA / (imagen.ancho * imagen.alto)))
  return Math.round(Math.max(area.width, area.height) * escala)
}

/**
 * El recorte elegido como JPEG. `area` viene de `onCropComplete` en píxeles de
 * la imagen ya girada, que es como la entrega `react-easy-crop`.
 */
export async function recortarImagen(url: string, area: Area, opciones: Opciones = {}): Promise<ImagenRecortada> {
  const imagen = await cargarImagen(url)
  const rotacion = opciones.rotacion ?? 0
  const escala = Math.min(1, Math.sqrt(AREA_MAXIMA / (imagen.naturalWidth * imagen.naturalHeight)))
  const ancho = imagen.naturalWidth * escala
  const alto = imagen.naturalHeight * escala

  // 1. La imagen entera, girada y reducida si es enorme.
  const [girada, g] = rotacion % 180 === 0
    ? lienzoDe(Math.round(ancho), Math.round(alto))
    : lienzoDe(Math.round(alto), Math.round(ancho))
  g.translate(girada.width / 2, girada.height / 2)
  g.rotate((rotacion * Math.PI) / 180)
  g.drawImage(imagen, -ancho / 2, -alto / 2, ancho, alto)

  // 2. El recorte, con su tope.
  const [x, y, w, h] = [area.x * escala, area.y * escala, area.width * escala, area.height * escala]
  const factor = Math.min(
    1,
    opciones.anchoMaximo ? opciones.anchoMaximo / w : 1,
    opciones.ladoLargoMaximo ? opciones.ladoLargoMaximo / Math.max(w, h) : 1,
  )
  const [lienzo, contexto] = lienzoDe(Math.max(1, Math.round(w * factor)), Math.max(1, Math.round(h * factor)))
  // Un PNG con transparencia queda sobre blanco, como en el backend.
  contexto.fillStyle = 'white'
  contexto.fillRect(0, 0, lienzo.width, lienzo.height)
  contexto.drawImage(girada, x, y, w, h, 0, 0, lienzo.width, lienzo.height)

  const blob = await new Promise<Blob>((resolver, rechazar) => {
    lienzo.toBlob(
      (b) => (b ? resolver(b) : rechazar(new Error('No se pudo preparar la foto recortada.'))),
      'image/jpeg',
      CALIDAD,
    )
  })

  return { blob, ancho: lienzo.width, alto: lienzo.height, lienzo }
}

/** Los píxeles de una copia del lienzo de 800 px de ancho, para medir su nitidez. */
export function muestraParaNitidez(lienzo: HTMLCanvasElement): { datos: Uint8ClampedArray; ancho: number; alto: number } {
  const ancho = Math.min(ANCHO_MUESTRA_NITIDEZ, lienzo.width)
  const alto = Math.max(1, Math.round((lienzo.height * ancho) / lienzo.width))
  const [, contexto] = lienzoDe(ancho, alto)
  contexto.drawImage(lienzo, 0, 0, ancho, alto)

  return { datos: contexto.getImageData(0, 0, ancho, alto).data, ancho, alto }
}
