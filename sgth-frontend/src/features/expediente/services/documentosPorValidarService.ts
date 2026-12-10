import api from '@/lib/axios'
import type { ApiResponse, DocumentoDeIdentidad, EntregaDocumento } from '@/types/api'

const BASE = '/expediente/documentos-por-validar'

export interface FiltrosDocumentosPorValidar {
  campana_id?:     number | null
  tipo_documento?: DocumentoDeIdentidad | null
  /** Incluye las unidades que dependen de ella. */
  unidad_id?:      number | null
  /** Las de un servidor: el enlace del aviso de su expediente. */
  servidor_id?:    number | null
}

/**
 * La bandeja «Documentos por validar» de Talento Humano
 * (docs/diseno-actualizacion-documentos-identidad.md, 7.3): la cédula y la
 * papeleta que los servidores entregan desde el Portal. Validar es archivar en
 * el expediente (`cargar-documentos`).
 */
export const documentosPorValidarService = {
  /** Las que esperan, de la más vieja a la más nueva. */
  listar: (filtros: FiltrosDocumentosPorValidar) =>
    api.get<ApiResponse<EntregaDocumento[]>>(BASE, {
      params: {
        campana_id:     filtros.campana_id ?? undefined,
        tipo_documento: filtros.tipo_documento ?? undefined,
        unidad_id:      filtros.unidad_id ?? undefined,
        servidor_id:    filtros.servidor_id ?? undefined,
      },
    }).then((r) => r.data.datos ?? []),

  validar: (id: number) =>
    api.post<ApiResponse<EntregaDocumento>>(`${BASE}/${id}/validar`).then((r) => r.data),

  rechazar: (id: number, motivo: string) =>
    api.post<ApiResponse<EntregaDocumento>>(`${BASE}/${id}/rechazar`, { motivo }).then((r) => r.data),

  /** Una cara, para el visor. Queda en la bitácora quién la abrió (T5). */
  archivo: (id: number, cara: 'archivo' | 'reverso') =>
    api.get<Blob>(`${BASE}/${id}/${cara}`, { responseType: 'blob' }).then((r) => r.data),
}
