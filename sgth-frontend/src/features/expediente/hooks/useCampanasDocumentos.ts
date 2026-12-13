import { useState } from 'react'
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { isAxiosError } from 'axios'
import { notificar } from '@/components/ui'
import { guardarArchivo } from '@/lib/archivo'
import { getApiErrorMessage, type CampanaDocumentos } from '@/types/api'
import {
  campanasDocumentosService,
  type CampanaDocumentosPayload,
} from '../services/campanasDocumentosService'

const CLAVE = 'campanas-documentos'

/** Todas las campañas, con su resumen. */
export function useCampanasDocumentos() {
  return useQuery({
    queryKey: [CLAVE],
    queryFn:  campanasDocumentosService.listar,
  })
}

/** La campaña pedida no existe, o se eliminó. */
export const esNoEncontrado = (error: unknown) => isAxiosError(error) && error.response?.status === 404

/** Una campaña y cómo va. Una que no existe no se vuelve a pedir. */
export function useAvanceCampana(id: number) {
  return useQuery({
    queryKey: [CLAVE, id, 'avance'],
    queryFn:  () => campanasDocumentosService.avance(id),
    retry:    (fallos, error) => fallos < 1 && !esNoEncontrado(error),
  })
}

/**
 * A cuántos alcanzaría lo que se está llenando, cuántos no tienen cuenta en
 * el Portal y con qué otra campaña se cruza. Conserva el último resultado
 * mientras llega el siguiente, para que el aviso no parpadee.
 */
export function useVistaPreviaCampana(
  datos: Partial<CampanaDocumentosPayload> & { excepto_id?: number | null },
  enabled = true,
) {
  return useQuery({
    queryKey: [CLAVE, 'vista-previa', datos],
    queryFn:  () => campanasDocumentosService.vistaPrevia(datos),
    placeholderData: keepPreviousData,
    enabled,
  })
}

/** Crear o cambiar una campaña. Refresca la lista y su avance. */
export function useGuardarCampana(campana: CampanaDocumentos | null) {
  const qc = useQueryClient()

  return useMutation({
    mutationFn: (datos: CampanaDocumentosPayload) => (campana
      ? campanasDocumentosService.actualizar(campana.id, datos)
      : campanasDocumentosService.crear(datos)),
    onSuccess: (respuesta) => {
      notificar.exito(campana ? 'Campaña actualizada' : 'Campaña guardada', respuesta.mensaje)
      void qc.invalidateQueries({ queryKey: [CLAVE] })
    },
  })
}

/** Prorrogar, cerrar o eliminar una campaña. */
export function useAccionesCampana() {
  const qc = useQueryClient()
  const refrescar = () => void qc.invalidateQueries({ queryKey: [CLAVE] })

  const prorrogar = useMutation({
    mutationFn: ({ id, cierraEl }: { id: number; cierraEl: string }) => campanasDocumentosService.prorrogar(id, cierraEl),
    onSuccess: (respuesta) => {
      notificar.exito('Campaña prorrogada', respuesta.mensaje)
      refrescar()
    },
  })

  const cerrar = useMutation({
    mutationFn: (c: CampanaDocumentos) => campanasDocumentosService.cerrar(c.id),
    onSuccess: (respuesta) => {
      notificar.exito('Campaña cerrada', respuesta.mensaje)
      refrescar()
    },
    onError: notificar.alFallar('No se pudo cerrar la campaña'),
  })

  const eliminar = useMutation({
    mutationFn: (c: CampanaDocumentos) => campanasDocumentosService.eliminar(c.id),
    onSuccess: (respuesta) => {
      notificar.exito('Campaña eliminada', respuesta.mensaje)
      refrescar()
    },
    onError: notificar.alFallar('No se pudo eliminar la campaña'),
  })

  return { prorrogar, cerrar, eliminar }
}

/** El Excel de quienes no entregaron todo lo pedido. */
export function useExcelCampana() {
  const [descargando, setDescargando] = useState(false)

  const descargar = async (c: CampanaDocumentos) => {
    setDescargando(true)
    try {
      guardarArchivo(await campanasDocumentosService.excel(c.id), `campana-${c.id}-sin-entregar.xlsx`)
    } catch (error: unknown) {
      notificar.error('No se pudo generar el Excel de la campaña', getApiErrorMessage(error))
    } finally {
      setDescargando(false)
    }
  }

  return { descargar, descargando }
}
