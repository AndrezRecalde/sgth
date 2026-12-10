import api from '@/lib/axios'
import type { ApiResponse, components } from '@/types/api'

const BASE = '/autoservicio/mis-documentos-identidad'

export type PedidoDocumento = components['schemas']['PedidoDocumentoResource']

/** El pedido de una campaña; sin campaña es la cédula que se ofrece por D2. */
export type PedidoDeCampana = PedidoDocumento & { campana: NonNullable<PedidoDocumento['campana']> }

export const esDeCampana = (p: PedidoDocumento): p is PedidoDeCampana => p.campana !== null
export type EntregaDocumentoPropia = components['schemas']['EntregaDocumentoResource']
export type MiDocumentoIdentidad = components['schemas']['MiDocumentoIdentidadResource']

export interface MisDocumentosIdentidad {
  pedidos:  PedidoDocumento[]
  entregas: EntregaDocumentoPropia[]
  vigentes: MiDocumentoIdentidad[]
}

/** Lo que mide la guía de captura de cada foto; solo informa (regla 13). */
export interface MedidaCaptura {
  ancho:     number
  alto:      number
  nitidez:   number
  advertida: boolean
}

/** Lo que viaja al entregar (EntregarDocumentoIdentidadRequest). */
export interface EnvioDocumentoIdentidad {
  tipo_documento:     'cedula_identidad' | 'papeleta_votacion'
  archivo:            File
  reverso?:           File | null
  fecha_vencimiento?: string
  tipo_certificado?:  string
  numero_documento?:  string | null
  medidas?:           { archivo?: MedidaCaptura | null; reverso?: MedidaCaptura | null }
}

/**
 * La cédula y la papeleta de «Mi perfil», desde el autoservicio: el backend
 * sabe de quién son por la sesión (docs/diseno-actualizacion-documentos-identidad.md, 6).
 */
export const misDocumentosIdentidadService = {
  listar: () =>
    api.get<ApiResponse<MisDocumentosIdentidad>>(BASE)
      .then((r) => r.data.datos ?? { pedidos: [], entregas: [], vigentes: [] }),

  entregar: (envio: EnvioDocumentoIdentidad) => {
    const datos = new FormData()
    datos.append('tipo_documento', envio.tipo_documento)
    datos.append('archivo', envio.archivo)
    if (envio.reverso) datos.append('reverso', envio.reverso)
    if (envio.fecha_vencimiento) datos.append('fecha_vencimiento', envio.fecha_vencimiento)
    if (envio.tipo_certificado) datos.append('tipo_certificado', envio.tipo_certificado)
    if (envio.numero_documento) datos.append('numero_documento', envio.numero_documento)
    for (const [cara, medida] of Object.entries(envio.medidas ?? {})) {
      if (!medida) continue
      datos.append(`medidas_captura[${cara}][ancho]`, String(medida.ancho))
      datos.append(`medidas_captura[${cara}][alto]`, String(medida.alto))
      datos.append(`medidas_captura[${cara}][nitidez]`, medida.nitidez.toFixed(2))
      datos.append(`medidas_captura[${cara}][advertida]`, medida.advertida ? '1' : '0')
    }

    // La instancia de axios fija JSON: sin esto el archivo no llega.
    return api
      .post<ApiResponse<EntregaDocumentoPropia>>(`${BASE}/entregas`, datos, {
        headers: { 'Content-Type': 'multipart/form-data' },
      })
      .then((r) => r.data)
  },

  /** Solo la que espera a Talento Humano: no se borra, queda retirada. */
  retirar: (id: number) =>
    api.post<ApiResponse<EntregaDocumentoPropia>>(`${BASE}/entregas/${id}/retirar`).then((r) => r.data),

  archivo: (id: number, cara: 'archivo' | 'reverso') =>
    api.get<Blob>(`${BASE}/entregas/${id}/${cara}`, { responseType: 'blob' }).then((r) => r.data),

  descargar: (documentoId: number) =>
    api.get<Blob>(`${BASE}/documentos/${documentoId}/descargar`, { responseType: 'blob' }).then((r) => r.data),
}
