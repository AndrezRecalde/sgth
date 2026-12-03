import { useQuery } from '@tanstack/react-query'
import { cumpleanosService } from '../services/cumpleanosService'

/**
 * Los cumpleaños de hoy. La lista del inicio y la felicitación comparten la
 * misma consulta; se vuelve a pedir pasados cinco minutos, así que quien deja
 * el Portal abierto de un día para otro ve la lista del día nuevo.
 */
export function useCumpleanosDeHoy() {
  return useQuery({
    queryKey: ['cumpleanos-de-hoy'],
    queryFn: cumpleanosService.deHoy,
    staleTime: 1000 * 60 * 5,
  })
}
