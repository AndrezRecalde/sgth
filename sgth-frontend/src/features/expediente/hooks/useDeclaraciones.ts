import { keepPreviousData, useQuery } from '@tanstack/react-query'
import type { TipoDeclaracion } from '@/types/api'
import { declaracionService, type FiltrosDeclaraciones } from '../services/declaracionService'

/*
| Todas las claves cuelgan de `declaraciones`: guardar una desde el expediente
| cambia también la lista de todos y la revisión del archivo, y al revés.
*/
export const CLAVE_DECLARACIONES = 'declaraciones'

/** Las de un servidor, en su expediente. */
export function useDeclaraciones(servidorId: number | null) {
  return useQuery({
    queryKey: [CLAVE_DECLARACIONES, servidorId],
    queryFn:  () => declaracionService.listar(servidorId!),
    enabled:  servidorId !== null,
    staleTime: 1000 * 60 * 5,
  })
}

/** Las de todos los servidores, filtradas y paginadas. */
export function useTodasLasDeclaraciones(filtros: FiltrosDeclaraciones, page: number) {
  return useQuery({
    queryKey: [CLAVE_DECLARACIONES, 'todas', filtros, page],
    queryFn:  () => declaracionService.todas(filtros, page),
    placeholderData: keepPreviousData,
  })
}

/** Cuántas hay de cada tipo. No depende del filtro del tipo. */
export function useResumenDeDeclaraciones({ desde, hasta, vinculo, estado, buscar }: FiltrosDeclaraciones) {
  const filtros = { desde, hasta, vinculo, estado, buscar }

  return useQuery({
    queryKey: [CLAVE_DECLARACIONES, 'resumen', filtros],
    queryFn:  () => declaracionService.resumen(filtros),
    placeholderData: keepPreviousData,
  })
}

/** Las filas del archivo para la Contraloría, con sus avisos. Solo se piden con su ventana abierta. */
export function useRevisionDelArchivo(hasta: string | null, abierto: boolean) {
  return useQuery({
    queryKey: [CLAVE_DECLARACIONES, 'revision', hasta],
    queryFn:  () => declaracionService.revision(hasta!),
    enabled:  abierto && hasta !== null,
  })
}

/** Quién debería tener una declaración de ese mes y no la tiene. Solo se pide con su pestaña a la vista. */
export function useDeclaracionesPorPresentar(mes: string, activa: boolean) {
  return useQuery({
    queryKey: [CLAVE_DECLARACIONES, 'por-presentar', mes],
    queryFn:  () => declaracionService.porPresentar(mes),
    enabled:  activa,
  })
}

/** Con qué vínculo se informaría una declaración de ese tipo y fecha. */
export function useVinculosDeDeclaracion(servidorId: number | undefined, tipo: TipoDeclaracion, fecha: string) {
  return useQuery({
    queryKey: [CLAVE_DECLARACIONES, 'vinculos', servidorId, tipo, fecha],
    queryFn:  () => declaracionService.vinculos(servidorId!, tipo, fecha),
    // Sin los datos anteriores mientras carga: serían los vínculos de otro.
    enabled:  servidorId !== undefined && fecha !== '',
  })
}
