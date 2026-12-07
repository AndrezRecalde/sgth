import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { notificar } from '@/components/ui'
import { guardarArchivo } from '@/lib/archivo'
import { certificadoService, type EmisionCertificado } from '../services/certificadoService'
import { CLAVE_PASANTIAS } from './usePasantias'

/**
 * La invalidan también las mutaciones que cambian lo que se puede emitir:
 * confirmar un mes, cerrar o terminar la pasantía. Sin eso, con el `staleTime`
 * global de 5 minutos, la sección seguía diciendo «Falta confirmar la
 * asistencia de…» después de confirmarla en la misma ficha.
 */
export const claveCertificado = (pasantiaId: number) => [...CLAVE_PASANTIAS, 'certificado', pasantiaId]

/** Solo cuando ya no está registrada: antes no hay nada que emitir. */
export function useCertificado(pasantiaId: number, habilitado: boolean) {
  return useQuery({
    queryKey: claveCertificado(pasantiaId),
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
      qc.invalidateQueries({ queryKey: claveCertificado(pasantiaId) })
      descargar.mutate(emision)
    },
    onError: notificar.alFallarSalvoCampos('No se pudo emitir el documento'),
  })
}
