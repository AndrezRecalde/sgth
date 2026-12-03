import api from '@/lib/axios'
import type { ApiResponse } from '@/types/api'
import type { Asistencia, PasantiaPortal, SemanaAGuardar, TutorPosible } from './tiposPasantia'

/**
 * El seguimiento de las pasantías (docs/diseno-pasantias.md, 6.5 y 6.12): la
 * asistencia, que comparten Talento Humano, el tutor y el jefe, y lo que el
 * Portal enseña a cada uno.
 */
export const asistenciaService = {
  ver: (pasantiaId: number) =>
    api.get<ApiResponse<Asistencia>>(`/pasantias/${pasantiaId}/asistencia`).then((r) => r.data.datos),

  /** Una o varias semanas; todas o ninguna. */
  guardar: (pasantiaId: number, semanas: SemanaAGuardar[]) =>
    api.put<ApiResponse<Asistencia>>(`/pasantias/${pasantiaId}/asistencia`, { semanas }).then((r) => r.data.datos),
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
