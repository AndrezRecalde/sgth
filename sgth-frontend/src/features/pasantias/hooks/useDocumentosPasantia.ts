import { useMutation, useQueryClient } from '@tanstack/react-query'
import { notificar } from '@/components/ui'
import { guardarArchivo } from '@/lib/archivo'
import { documentosPasantiaService } from '../services/pasantiasService'
import type { DocumentoPasantia } from '../services/tiposPasantia'
import { CLAVE_PASANTIAS } from './usePasantias'

function useRefrescarFicha(pasantiaId: number) {
  const qc = useQueryClient()

  return () => qc.invalidateQueries({ queryKey: [...CLAVE_PASANTIAS, 'ficha', pasantiaId] })
}

export function useSubirDocumento(pasantiaId: number) {
  const refrescar = useRefrescarFicha(pasantiaId)

  return useMutation({
    mutationFn: (datos: { tipo: string; archivo: File; observacion?: string | null }) =>
      documentosPasantiaService.subir(pasantiaId, datos),
    onSuccess: (_, { archivo }) => {
      notificar.exito('Documento subido', archivo.name)
      refrescar()
    },
    onError: notificar.alFallarSalvoCampos('No se pudo subir el documento'),
  })
}

/** Lo baja con su nombre original. */
export function useDescargarDocumento(pasantiaId: number) {
  return useMutation({
    mutationFn: (documento: DocumentoPasantia) => documentosPasantiaService.descargar(pasantiaId, documento.id),
    onSuccess: (blob, documento) => guardarArchivo(blob, documento.nombre),
    onError: notificar.alFallar('No se pudo descargar el documento'),
  })
}

export function useQuitarDocumento(pasantiaId: number) {
  const refrescar = useRefrescarFicha(pasantiaId)

  return useMutation({
    mutationFn: (documento: DocumentoPasantia) => documentosPasantiaService.quitar(pasantiaId, documento.id),
    onSuccess: (_, documento) => {
      notificar.exito('Documento quitado', documento.nombre)
      refrescar()
    },
    onError: notificar.alFallar('No se pudo quitar el documento'),
  })
}
