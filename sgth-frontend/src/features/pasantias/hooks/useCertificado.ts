import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { notificar } from '@/components/ui'
import { guardarArchivo } from '@/lib/archivo'
import { certificadoService, type EmisionCertificado } from '../services/certificadoService'
import { CLAVE_PASANTIAS } from './usePasantias'

const clave = (pasantiaId: number) => [...CLAVE_PASANTIAS, 'certificado', pasantiaId]

/** Solo cuando ya no está registrada: antes no hay nada que emitir. */
export function useCertificado(pasantiaId: number, habilitado: boolean) {
  return useQuery({
    queryKey: clave(pasantiaId),
    queryFn: () => certificadoService.ver(pasantiaId),
    enabled: habilitado && pasantiaId > 0,
  })
}

export function useDescargarCertificado(pasantiaId: number) {
  return useMutation({
    mutationFn: (emision: EmisionCertificado) => certificadoService.descargar(pasantiaId, emision),
    onSuccess: ({ blob, nombre }) => guardarArchivo(blob, nombre),
    onError: notificar.alFallar('No se pudo descargar el documento'),
  })
}

/** Emite y descarga en el mismo paso: lo que sigue es imprimirlo y firmarlo. */
export function useEmitirCertificado(pasantiaId: number) {
  const qc = useQueryClient()
  const descargar = useDescargarCertificado(pasantiaId)

  return useMutation({
    mutationFn: (actividades: string) => certificadoService.emitir(pasantiaId, actividades),
    onSuccess: (emision) => {
      notificar.exito('Documento emitido', `${emision.titulo} · ${emision.codigo}`)
      qc.invalidateQueries({ queryKey: clave(pasantiaId) })
      descargar.mutate(emision)
    },
    onError: notificar.alFallarSalvoCampos('No se pudo emitir el documento'),
  })
}
