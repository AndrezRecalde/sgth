import type { Area } from 'react-easy-crop'
import { recortarImagen } from '@/lib/recortarImagen'

/** Lo mismo que exige el backend (ProcesadorFotografia): menos se vería pixelado. */
export const RECORTE_MINIMO = { ancho: 300, alto: 400 }

/**
 * Se sube a lo sumo esto. El backend la deja en 600×800; mandar la foto de la
 * cámara entera solo haría más lenta la subida.
 */
const ANCHO_MAXIMO = 1200

export const PROPORCION = 3 / 4

export function recorteSuficiente(area: Area | null): boolean {
  return !!area && area.width >= RECORTE_MINIMO.ancho && area.height >= RECORTE_MINIMO.alto
}

/**
 * La foto de la credencial recortada, como JPEG derecho y sin metadatos. El
 * recorte vive en `lib/recortarImagen`, que comparte con la guía de captura de
 * documentos de identidad.
 */
export async function recortarFoto(url: string, area: Area): Promise<Blob> {
  return (await recortarImagen(url, area, { anchoMaximo: ANCHO_MAXIMO })).blob
}
