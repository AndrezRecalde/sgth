import api from '@/lib/axios'
import type {
  ApiResponse,
  AvanceCampanaDocumentos,
  CampanaDocumentos,
  DocumentoDeIdentidad,
  VistaPreviaCampana,
} from '@/types/api'
import type { RegimenServidor } from '@/lib/regimen'

const BASE = '/expediente/campanas-documentos'

/** Lo que se manda al crear o cambiar una campaña (GuardarCampanaDocumentosRequest). */
export interface CampanaDocumentosPayload {
  nombre:          string
  instrucciones:   string | null
  tipos_documento: DocumentoDeIdentidad[]
  alcance:         { unidades: number[]; regimenes: RegimenServidor[] }
  abre_el:         string
  cierra_el:       string
}

/**
 * Las campañas con que Talento Humano pide la cédula y la papeleta a los
 * servidores (docs/diseno-actualizacion-documentos-identidad.md, 7.2). Solo
 * admin-uath (`gestionar-campanas-documentos`).
 */
export const campanasDocumentosService = {
  /** Todas, de la que abre más tarde a la más vieja, con su resumen. */
  listar: () =>
    api.get<ApiResponse<CampanaDocumentos[]>>(BASE).then((r) => r.data.datos ?? []),

  crear: (datos: CampanaDocumentosPayload) =>
    api.post<ApiResponse<CampanaDocumentos>>(BASE, datos).then((r) => r.data),

  actualizar: (id: number, datos: CampanaDocumentosPayload) =>
    api.put<ApiResponse<CampanaDocumentos>>(`${BASE}/${id}`, datos).then((r) => r.data),

  eliminar: (id: number) =>
    api.delete<ApiResponse<null>>(`${BASE}/${id}`).then((r) => r.data),

  prorrogar: (id: number, cierraEl: string) =>
    api.post<ApiResponse<CampanaDocumentos>>(`${BASE}/${id}/prorrogar`, { cierra_el: cierraEl }).then((r) => r.data),

  cerrar: (id: number) =>
    api.post<ApiResponse<CampanaDocumentos>>(`${BASE}/${id}/cerrar`).then((r) => r.data),

  /** La campaña y cómo va; el avance es null mientras está programada. */
  avance: (id: number) =>
    api.get<ApiResponse<{ campana: CampanaDocumentos; avance: AvanceCampanaDocumentos | null }>>(`${BASE}/${id}/avance`)
      .then((r) => r.data.datos),

  /** A cuántos alcanzaría, cuántos sin cuenta y con qué se cruza, mientras se llena el formulario. */
  vistaPrevia: (datos: Partial<CampanaDocumentosPayload> & { excepto_id?: number | null }) =>
    api.post<ApiResponse<VistaPreviaCampana>>(`${BASE}/vista-previa`, datos).then((r) => r.data.datos),

  /** Quienes no entregaron todo, en Excel. */
  excel: (id: number) =>
    api.get<Blob>(`${BASE}/${id}/excel`, { responseType: 'blob' }).then((r) => r.data),
}
