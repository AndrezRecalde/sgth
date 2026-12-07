import { useMutation, useQuery } from '@tanstack/react-query'
import { notificar } from '@/components/ui'
import { formatFecha } from '@/lib/fecha'
import { pasantiasService } from '../services/pasantiasService'
import { CLAVE_PASANTIAS, useActualizarFicha } from './usePasantias'

/**
 * Los servidores que pueden ser tutores: los de la unidad y sus dependencias.
 * La unidad va en la clave: si se corrige, la lista de la anterior no sirve
 * (revisión del #761).
 */
export function useTutoresPosibles(pasantiaId: number, unidadId: number, habilitado: boolean) {
  return useQuery({
    queryKey: [...CLAVE_PASANTIAS, 'tutores', pasantiaId, unidadId],
    queryFn: () => pasantiasService.tutores(pasantiaId),
    enabled: habilitado,
    staleTime: 1000 * 60,
  })
}

export function useDesignarTutor(pasantiaId: number) {
  const actualizar = useActualizarFicha()

  return useMutation({
    mutationFn: (tutorServidorId: number) => pasantiasService.designarTutor(pasantiaId, tutorServidorId),
    onSuccess: (pasantia) => {
      notificar.exito('Tutor designado', pasantia.tutor ?? undefined)
      actualizar(pasantia)
    },
    onError: notificar.alFallarSalvoCampos('No se pudo designar al tutor'),
  })
}

export function useAmpliarPasantia(pasantiaId: number) {
  const actualizar = useActualizarFicha()

  return useMutation({
    mutationFn: (datos: { fecha_fin_prevista: string; motivo: string }) => pasantiasService.ampliar(pasantiaId, datos),
    onSuccess: (pasantia) => {
      notificar.exito('Plazo ampliado', `Termina el ${formatFecha(pasantia.fecha_fin_prevista)}`)
      actualizar(pasantia)
    },
    onError: notificar.alFallarSalvoCampos('No se pudo ampliar el plazo'),
  })
}

/** También con la pasantía cerrada o terminada: el aviso de salida se da después del último día. */
export function useAnotarSalidaIess(pasantiaId: number) {
  const actualizar = useActualizarFicha()

  return useMutation({
    mutationFn: (iessSalida: string) => pasantiasService.salidaIess(pasantiaId, iessSalida),
    onSuccess: (pasantia) => {
      notificar.exito('Salida del IESS anotada', `Aviso del ${formatFecha(pasantia.iess_salida)}`)
      actualizar(pasantia)
    },
    onError: notificar.alFallarSalvoCampos('No se pudo anotar la salida del IESS'),
  })
}

export function useAnularPasantia(pasantiaId: number) {
  const actualizar = useActualizarFicha()

  return useMutation({
    mutationFn: (motivo: string) => pasantiasService.anular(pasantiaId, motivo),
    onSuccess: (pasantia) => {
      notificar.exito('Pasantía anulada', pasantia.pasante.nombre_completo)
      actualizar(pasantia)
    },
    onError: notificar.alFallar('No se pudo anular la pasantía'),
  })
}
