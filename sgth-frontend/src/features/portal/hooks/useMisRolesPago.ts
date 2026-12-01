import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { misRolesPagoService } from '../services/misRolesPagoService'

/**
 * Los roles de un mes («AAAA-MM»). Sin mes, el backend elige el más reciente y
 * lo dice en `mes`. Mientras llega otro mes se queda a la vista el anterior,
 * para que el selector no desaparezca. `enabled` en `false` para una cuenta
 * sin ficha.
 */
export function useMisRolesPago(mes: string | null, enabled = true) {
  return useQuery({
    queryKey: ['mis-roles-pago', mes ?? 'reciente'],
    queryFn: () => misRolesPagoService.listar(mes ?? undefined),
    placeholderData: keepPreviousData,
    enabled,
  })
}

/** Un rol completo: encabezado, líneas y totales. */
export function useMiRolPago(id: number) {
  return useQuery({
    queryKey: ['mis-roles-pago', 'rol', id],
    queryFn: () => misRolesPagoService.ver(id),
    // Un 404 es definitivo: el rol no existe o no es suyo.
    retry: false,
  })
}
