import { useMutation, useQuery } from '@tanstack/react-query'
import { notificar } from '@/components/ui'
import { guardarArchivo } from '@/lib/archivo'
import { reportesPasantiasService, type PeriodoPasantias } from '../services/reportesPasantiasService'
import type { FiltrosPasantias } from '../services/tiposPasantia'
import { CLAVE_PASANTIAS } from './usePasantias'

const CLAVE_REPORTES = [...CLAVE_PASANTIAS, 'reportes'] as const

/**
 * Cuelgan de la clave del listado: lo que lo refresca (registrar, corregir,
 * anular o cerrar una pasantía) rehace también las tarjetas.
 */
export function useTarjetasPasantias() {
  return useQuery({
    queryKey: [...CLAVE_PASANTIAS, 'lista', 'tarjetas'],
    queryFn: reportesPasantiasService.tarjetas,
  })
}

/** Solo con un período completo: sin las dos fechas no hay nada que contar. */
export function useIndicadoresPasantias(periodo: PeriodoPasantias) {
  return useQuery({
    queryKey: [...CLAVE_REPORTES, 'indicadores', periodo],
    queryFn: () => reportesPasantiasService.indicadores(periodo),
    enabled: Boolean(periodo.desde && periodo.hasta && periodo.desde <= periodo.hasta),
  })
}

export function useExcelListadoPasantias() {
  return useMutation({
    mutationFn: (filtros: FiltrosPasantias) => reportesPasantiasService.listado(filtros),
    onSuccess: ({ blob, nombre }) => guardarArchivo(blob, nombre),
    onError: notificar.alFallar('No se pudo generar el Excel del listado'),
  })
}

export function useExcelMinisterio() {
  return useMutation({
    mutationFn: (periodo: PeriodoPasantias) => reportesPasantiasService.ministerio(periodo),
    onSuccess: ({ blob, nombre }) => guardarArchivo(blob, nombre),
    onError: notificar.alFallar('No se pudo generar el Excel del Ministerio'),
  })
}
