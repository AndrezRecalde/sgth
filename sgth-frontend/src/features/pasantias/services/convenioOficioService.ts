import api from '@/lib/axios'
import { nombreDelArchivo } from '@/lib/archivo'
import type { ApiResponse } from '@/types/api'

/*
| El convenio individual y el oficio de aceptación (docs/diseno-pasantias.md,
| 6.9; anexos A y B, aprobados por la Procuraduría Síndica el 10-12-2026). Los
| genera Talento Humano con los datos de la pasantía: el convenio en PDF para
| firmarlo en papel, y el oficio como texto para Quipux y borrador en PDF.
*/

export type ConvenioYOficio = {
  oficio: {
    asunto: string
    /** Quien firmó el oficio de la institución educativa: se elige en Quipux. */
    destinatario: { nombre: string; cargo: string; institucion: string }
    /** Desde «De mi consideración» hasta la despedida, para pegar en Quipux. */
    texto: string
    numero_quipux: string | null
    /** Los datos que faltan: el texto lleva rayas en su lugar. */
    faltan: string[]
  }
  convenio: { faltan: string[] }
}

type Pdf = { blob: Blob; nombre: string }

const pdf = (url: string, porOmision: string): Promise<Pdf> =>
  api
    .get<Blob>(url, { responseType: 'blob' })
    .then((r) => ({ blob: r.data, nombre: nombreDelArchivo(r.headers?.['content-disposition']) ?? porOmision }))

export const convenioOficioService = {
  ver: (pasantiaId: number) =>
    api.get<ApiResponse<ConvenioYOficio>>(`/pasantias/${pasantiaId}/convenio-y-oficio`).then((r) => r.data.datos),

  convenio: (pasantiaId: number) => pdf(`/pasantias/${pasantiaId}/convenio-individual`, 'convenio-individual.pdf'),

  borradorOficio: (pasantiaId: number) =>
    pdf(`/pasantias/${pasantiaId}/oficio-aceptacion`, 'borrador-oficio-aceptacion.pdf'),
}
