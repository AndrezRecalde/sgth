import api from '@/lib/axios'
import type { ApiResponse } from '@/types/api'

/** Cómo llega un estudiante al GADPE (docs/diseno-pasantias.md, 6.2). */
export type ModalidadPasantia = 'pasantia' | 'practica_laboral' | 'servicio_comunitario' | 'practica_bachillerato'

/** Una modalidad y si la institución la recibe hoy. */
export type Modalidad = {
  id: number
  modalidad: ModalidadPasantia
  etiqueta: string
  descripcion: string
  /** Solo la del Ministerio del Trabajo lleva reconocimiento económico e IESS. */
  es_pagada: boolean
  activa: boolean
}

const URL = '/pasantias/modalidades'

export const modalidadesService = {
  listar: () => api.get<ApiResponse<Modalidad[]>>(URL).then((r) => r.data.datos),

  cambiar: (id: number, activa: boolean) =>
    api.patch<ApiResponse<Modalidad>>(`${URL}/${id}`, { activa }).then((r) => r.data),
}
