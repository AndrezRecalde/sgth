import api from '@/lib/axios'
import type { ApiResponse } from '@/types/api'
import type { EstudianteData, PracticaData } from '../schemas/pasantia.schema'
import type {
  FiltrosPasantias, Pasante, PasanteEncontrado, Pasantia, PasantiaFila, TutorPosible,
} from './tiposPasantia'

type MetaPaginada = { total: number; pagina_actual: number }

const URL = '/pasantias'
export const POR_PAGINA = 15

/** Las pasantías y sus estudiantes (`PasantiaController`, docs/diseno-pasantias.md, 6.4). */
export const pasantiasService = {
  listar: (filtros: FiltrosPasantias, page: number) =>
    api.get<ApiResponse<PasantiaFila[], MetaPaginada>>(URL, { params: { ...filtros, page, per_page: POR_PAGINA } })
      .then((r) => ({ data: r.data.datos ?? [], total: r.data.meta?.total ?? 0 })),

  ver: (id: number) => api.get<ApiResponse<Pasantia>>(`${URL}/${id}`).then((r) => r.data.datos),

  buscarPasante: (numeroDocumento: string) =>
    api.get<ApiResponse<PasanteEncontrado>>(`${URL}/pasantes/buscar`, { params: { numero_documento: numeroDocumento } })
      .then((r) => r.data.datos),

  registrar: (pasante: EstudianteData, practica: PracticaData) =>
    api.post<ApiResponse<Pasantia>>(URL, { pasante, ...practica }).then((r) => r.data.datos),

  corregir: (id: number, practica: PracticaData) =>
    api.put<ApiResponse<Pasantia>>(`${URL}/${id}`, practica).then((r) => r.data.datos),

  /** Los datos del estudiante; el documento no cambia. */
  corregirPasante: (id: number, pasante: Omit<EstudianteData, 'tipo_documento' | 'numero_documento'>) =>
    api.put<ApiResponse<Pasante>>(`${URL}/pasantes/${id}`, { pasante }).then((r) => r.data.datos),

  tutores: (id: number) => api.get<ApiResponse<TutorPosible[]>>(`${URL}/${id}/tutores`).then((r) => r.data.datos),

  designarTutor: (id: number, tutorServidorId: number) =>
    api.patch<ApiResponse<Pasantia>>(`${URL}/${id}/tutor`, { tutor_servidor_id: tutorServidorId }).then((r) => r.data.datos),

  ampliar: (id: number, datos: { fecha_fin_prevista: string; motivo: string }) =>
    api.post<ApiResponse<Pasantia>>(`${URL}/${id}/ampliar`, datos).then((r) => r.data.datos),

  anular: (id: number, motivo: string) =>
    api.post<ApiResponse<Pasantia>>(`${URL}/${id}/anular`, { motivo }).then((r) => r.data.datos),

  /** La salida del IESS se avisa después del último día: también cerrada o terminada. */
  salidaIess: (id: number, iess_salida: string) =>
    api.patch<ApiResponse<Pasantia>>(`${URL}/${id}/iess-salida`, { iess_salida }).then((r) => r.data.datos),
}

/** Los archivos de la pasantía, en el disco privado del backend. */
export const documentosPasantiaService = {
  subir: (pasantiaId: number, datos: { tipo: string; archivo: File; observacion?: string | null }) => {
    const form = new FormData()
    form.append('tipo', datos.tipo)
    form.append('archivo', datos.archivo)
    if (datos.observacion) form.append('observacion', datos.observacion)

    return api.post<ApiResponse<{ id: number }>>(`${URL}/${pasantiaId}/documentos`, form, {
      headers: { 'Content-Type': 'multipart/form-data' },
    }).then((r) => r.data)
  },

  descargar: (pasantiaId: number, documentoId: number) =>
    api.get<Blob>(`${URL}/${pasantiaId}/documentos/${documentoId}`, { responseType: 'blob' }).then((r) => r.data),

  quitar: (pasantiaId: number, documentoId: number) =>
    api.delete<ApiResponse<null>>(`${URL}/${pasantiaId}/documentos/${documentoId}`).then((r) => r.data),
}
