import api from '@/lib/axios'
import type { ApiResponse } from '@/types/api'

export type TipoInstitucionEducativa = 'universidad' | 'escuela_politecnica' | 'instituto_superior' | 'colegio'

/** Una universidad, escuela politécnica, instituto o colegio del catálogo. */
export type InstitucionEducativa = {
  id: number
  nombre: string
  siglas: string | null
  tipo: TipoInstitucionEducativa
  tipo_etiqueta: string
  /** «Ecuador» en las nacionales. */
  pais: string
  /** Como la UNIR: lleva su país y no un cantón. */
  extranjera: boolean
  canton_id: number | null
  canton: string | null
  provincia_id: number | null
  provincia: string | null
  /** La desactivada no se ofrece al registrar un convenio. */
  activa: boolean
  convenios_count: number
}

export type InstitucionEducativaData = {
  nombre: string
  siglas?: string | null
  tipo: TipoInstitucionEducativa
  /** Sin él, Ecuador. */
  pais?: string
  canton_id?: number | null
  activa?: boolean
}

export type FiltrosInstituciones = {
  buscar?: string
  tipo?: TipoInstitucionEducativa
  /** `true`: solo las que se ofrecen al registrar. */
  activa?: boolean
}

const URL = '/pasantias/instituciones'

export const institucionesService = {
  /** Todas, sin páginas: son decenas. */
  listar: (filtros: FiltrosInstituciones = {}) =>
    api
      .get<ApiResponse<InstitucionEducativa[]>>(URL, {
        // Laravel lee `1`/`0` como booleano; `true` en texto no lo acepta.
        params: { ...filtros, activa: filtros.activa === undefined ? undefined : Number(filtros.activa) },
      })
      .then((r) => r.data.datos),

  guardar: (data: InstitucionEducativaData, id?: number) =>
    (id
      ? api.put<ApiResponse<InstitucionEducativa>>(`${URL}/${id}`, data)
      : api.post<ApiResponse<InstitucionEducativa>>(URL, data)
    ).then((r) => r.data.datos),
}
