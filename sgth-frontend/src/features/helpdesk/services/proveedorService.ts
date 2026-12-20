import api from '@/lib/axios'
import type { ApiResponse } from '@/types/api'
import type { Ticket } from './tipos'
import type { ContratoParaEscalar, EscalarAlProveedorData, VeredictoProveedorData } from './tiposProveedor'

const URL = '/helpdesk/tickets'

// Sin la cabecera multipart, axios toma el JSON por defecto del cliente y
// convierte el FormData en `{"informe":{}}`: el backend responde que no es un archivo.
const MULTIPART = { headers: { 'Content-Type': 'multipart/form-data' } }

/** Escalar un ticket al proveedor de un contrato (`EscalamientoProveedorController`, §4). */
export const proveedorService = {
  /** Los contratos para escalar, el del equipo primero; `bienId`, el equipo elegido si el ticket no tiene uno. */
  contratos: (id: number, bienId: number | null) =>
    api.get<ApiResponse<ContratoParaEscalar[]>>(`${URL}/${id}/proveedor/contratos`, { params: { bien_informatico_id: bienId ?? undefined } })
      .then((r) => r.data.datos ?? []),

  escalar: (id: number, data: EscalarAlProveedorData) =>
    api.post<ApiResponse<Ticket>>(`${URL}/${id}/proveedor/escalar`, data).then((r) => r.data.datos),

  recibir: (id: number) =>
    api.post<ApiResponse<Ticket>>(`${URL}/${id}/proveedor/recibir`).then((r) => r.data.datos),

  devolver: (id: number, motivo: string) =>
    api.post<ApiResponse<Ticket>>(`${URL}/${id}/proveedor/devolver`, { motivo }).then((r) => r.data.datos),

  veredicto: (id: number, { informe, ...campos }: VeredictoProveedorData) => {
    const form = new FormData()
    Object.entries(campos).forEach(([clave, valor]) => {
      if (valor !== null && valor !== '') form.append(clave, String(valor))
    })
    if (informe) form.append('informe', informe, informe.name)
    return api.post<ApiResponse<Ticket>>(`${URL}/${id}/proveedor/veredicto`, form, MULTIPART).then((r) => r.data.datos)
  },

  /** El requerimiento de atención técnica en PDF, para imprimir y firmar. */
  requerimiento: (id: number, escalamientoId: number) =>
    api.get<Blob>(`${URL}/${id}/proveedor/${escalamientoId}/requerimiento`, { responseType: 'blob' }).then((r) => r.data),

  /** El informe técnico que entregó el proveedor. */
  informe: (id: number, escalamientoId: number) =>
    api.get<Blob>(`${URL}/${id}/proveedor/${escalamientoId}/informe`, { responseType: 'blob' }).then((r) => r.data),
}
