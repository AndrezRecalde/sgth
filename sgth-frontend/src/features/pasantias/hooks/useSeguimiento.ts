import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { notificar } from '@/components/ui'
import { asistenciaService, estudiantesDelEquipoService, misPasantesService } from '../services/seguimientoService'
import type { SemanaAGuardar } from '../services/tiposPasantia'
import { CLAVE_PASANTIAS } from './usePasantias'

const CLAVE_PORTAL = ['pasantias', 'portal'] as const

export function useAsistencia(pasantiaId: number) {
  return useQuery({
    queryKey: [...CLAVE_PASANTIAS, 'asistencia', pasantiaId],
    queryFn: () => asistenciaService.ver(pasantiaId),
    enabled: pasantiaId > 0,
  })
}

/** Guarda las semanas y deja la respuesta en la caché: trae el avance nuevo. */
export function useGuardarAsistencia(pasantiaId: number) {
  const qc = useQueryClient()

  return useMutation({
    mutationFn: (semanas: SemanaAGuardar[]) => asistenciaService.guardar(pasantiaId, semanas),
    onSuccess: (asistencia, semanas) => {
      qc.setQueryData([...CLAVE_PASANTIAS, 'asistencia', pasantiaId], asistencia)
      qc.invalidateQueries({ queryKey: CLAVE_PORTAL })
      notificar.exito(
        semanas.length === 1 ? 'Semana guardada' : `${semanas.length} semanas guardadas`,
        asistencia.resumen.porcentaje !== null ? `Asistencia: ${asistencia.resumen.porcentaje} %` : undefined,
      )
    },
    // Los errores de cada día los pinta la tabla.
    onError: notificar.alFallarSalvoCampos('No se pudo guardar la asistencia'),
  })
}

export function useMisPasantes() {
  return useQuery({ queryKey: [...CLAVE_PORTAL, 'mis-pasantes'], queryFn: misPasantesService.listar })
}

export function useMiPasante(id: number) {
  return useQuery({
    queryKey: [...CLAVE_PORTAL, 'mis-pasantes', id],
    queryFn: () => misPasantesService.ver(id),
    enabled: id > 0,
  })
}

export function useEstudiantesDelEquipo() {
  return useQuery({ queryKey: [...CLAVE_PORTAL, 'equipo'], queryFn: estudiantesDelEquipoService.listar })
}

export function useTutoresDelEquipo(pasantiaId: number) {
  return useQuery({
    queryKey: [...CLAVE_PORTAL, 'equipo', 'tutores', pasantiaId],
    queryFn: () => estudiantesDelEquipoService.tutores(pasantiaId),
    staleTime: 1000 * 60,
  })
}

export function useDesignarTutorDelEquipo(pasantiaId: number) {
  const qc = useQueryClient()

  return useMutation({
    mutationFn: (tutorServidorId: number) => estudiantesDelEquipoService.designarTutor(pasantiaId, tutorServidorId),
    onSuccess: (pasantia) => {
      notificar.exito('Tutor designado', `${pasantia.estudiante}: ${pasantia.tutor ?? ''}`)
      qc.invalidateQueries({ queryKey: CLAVE_PORTAL })
    },
    onError: notificar.alFallarSalvoCampos('No se pudo designar al tutor'),
  })
}
