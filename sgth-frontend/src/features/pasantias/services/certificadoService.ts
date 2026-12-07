import api from '@/lib/axios'
import { nombreDelArchivo } from '@/lib/archivo'
import type { ApiResponse } from '@/types/api'

/*
| El certificado de culminación y la constancia de horas
| (docs/diseno-pasantias.md, 6.7). Los emite Talento Humano; cada emisión lleva
| su código, que se comprueba en la página pública de verificación.
*/

export type TipoCertificadoPasantia = 'certificado' | 'constancia'

export type EmisionCertificado = {
  id: number
  codigo: string
  tipo: TipoCertificadoPasantia
  titulo: string
  emitido_en: string
  emitido_por: string | null
  firmante_nombre: string | null
  firmante_cargo: string | null
  horas: number
  url_verificacion: string
}

export type DatosCertificado = {
  /** Lo que corresponde emitir hoy; sin documento, `motivo` dice por qué. */
  tipo: TipoCertificadoPasantia | null
  titulo: string | null
  motivo: string
  /** Las de la última emisión, las anotadas mes a mes o las del plan. */
  actividades_sugeridas: string
  /**
   * Quien dirige Talento Humano hoy, según el organigrama. Sin nadie, `nombre`
   * es null, `motivo` dice por qué y no se puede emitir.
   */
  firmante: { nombre: string | null; cargo: string; motivo: string | null }
  /** La última primero. */
  emisiones: EmisionCertificado[]
}

export const certificadoService = {
  ver: (pasantiaId: number) =>
    api.get<ApiResponse<DatosCertificado>>(`/pasantias/${pasantiaId}/certificado`).then((r) => r.data.datos),

  emitir: (pasantiaId: number, actividades: string) =>
    api
      .post<ApiResponse<{ emision: EmisionCertificado }>>(`/pasantias/${pasantiaId}/certificado`, { actividades })
      .then((r) => r.data.datos.emision),

  /** El PDF, con el nombre que le pone el backend. */
  descargar: (pasantiaId: number, emision: EmisionCertificado) =>
    api
      .get<Blob>(`/pasantias/${pasantiaId}/certificado/${emision.id}`, { responseType: 'blob' })
      .then((r) => ({ blob: r.data, nombre: nombreDelArchivo(r.headers?.['content-disposition']) ?? `${emision.codigo}.pdf` })),
}
