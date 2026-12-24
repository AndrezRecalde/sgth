import api from '@/lib/axios'
import { nombreDelArchivo } from '@/lib/archivo'
import type {
  ApiResponse, DeclaracionExportParams, DeclaracionInformada, DeclaracionJuramentada,
  ResumenDeDeclaraciones, TipoDeclaracion, TipoNombramiento, VinculosDeDeclaracion,
} from '@/types/api'
import type { DeclaracionFormData } from '../schemas/declaracion.schema'

/** Los filtros de la pantalla de todos los servidores. */
export type FiltrosDeclaraciones = {
  desde?: string
  hasta?: string
  tipo?: TipoDeclaracion
  vinculo?: TipoNombramiento
  buscar?: string
}

export type RangoDelArchivo = { desde: string; hasta: string }

const TODAS = '/expediente/declaraciones-juramentadas'

const base = (servidorId: number) =>
  `/expediente/servidores/${servidorId}/declaraciones-juramentadas`

/**
 * La declaración viaja como multipart porque puede llevar el PDF escaneado.
 * PHP no lee el cuerpo multipart de un PUT, así que la edición va por POST
 * con `_method=PUT`, que Laravel enruta al mismo `update`.
 */
function comoFormData(data: DeclaracionFormData, metodo?: 'PUT'): FormData {
  const fd = new FormData()
  fd.append('tipo_declaracion', data.tipo_declaracion)
  fd.append('fecha_declaracion', data.fecha_declaracion)
  fd.append('codigo_barras', data.codigo_barras)
  // Vacíos cuando son `null`, para que la edición también pueda quitarlos.
  fd.append('contrato_id', data.contrato_id === null ? '' : String(data.contrato_id))
  fd.append('persona_expuesta', data.persona_expuesta === null ? '' : data.persona_expuesta === 'si' ? '1' : '0')
  if (data.documento) fd.append('documento', data.documento)
  if (metodo) fd.append('_method', metodo)
  return fd
}

export const declaracionService = {
  listar: (servidorId: number) =>
    api
      .get<ApiResponse<DeclaracionJuramentada[]>>(base(servidorId))
      .then((r) => r.data.datos ?? []),

  crear: (servidorId: number, data: DeclaracionFormData) =>
    api
      .post<ApiResponse<DeclaracionJuramentada>>(base(servidorId), comoFormData(data))
      .then((r) => r.data.datos),

  editar: (servidorId: number, id: number, data: DeclaracionFormData) =>
    api
      .post<ApiResponse<DeclaracionJuramentada>>(
        `${base(servidorId)}/${id}`,
        comoFormData(data, 'PUT'),
      )
      .then((r) => r.data.datos),

  eliminar: (servidorId: number, id: number) =>
    api.delete<ApiResponse<void>>(`${base(servidorId)}/${id}`).then((r) => r.data),

  /** Con qué vínculo se informaría, y los otros que tiene el servidor. */
  vinculos: (servidorId: number, tipo: TipoDeclaracion, fecha: string) =>
    api
      .get<ApiResponse<VinculosDeDeclaracion>>(`${base(servidorId)}/vinculos`, {
        params: { tipo_declaracion: tipo, fecha_declaracion: fecha },
      })
      .then((r) => r.data.datos),

  /** El PDF escaneado de una declaración. */
  documento: (servidorId: number, id: number) =>
    api
      .get<Blob>(`${base(servidorId)}/${id}/documento`, { responseType: 'blob' })
      .then((r) => r.data),

  /**
   * Archivo para la Contraloría de las declaraciones de un rango. Si no hay
   * ninguna, el backend responde JSON en vez del archivo: se devuelve `null`.
   */
  exportar: (servidorId: number, params: DeclaracionExportParams) =>
    api
      .get<Blob>(`${base(servidorId)}/exportar`, { params, responseType: 'blob' })
      .then((r) => (r.data.type.includes('json') ? null : r.data)),

  // ── Las de todos los servidores (docs/diseno-declaraciones-juramentadas.md) ──

  todas: (filtros: FiltrosDeclaraciones, page: number) =>
    api
      .get<ApiResponse<DeclaracionInformada[], { total: number }>>(TODAS, {
        params: { ...filtros, page, per_page: 15 },
      })
      .then((r) => ({ data: r.data.datos ?? [], total: r.data.meta?.total ?? 0 })),

  resumen: (filtros: FiltrosDeclaraciones) =>
    api.get<ApiResponse<ResumenDeDeclaraciones>>(`${TODAS}/resumen`, { params: filtros }).then((r) => r.data.datos),

  /** Las filas que llevaría el archivo, con lo que conviene revisar antes. */
  revision: (rango: RangoDelArchivo) =>
    api
      .get<ApiResponse<DeclaracionInformada[]>>(`${TODAS}/revision`, { params: rango })
      .then((r) => r.data.datos ?? []),

  /** El .txt para la Contraloría, sin las filas que se dejan fuera. */
  archivo: (rango: RangoDelArchivo, excluidas: number[]) =>
    api
      .get<Blob>(`${TODAS}/archivo`, { params: { ...rango, excluidas }, responseType: 'blob' })
      .then((r) => ({ blob: r.data, nombre: nombreDelArchivo(r.headers?.['content-disposition']) })),
}
