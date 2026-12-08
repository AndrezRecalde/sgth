import api from '@/lib/axios'
import type { ApiResponse } from '@/types/api'
import type { ModalidadPasantia } from './modalidadesService'

/** Sale de las fechas y de si se terminó antes; no se guarda. */
export type SituacionConvenio = 'por_iniciar' | 'vigente' | 'por_vencer' | 'vencido' | 'terminado'

/** Un convenio del GADPE con una institución educativa (docs/diseno-pasantias.md, 6.8). */
export type Convenio = {
  id: number
  institucion_educativa_id: number
  institucion: string | null
  institucion_siglas: string | null
  numero: string
  objeto: string | null
  modalidades: { modalidad: ModalidadPasantia; etiqueta: string }[]
  fecha_suscripcion: string | null
  vigente_desde: string
  /** Vacía: sin fecha de fin. */
  vigente_hasta: string | null
  administrador_servidor_id: number | null
  /** Solo el nombre de quien lo administra. */
  administrador: string | null
  observacion: string | null
  tiene_documento: boolean
  documento_nombre: string | null
  situacion: SituacionConvenio
  situacion_etiqueta: string
  /** Con él se puede recibir estudiantes hoy. */
  rige: boolean
  /**
   * Tiene terminación, aunque sea futura: ya no se corrige ni se vuelve a
   * terminar. La situación dice «vigente» hasta ese día (revisión del #758).
   */
  terminado: boolean
  terminado_en: string | null
  motivo_terminacion: string | null
}

export type ConvenioData = {
  institucion_educativa_id: number
  numero: string
  objeto?: string | null
  modalidades: ModalidadPasantia[]
  fecha_suscripcion?: string | null
  vigente_desde: string
  vigente_hasta?: string | null
  administrador_servidor_id?: number | null
  observacion?: string | null
  archivo?: File | null
}

export type FiltrosConvenios = {
  institucion_educativa_id?: number
  situacion?: SituacionConvenio
  buscar?: string
}

const URL = '/pasantias/convenios'

/** Por multipart, porque lleva el PDF. Los vacíos van como cadena: el backend los toma por nulos. */
function formulario(data: ConvenioData): FormData {
  const datos = new FormData()

  for (const [campo, valor] of Object.entries(data)) {
    if (campo === 'archivo' || campo === 'modalidades' || valor === undefined) continue
    datos.append(campo, valor === null ? '' : String(valor))
  }
  data.modalidades.forEach((m) => datos.append('modalidades[]', m))
  if (data.archivo) datos.append('archivo', data.archivo)

  return datos
}

// La instancia de axios fija JSON: sin esto el PDF llegaba como texto.
const multipart = { headers: { 'Content-Type': 'multipart/form-data' } }

export const conveniosService = {
  /** Todos, sin páginas: son decenas. Los más nuevos primero. */
  listar: (filtros: FiltrosConvenios = {}) =>
    api.get<ApiResponse<Convenio[]>>(URL, { params: filtros }).then((r) => r.data.datos),

  guardar: (data: ConvenioData, id?: number) =>
    api
      .post<ApiResponse<Convenio>>(id ? `${URL}/${id}` : URL, formulario(data), multipart)
      .then((r) => r.data.datos),

  terminar: (id: number, data: { terminado_en: string; motivo: string }) =>
    api.post<ApiResponse<Convenio>>(`${URL}/${id}/terminar`, data).then((r) => r.data.datos),

  descargar: (id: number) =>
    api.get(`${URL}/${id}/documento`, { responseType: 'blob' }).then((r) => r.data as Blob),
}
