import api from '@/lib/axios'
import type { ApiResponse, PaginatedResponse } from '@/types/api'
import type { EstadoSolicitudAccion, SolicitudAccion } from '@/features/portal/services/misSolicitudesService'

const URL = '/expediente/solicitudes-accion'

export type FiltrosSolicitudesAccion = {
  estado?: EstadoSolicitudAccion | null
  page?: number
  per_page?: number
}

/**
 * Una página de solicitudes, con la cuenta de las renuncias que ya se tienen
 * por aceptadas en todas: el aviso no puede contarlas en la página.
 */
export type PaginaDeSolicitudes = PaginatedResponse<SolicitudAccion> & { renunciasAceptadasPorElPlazo: number }

/** Las solicitudes del portal, del lado de Talento Humano (fase 6.3b). */
export const solicitudesAccionService = {
  listar: (filtros: FiltrosSolicitudesAccion = {}): Promise<PaginaDeSolicitudes> =>
    api
      .get<ApiResponse<PaginatedResponse<SolicitudAccion>, { renuncias_aceptadas_por_el_plazo: number }>>(URL, {
        params: { ...filtros, estado: filtros.estado || undefined },
      })
      .then((r) => ({
        ...r.data.datos,
        renunciasAceptadasPorElPlazo: r.data.meta?.renuncias_aceptadas_por_el_plazo ?? 0,
      })),

  preparar: (id: number) =>
    api.post<ApiResponse<SolicitudAccion>>(`${URL}/${id}/preparar`).then((r) => r.data.datos),

  rechazar: (id: number, motivo: string) =>
    api.post<ApiResponse<SolicitudAccion>>(`${URL}/${id}/rechazar`, { motivo }).then((r) => r.data.datos),

  documento: (id: number) => api.get<Blob>(`${URL}/${id}/documento`, { responseType: 'blob' }).then((r) => r.data),
}
