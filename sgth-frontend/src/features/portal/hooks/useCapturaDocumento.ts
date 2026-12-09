import { useState } from 'react'
import type { Area } from 'react-easy-crop'
import { notificar } from '@/components/ui'
import { pareceBorrosa, varianzaDelLaplaciano } from '@/lib/nitidez'
import { muestraParaNitidez, recortarImagen, type Rotacion } from '@/lib/recortarImagen'
import { LADO_LARGO_MAXIMO, PESO_MAXIMO_MB } from '../constants/misDocumentosIdentidad'
import type { FotoCapturada } from '../schemas/entregaDocumento.schema'

interface Opciones {
  /** El frente de la cédula y la papeleta aceptan un PDF; el reverso, no. */
  admitePdf: boolean
  /** El nombre del JPEG que se sube: «cedula-frente», «papeleta». */
  nombre: string
  onChange: (foto: FotoCapturada | null) => void
}

const IMAGENES = ['image/jpeg', 'image/png']

/**
 * Lo que hace la guía de captura (docs/diseno-actualizacion-documentos-identidad.md,
 * 6.3): elegir, recortar, medir y decidir.
 *
 * - Un PDF pasa tal cual: no se mide (el texto de ayuda sugiere escanear con
 *   el celular, que da PDF nítidos).
 * - Una foto se recorta y se reduce a 2000 px; sale como JPEG derecho y sin
 *   metadatos.
 * - Si parece movida, advierte y deja elegir: tomar otra o usarla así. Solo
 *   advierte (regla 13); lo que midió viaja con la entrega.
 *
 * Las URL de las imágenes se liberan en los manejadores, no en un efecto.
 */
export function useCapturaDocumento({ admitePdf, nombre, onChange }: Opciones) {
  const [fuente, setFuente] = useState<string | null>(null)
  const [borrosa, setBorrosa] = useState<FotoCapturada | null>(null)
  const [procesando, setProcesando] = useState(false)

  const soltarFuente = () => {
    if (fuente) URL.revokeObjectURL(fuente)
    setFuente(null)
  }

  const elegir = (archivo: File | null) => {
    if (!archivo) return

    if (archivo.size > PESO_MAXIMO_MB * 1024 * 1024) {
      notificar.error('El archivo es muy grande', `Puede pesar hasta ${PESO_MAXIMO_MB} MB.`)
      return
    }

    if (archivo.type === 'application/pdf') {
      if (!admitePdf) {
        notificar.error('El reverso va en foto', 'Si tiene un PDF con las dos caras, súbalo como frente.')
        return
      }
      onChange({ archivo, url: null, esPdf: true, medida: null })
      return
    }

    if (!IMAGENES.includes(archivo.type)) {
      notificar.error('Ese archivo no sirve', admitePdf ? 'Suba una foto JPG o PNG, o un PDF.' : 'Suba una foto JPG o PNG.')
      return
    }

    soltarFuente()
    setFuente(URL.createObjectURL(archivo))
  }

  const usarEncuadre = async (area: Area, rotacion: Rotacion) => {
    if (!fuente) return

    setProcesando(true)
    try {
      const recorte = await recortarImagen(fuente, area, { rotacion, ladoLargoMaximo: LADO_LARGO_MAXIMO })
      const muestra = muestraParaNitidez(recorte.lienzo)
      const nitidez = varianzaDelLaplaciano(muestra.datos, muestra.ancho, muestra.alto)
      const foto: FotoCapturada = {
        archivo: new File([recorte.blob], `${nombre}.jpg`, { type: 'image/jpeg' }),
        url:     URL.createObjectURL(recorte.blob),
        esPdf:   false,
        medida:  { ancho: recorte.ancho, alto: recorte.alto, nitidez, advertida: false },
      }

      soltarFuente()
      if (pareceBorrosa(nitidez)) setBorrosa(foto)
      else onChange(foto)
    } catch (error) {
      notificar.error('No se pudo preparar la foto', error instanceof Error ? error.message : undefined)
    } finally {
      setProcesando(false)
    }
  }

  /** Parece borrosa, pero se lee: se envía con la marca de que se advirtió. */
  const usarAsi = () => {
    if (!borrosa?.medida) return
    onChange({ ...borrosa, medida: { ...borrosa.medida, advertida: true } })
    setBorrosa(null)
  }

  const tomarOtra = () => {
    if (borrosa?.url) URL.revokeObjectURL(borrosa.url)
    setBorrosa(null)
  }

  const quitar = (actual: FotoCapturada | null) => {
    if (actual?.url) URL.revokeObjectURL(actual.url)
    onChange(null)
  }

  return { fuente, borrosa, procesando, elegir, usarEncuadre, usarAsi, tomarOtra, soltarFuente, quitar }
}
