import { useMutation, useQuery } from '@tanstack/react-query'
import { notificar } from '@/components/ui'
import { guardarArchivo } from '@/lib/archivo'
import { convenioOficioService } from '../services/convenioOficioService'
import { CLAVE_PASANTIAS } from './usePasantias'

/**
 * Cuelga de la clave de las pasantías: al corregir la práctica (el número de
 * Quipux, el tutor académico) se invalida con ella y el texto se rehace.
 */
export const claveConvenioOficio = (pasantiaId: number) => [...CLAVE_PASANTIAS, 'convenio-y-oficio', pasantiaId]

export function useConvenioOficio(pasantiaId: number) {
  return useQuery({
    queryKey: claveConvenioOficio(pasantiaId),
    queryFn: () => convenioOficioService.ver(pasantiaId),
    enabled: pasantiaId > 0,
  })
}

/** El convenio en PDF, o el borrador del oficio. */
export function useDescargarDocumentoGenerado(pasantiaId: number, cual: 'convenio' | 'borradorOficio') {
  return useMutation({
    mutationFn: () => convenioOficioService[cual](pasantiaId),
    onSuccess: ({ blob, nombre }) => guardarArchivo(blob, nombre),
    onError: notificar.alFallar(cual === 'convenio' ? 'No se pudo generar el convenio' : 'No se pudo generar el borrador'),
  })
}
