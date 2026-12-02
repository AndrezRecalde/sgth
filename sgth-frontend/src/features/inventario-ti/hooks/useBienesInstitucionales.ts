import { keepPreviousData, useMutation, useQuery } from '@tanstack/react-query'
import { notificar } from '@/components/ui'
import { guardarArchivo } from '@/lib/archivo'
import { clavesInventario } from '../constants/claves'
import { bienesInstitucionalesService, type FiltrosBienesInstitucionales } from '../services/bienesInstitucionalesService'

/** Los bienes de Olympo, filtrados y paginados en el servidor, de 15 en 15. */
export function useBienesInstitucionales(filtros: FiltrosBienesInstitucionales, page: number) {
  return useQuery({
    queryKey: clavesInventario.institucionales.lista(filtros, page),
    queryFn: () => bienesInstitucionalesService.listar(filtros, page),
    placeholderData: keepPreviousData,
    staleTime: 1000 * 60,
  })
}

/** Las categorías, ubicaciones y unidades que tienen bienes. Cambian poco. */
export function useOpcionesBienesInstitucionales() {
  return useQuery({
    queryKey: clavesInventario.institucionales.filtros,
    queryFn: bienesInstitucionalesService.filtros,
    staleTime: 1000 * 60 * 10,
  })
}

/** Un bien con su historial de traspasos. Sin id, no consulta: el cajón está cerrado. */
export function useBienInstitucional(id: number | null) {
  return useQuery({
    queryKey: clavesInventario.institucionales.uno(id ?? 0),
    queryFn: () => bienesInstitucionalesService.ver(id ?? 0),
    enabled: id !== null,
    // Un 404 es definitivo: el bien se dio de baja.
    retry: false,
  })
}

/** Lo filtrado en Excel (D6): los mismos filtros de la tabla, sin paginar. */
export function useDescargarExcelBienesInstitucionales() {
  return useMutation({
    mutationFn: async (filtros: FiltrosBienesInstitucionales) => {
      const { blob, nombre } = await bienesInstitucionalesService.excel(filtros)
      guardarArchivo(blob, nombre ?? 'bienes-institucionales.xlsx')
    },
    onError: notificar.alFallar('No se pudo descargar el Excel de los bienes'),
  })
}
