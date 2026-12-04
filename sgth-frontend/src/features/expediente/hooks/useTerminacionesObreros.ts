import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { notificar } from '@/components/ui'
import {
  terminacionObreroService, type ActaFiniquitoData, type FiltrosTerminaciones,
} from '../services/terminacionObreroService'

/** Las terminaciones de obreros ya registradas, con su acta de finiquito (fase 4.5). */
export function useTerminacionesObreros(filtros: FiltrosTerminaciones) {
  return useQuery({
    queryKey: ['terminaciones-obreros', filtros],
    queryFn: () => terminacionObreroService.listar(filtros),
    staleTime: 1000 * 60,
    placeholderData: keepPreviousData,
  })
}

/**
 * Lo que dice la notificación: al corregir un acta ya registrada decía
 * «Acta de finiquito registrada» (revisión de diseño, 2026-12-02).
 */
export function avisosDelActaFiniquito(corrige: boolean) {
  return corrige
    ? { exito: 'Acta de finiquito corregida', fallo: 'No se pudo corregir el acta de finiquito' }
    : { exito: 'Acta de finiquito registrada', fallo: 'No se pudo registrar el acta de finiquito' }
}

export function useGuardarActaFiniquito(corrige = false) {
  const qc = useQueryClient()
  const avisos = avisosDelActaFiniquito(corrige)

  return useMutation({
    mutationFn: ({ movimientoId, data }: { movimientoId: number; data: ActaFiniquitoData }) =>
      terminacionObreroService.guardarActa(movimientoId, data),
    onSuccess: () => {
      notificar.exito(avisos.exito, 'Quedó enlazada a la terminación del obrero.')
      qc.invalidateQueries({ queryKey: ['terminaciones-obreros'] })
    },
    // Los errores de campo los pinta el formulario; lo demás —una fecha antes
    // de la terminación— llega como mensaje.
    onError: notificar.alFallarSalvoCampos(avisos.fallo),
  })
}
