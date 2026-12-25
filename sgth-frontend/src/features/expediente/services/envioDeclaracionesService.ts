import api from '@/lib/axios'
import { nombreDelArchivo } from '@/lib/archivo'
import type { ApiResponse, EnvioDeclaraciones } from '@/types/api'
import type { EnvioSubidoFormData } from '../schemas/envioSubido.schema'
import { TODAS } from './declaracionService'

export type RangoDelArchivo = { desde: string; hasta: string }

const ENVIOS = `${TODAS}/envios`

/** Los archivos para la Contraloría (docs/diseno-declaraciones-juramentadas.md, 4.4). */
export const envioDeclaracionesService = {
  listar: (page: number) =>
    api
      .get<ApiResponse<EnvioDeclaraciones[], { total: number }>>(ENVIOS, { params: { page } })
      .then((r) => ({ data: r.data.datos ?? [], total: r.data.meta?.total ?? 0 })),

  /** Lleva justo esas declaraciones: si alguna cambió entre tanto, el backend no lo genera. */
  generar: (rango: RangoDelArchivo, declaraciones: number[]) =>
    api.post<ApiResponse<EnvioDeclaraciones>>(ENVIOS, { ...rango, declaraciones }).then((r) => r.data.datos),

  /** El mismo archivo que se generó, con su nombre. */
  archivo: (id: number) =>
    api
      .get<Blob>(`${ENVIOS}/${id}/archivo`, { responseType: 'blob' })
      .then((r) => ({ blob: r.data, nombre: nombreDelArchivo(r.headers?.['content-disposition']) })),

  marcarSubido: (id: number, data: EnvioSubidoFormData) =>
    api
      .put<ApiResponse<EnvioDeclaraciones>>(`${ENVIOS}/${id}/subido`, { ...data, nota: data.nota || null })
      .then((r) => r.data.datos),

  quitarSubido: (id: number) =>
    api.delete<ApiResponse<EnvioDeclaraciones>>(`${ENVIOS}/${id}/subido`).then((r) => r.data.datos),

  descartar: (id: number) => api.delete<ApiResponse<null>>(`${ENVIOS}/${id}`).then((r) => r.data),
}
