import api from '@/lib/axios'
import type { ApiResponse } from '@/types/api'
import type { Asistencia, MesAConfirmar, PasantiaPortal, TutorPosible } from './tiposPasantia'

/**
 * El seguimiento de las pasantías (docs/diseno-pasantias.md, 6.5 y 6.12): la
 * asistencia, que comparten Talento Humano, el tutor y el jefe, y lo que el
 * Portal enseña a cada uno.
 */
export const asistenciaService = {
  ver: (pasantiaId: number) =>
    api.get<ApiResponse<Asistencia>>(`/pasantias/${pasantiaId}/asistencia`).then((r) => r.data.datos),

  /** Confirma un mes (`YYYY-MM`) con sus excepciones y, si va, la hoja escaneada. */
  confirmar: (pasantiaId: number, mes: string, datos: MesAConfirmar) => {
    const form = new FormData()
    form.append('excepciones', JSON.stringify(datos.excepciones))
    if (datos.actividades) form.append('actividades', datos.actividades)
    if (datos.archivo) form.append('archivo', datos.archivo)

    return api.post<ApiResponse<Asistencia>>(`/pasantias/${pasantiaId}/asistencia/${mes}`, form, {
      headers: { 'Content-Type': 'multipart/form-data' },
    }).then((r) => r.data.datos)
  },
}

/** «Mis pasantes»: las que el servidor tiene a su cargo como tutor. */
export const misPasantesService = {
  listar: () => api.get<ApiResponse<PasantiaPortal[]>>('/autoservicio/mis-pasantes').then((r) => r.data.datos),

  ver: (id: number) => api.get<ApiResponse<PasantiaPortal>>(`/autoservicio/mis-pasantes/${id}`).then((r) => r.data.datos),
}

/** Los estudiantes de la unidad que dirige, en «Mi equipo»: el jefe designa al tutor (D13). */
export const estudiantesDelEquipoService = {
  listar: () => api.get<ApiResponse<PasantiaPortal[]>>('/autoservicio/mi-equipo/estudiantes').then((r) => r.data.datos),

  tutores: (id: number) =>
    api.get<ApiResponse<TutorPosible[]>>(`/autoservicio/mi-equipo/estudiantes/${id}/tutores`).then((r) => r.data.datos),

  designarTutor: (id: number, tutorServidorId: number) =>
    api.patch<ApiResponse<PasantiaPortal>>(`/autoservicio/mi-equipo/estudiantes/${id}/tutor`, { tutor_servidor_id: tutorServidorId })
      .then((r) => r.data.datos),
}
