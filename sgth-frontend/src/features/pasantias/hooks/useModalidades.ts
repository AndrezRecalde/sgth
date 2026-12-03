import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { notificar } from '@/components/ui'
import { modalidadesService } from '../services/modalidadesService'

const CLAVE = ['pasantias', 'modalidades'] as const

/** Las cuatro modalidades y si la institución las recibe hoy (D1). */
export function useModalidades() {
  return useQuery({
    queryKey: CLAVE,
    queryFn: modalidadesService.listar,
    staleTime: 1000 * 60 * 5,
  })
}

/** Enciende o apaga una. La última encendida no se apaga: lo dice el backend. */
export function useCambiarModalidad() {
  const qc = useQueryClient()

  return useMutation({
    mutationFn: ({ id, activa }: { id: number; activa: boolean }) => modalidadesService.cambiar(id, activa),
    onSuccess: (r) => {
      notificar.exito(r.datos.activa ? 'Modalidad encendida' : 'Modalidad apagada', r.mensaje)
      qc.invalidateQueries({ queryKey: CLAVE })
    },
    onError: notificar.alFallar('No se pudo cambiar la modalidad'),
  })
}
