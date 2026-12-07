import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { notificar } from '@/components/ui'
import { authService } from '@/features/auth/services/authService'
import { useAuthStore } from '@/store/auth.store'
import { asistenciaService, estudiantesDelEquipoService, misPasantesService } from '../services/seguimientoService'
import type { MesAConfirmar } from '../services/tiposPasantia'
import { claveCertificado } from './useCertificado'
import { CLAVE_PASANTIAS } from './usePasantias'

const CLAVE_PORTAL = ['pasantias', 'portal'] as const

/** La asistencia de una pasantía. La invalidan también cerrar y terminar, que cambian si se puede confirmar. */
export const claveAsistencia = (pasantiaId: number) => [...CLAVE_PASANTIAS, 'asistencia', pasantiaId]

export function useAsistencia(pasantiaId: number) {
  return useQuery({
    queryKey: claveAsistencia(pasantiaId),
    queryFn: () => asistenciaService.ver(pasantiaId),
    enabled: pasantiaId > 0,
  })
}

/** Confirma un mes y deja la respuesta en la caché: trae el avance nuevo. */
export function useConfirmarMes(pasantiaId: number) {
  const qc = useQueryClient()

  return useMutation({
    mutationFn: ({ mes, datos }: { mes: string; datos: MesAConfirmar }) => asistenciaService.confirmar(pasantiaId, mes, datos),
    onSuccess: (asistencia, { mes }) => {
      qc.setQueryData(claveAsistencia(pasantiaId), asistencia)
      qc.invalidateQueries({ queryKey: CLAVE_PORTAL })
      // La hoja queda entre los documentos de la ficha.
      qc.invalidateQueries({ queryKey: [...CLAVE_PASANTIAS, 'ficha', pasantiaId] })
      // Con el último mes confirmado ya se puede emitir el certificado.
      qc.invalidateQueries({ queryKey: claveCertificado(pasantiaId) })
      const etiqueta = asistencia.meses.find((m) => m.mes === mes)?.etiqueta ?? mes
      notificar.exito(
        `Confirmado ${etiqueta}`,
        asistencia.resumen.porcentaje !== null ? `Asistencia: ${asistencia.resumen.porcentaje} %` : undefined,
      )
    },
    // Los errores de cada día y de la hoja los pinta el formulario.
    onError: notificar.alFallarSalvoCampos('No se pudo confirmar el mes'),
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
  const setAuth = useAuthStore((s) => s.setAuth)

  return useMutation({
    mutationFn: (tutorServidorId: number) => estudiantesDelEquipoService.designarTutor(pasantiaId, tutorServidorId),
    onSuccess: (pasantia) => {
      notificar.exito('Tutor designado', `${pasantia.estudiante}: ${pasantia.tutor ?? ''}`)
      qc.invalidateQueries({ queryKey: CLAVE_PORTAL })
      // El jefe era el tutor por omisión: si dejó de serlo, el menú ya no le
      // ofrece «Mis pasantes»; si se designó a sí mismo, se lo ofrece
      // (revisión del #764). Si falla, queda como estaba hasta la próxima carga.
      authService.perfil().then((usuario) => usuario && setAuth(usuario)).catch(() => {})
    },
    onError: notificar.alFallarSalvoCampos('No se pudo designar al tutor'),
  })
}
