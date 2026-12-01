import { keepPreviousData, useMutation, useQuery } from '@tanstack/react-query'
import { notificar } from '@/components/ui'
import { guardarArchivo } from '@/lib/archivo'
import { misRolesPagoService } from '../services/misRolesPagoService'

/**
 * Los roles de un año. Sin año, el backend elige el más reciente y lo dice en
 * `anio`. Mientras llega otro año se queda a la vista el anterior, para que el
 * selector no desaparezca. `enabled` en `false` para una cuenta sin ficha.
 */
export function useMisRolesPago(anio: number | null, enabled = true) {
  return useQuery({
    queryKey: ['mis-roles-pago', anio ?? 'reciente'],
    queryFn: () => misRolesPagoService.listar(anio ?? undefined),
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

/** El rol en PDF, con el estilo de la casa: lo mismo que la pantalla. */
export function useDescargarRolPago() {
  return useMutation({
    mutationFn: async (id: number) => {
      const { blob, nombre } = await misRolesPagoService.pdf(id)
      guardarArchivo(blob, nombre ?? `rol-de-pago-${id}.pdf`)
    },
    onError: notificar.alFallar('No se pudo descargar el rol de pago'),
  })
}
