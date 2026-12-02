import { useQuery } from '@tanstack/react-query'
import { misBienesService } from '../services/misBienesService'

/** Los bienes del servidor y sus equipos de TIC. `enabled` en `false` para una cuenta sin ficha. */
export function useMisBienes(enabled = true) {
  return useQuery({
    queryKey: ['mis-bienes'],
    queryFn: misBienesService.listar,
    enabled,
  })
}
