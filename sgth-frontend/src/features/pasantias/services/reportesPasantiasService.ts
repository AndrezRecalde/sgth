import api from '@/lib/axios'
import { nombreDelArchivo } from '@/lib/archivo'
import type { ApiResponse } from '@/types/api'
import type { ModalidadPasantia } from './modalidadesService'
import type { FiltrosPasantias } from './tiposPasantia'

/*
| Los reportes de pasantías (docs/diseno-pasantias.md, 6.10 y anexo C): las
| tarjetas del listado, su Excel, el Excel para el Ministerio del Trabajo y
| los indicadores. Ninguno cuenta las anuladas, salvo el Excel del listado,
| que trae lo mismo que la pantalla.
*/

export type TarjetasPasantias = {
  en_curso: number
  por_iniciar: number
  por_cerrar: number
  sin_tutor: number
  convenios_por_vencer: number
}

/** Un período y, si se eligen, las modalidades; sin ninguna, todas. */
export type PeriodoPasantias = { desde: string; hasta: string; modalidades: ModalidadPasantia[] }

export type GrupoIndicador = {
  clave: 'modalidad' | 'institucion' | 'unidad' | 'carrera' | 'genero' | 'discapacidad' | 'etnia'
  titulo: string
  /** De más a menos estudiantes. */
  filas: { etiqueta: string; total: number }[]
}

export type IndicadoresPasantias = {
  desde: string
  hasta: string
  pasantias: number
  /** Cada estudiante cuenta una vez, aunque haya hecho dos pasantías en el período. */
  estudiantes: number
  grupos: GrupoIndicador[]
}

const URL = '/pasantias/reportes'

const excel = (ruta: string, params: object, porOmision: string) =>
  api
    .get<Blob>(`${URL}/${ruta}`, { params, responseType: 'blob' })
    .then((r) => ({ blob: r.data, nombre: nombreDelArchivo(r.headers?.['content-disposition']) ?? porOmision }))

export const reportesPasantiasService = {
  tarjetas: () => api.get<ApiResponse<TarjetasPasantias>>(`${URL}/tarjetas`).then((r) => r.data.datos),

  /** El listado con los filtros de la pantalla, sin paginar. */
  listado: (filtros: FiltrosPasantias) => excel('listado', filtros, 'pasantias.xlsx'),

  /** El del anexo C: las hojas «Pasantes» y «Resumen». */
  ministerio: (periodo: PeriodoPasantias) => excel('ministerio', periodo, 'pasantes.xlsx'),

  indicadores: (periodo: PeriodoPasantias) =>
    api.get<ApiResponse<IndicadoresPasantias>>(`${URL}/indicadores`, { params: periodo }).then((r) => r.data.datos),
}
