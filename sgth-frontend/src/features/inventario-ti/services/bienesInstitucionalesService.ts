import api from '@/lib/axios'
import { nombreDelArchivo } from '@/lib/archivo'
import type { ApiResponse, BienInstitucional, DetalleBienInstitucional, OpcionesBienesInstitucionales } from '@/types/api'

const URL = '/inventario/bienes-institucionales'

type MetaPaginada = { total: number; pagina_actual: number }

/**
 * Los filtros de la consulta. `sin_custodio` va como 1: el backend lo lee como
 * booleano.
 */
export interface FiltrosBienesInstitucionales {
  codigo?: string
  servidor?: string
  unidad?: string
  ubicacion_id?: number
  categoria_id?: number
  sin_custodio?: 1
}

/**
 * «Bienes institucionales»: todos los bienes de Olympo, solo en consulta. Los
 * administra Activos Fijos y Bodega allá.
 */
export const bienesInstitucionalesService = {
  listar: (filtros: FiltrosBienesInstitucionales, page: number) =>
    api.get<ApiResponse<BienInstitucional[], MetaPaginada>>(URL, { params: { ...filtros, page } })
      .then((r) => ({ data: r.data.datos ?? [], total: r.data.meta?.total ?? 0 })),

  filtros: () =>
    api.get<ApiResponse<OpcionesBienesInstitucionales>>(`${URL}/filtros`).then((r) => r.data.datos),

  ver: (id: number) =>
    api.get<ApiResponse<DetalleBienInstitucional>>(`${URL}/${id}`).then((r) => r.data.datos),

  /** Lo filtrado en Excel, con el nombre que le pone el backend («bienes-institucionales_2026-12-02.xlsx»). */
  excel: (filtros: FiltrosBienesInstitucionales) => api
    .get<Blob>(`${URL}/excel`, { params: filtros, responseType: 'blob' })
    .then((r) => ({ blob: r.data, nombre: nombreDelArchivo(r.headers?.['content-disposition']) })),
}
