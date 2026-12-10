import api from '@/lib/axios'
import { nombreDelArchivo } from '@/lib/archivo'
import type { ApiResponse } from '@/types/api'
import type { TipoCertificadoPasantia } from './certificadoService'
import type { SituacionPasantia } from './tiposPasantia'

/*
| El enlace personal del estudiante (docs/diseno-pasantias.md, 9.1). Talento
| Humano lo genera, lo cambia por otro o lo anula; el estudiante lo abre sin
| cuenta para ver su avance y, al cerrar, bajar su certificado o su constancia.
*/

export type EnlaceEstudiante = {
  /** Sin enlace vigente, todo llega en `null`. */
  url: string | null
  generado_en: string | null
  generado_por: string | null
}

/** `incompleto`: se confirmó, pero una ampliación le agregó días que nadie confirmó. */
export type EstadoMesEstudiante = 'confirmado' | 'incompleto' | 'por_confirmar' | 'en_curso' | 'por_venir'

export type MesEstudiante = {
  mes: string
  etiqueta: string
  estado: EstadoMesEstudiante
  /** Las cifras, solo de lo confirmado. */
  horas: number | null
  dias_asistidos: number | null
  faltas_justificadas: number | null
  faltas_injustificadas: number | null
}

/** Lo que ve el estudiante: nada de la evaluación ni de los documentos internos. */
export type AvanceEstudiante = {
  nombre_completo: string
  modalidad: string
  institucion: string | null
  carrera: string | null
  nivel: string | null
  unidad: string | null
  tutor: string | null
  desde: string
  hasta: string
  horario: string
  situacion: SituacionPasantia
  situacion_etiqueta: string
  horas: number
  horas_requeridas: number | null
  porcentaje: number | null
  minimo: number
  meses_total: number
  meses_confirmados: number
  meses: MesEstudiante[]
  /** La última emisión: reemplaza a las anteriores. */
  documento: { tipo: TipoCertificadoPasantia; titulo: string; codigo: string; emitido_en: string } | null
  /** Lo que le toca y Talento Humano todavía no emite. */
  documento_por_emitir: string | null
}

const publica = (codigo: string) => `/pasantias/estudiante/${encodeURIComponent(codigo)}`

export const enlaceEstudianteService = {
  ver: (pasantiaId: number) =>
    api.get<ApiResponse<EnlaceEstudiante>>(`/pasantias/${pasantiaId}/enlace`).then((r) => r.data.datos),

  generar: (pasantiaId: number) =>
    api.post<ApiResponse<EnlaceEstudiante>>(`/pasantias/${pasantiaId}/enlace`).then((r) => r.data),

  anular: (pasantiaId: number) =>
    api.delete<ApiResponse<EnlaceEstudiante>>(`/pasantias/${pasantiaId}/enlace`).then((r) => r.data),

  avance: (codigo: string) =>
    api.get<ApiResponse<AvanceEstudiante>>(publica(codigo)).then((r) => r.data.datos),

  /** El PDF, con el nombre que le pone el backend. */
  documento: (codigo: string) =>
    api
      .get<Blob>(`${publica(codigo)}/documento`, { responseType: 'blob' })
      .then((r) => ({ blob: r.data, nombre: nombreDelArchivo(r.headers?.['content-disposition']) ?? 'documento-pasantia.pdf' })),
}
