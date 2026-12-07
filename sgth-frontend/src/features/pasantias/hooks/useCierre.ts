import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { notificar } from '@/components/ui'
import { guardarArchivo } from '@/lib/archivo'
import { formatFecha } from '@/lib/fecha'
import { cierreService, evaluacionService } from '../services/cierreService'
import type { EvaluacionAGuardar, MotivoTerminacion } from '../services/tiposPasantia'
import { claveCertificado } from './useCertificado'
import { CLAVE_PASANTIAS, useActualizarFicha } from './usePasantias'
import { claveAsistencia } from './useSeguimiento'

/** La evaluación final. La invalidan también cerrar y terminar, que la dejan de consulta. */
export const claveEvaluacion = (pasantiaId: number) => [...CLAVE_PASANTIAS, 'evaluacion', pasantiaId]

export function useEvaluacion(pasantiaId: number) {
  return useQuery({
    queryKey: claveEvaluacion(pasantiaId),
    queryFn: () => evaluacionService.ver(pasantiaId),
    enabled: pasantiaId > 0,
  })
}

export function useGuardarEvaluacion(pasantiaId: number) {
  const qc = useQueryClient()

  return useMutation({
    mutationFn: (datos: EvaluacionAGuardar) => evaluacionService.guardar(pasantiaId, datos),
    onSuccess: (datos) => {
      qc.setQueryData(claveEvaluacion(pasantiaId), datos)
      // La evaluación pendiente de «Mis pasantes» y los avisos de la ficha.
      qc.invalidateQueries({ queryKey: ['pasantias', 'portal'] })
      qc.invalidateQueries({ queryKey: [...CLAVE_PASANTIAS, 'ficha', pasantiaId] })
      notificar.exito('Evaluación guardada', datos.evaluacion ? `${datos.evaluacion.puntaje} sobre 100 · ${datos.evaluacion.resultado_etiqueta}` : undefined)
    },
    onError: notificar.alFallarSalvoCampos('No se pudo guardar la evaluación'),
  })
}

export function useDescargarInforme(pasantiaId: number) {
  return useMutation({
    mutationFn: () => evaluacionService.informe(pasantiaId),
    // El nombre lo pone el backend, con el documento del estudiante.
    onSuccess: ({ blob, nombre }) => guardarArchivo(blob, nombre),
    onError: notificar.alFallar('No se pudo descargar el informe'),
  })
}

export function useRevisionCierre(pasantiaId: number, habilitada: boolean) {
  return useQuery({
    queryKey: [...CLAVE_PASANTIAS, 'cierre', pasantiaId],
    queryFn: () => cierreService.revision(pasantiaId),
    enabled: habilitada,
    staleTime: 0,
  })
}

export function useCerrarPasantia(pasantiaId: number) {
  const actualizar = useActualizarFicha()
  const qc = useQueryClient()

  return useMutation({
    mutationFn: () => cierreService.cerrar(pasantiaId),
    onSuccess: (pasantia) => {
      notificar.exito('Pasantía cerrada', pasantia.pasante.nombre_completo)
      actualizar(pasantia)
      // Cerrada, ya corresponde el certificado o la constancia, y la
      // asistencia y la evaluación quedan de consulta.
      qc.invalidateQueries({ queryKey: claveCertificado(pasantiaId) })
      qc.invalidateQueries({ queryKey: claveAsistencia(pasantiaId) })
      qc.invalidateQueries({ queryKey: claveEvaluacion(pasantiaId) })
    },
    onError: notificar.alFallar('No se pudo cerrar la pasantía'),
  })
}

export function useTerminarPasantia(pasantiaId: number) {
  const actualizar = useActualizarFicha()
  const qc = useQueryClient()

  return useMutation({
    mutationFn: (datos: { fecha_fin_real: string; motivo: MotivoTerminacion; detalle: string }) => cierreService.terminar(pasantiaId, datos),
    onSuccess: (pasantia) => {
      notificar.exito('Pasantía terminada', `Hasta el ${formatFecha(pasantia.fecha_fin_real)}`)
      actualizar(pasantia)
      // El período cambió: la asistencia va hasta el día que se fue, lo que
      // se puede emitir es la constancia de esas horas, y la evaluación ya
      // no se registra.
      qc.invalidateQueries({ queryKey: claveAsistencia(pasantiaId) })
      qc.invalidateQueries({ queryKey: claveCertificado(pasantiaId) })
      qc.invalidateQueries({ queryKey: claveEvaluacion(pasantiaId) })
    },
    onError: notificar.alFallarSalvoCampos('No se pudo terminar la pasantía'),
  })
}
