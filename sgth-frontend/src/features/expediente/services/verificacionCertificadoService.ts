import api from '@/lib/axios'
import type { ApiResponse } from '@/types/api'

/**
 * Lo que la página pública puede enseñar de un certificado. La cédula llega
 * enmascarada y la remuneración no llega nunca: lo decide el backend, ver
 * `VerificacionCertificadoController`. `tipo` dice si es el laboral o el de
 * una pasantía (docs/diseno-pasantias.md, 6.7), que no vence ni enseña la
 * evaluación.
 */
interface DatosComunes {
  codigo:          string
  documento:       string
  nombre_completo: string | null
  cedula:          string | null
  unidad:          string | null
  emitido_en:      string
  firmante:        string | null
  firmante_cargo:  string | null
}

export interface CertificadoLaboralVerificado extends DatosComunes {
  tipo:           'laboral'
  puesto:         string | null
  anios_servicio: number | null
  vence_en:       string
  vigente:        boolean
}

export interface CertificadoPasantiaVerificado extends DatosComunes {
  tipo:      'pasantia'
  /** El estudiante puede ser extranjero: entonces `cedula` es su pasaporte. */
  tipo_documento: 'cedula' | 'pasaporte'
  modalidad: string | null
  desde:     string | null
  hasta:     string | null
  horas:     number | null
}

export type CertificadoVerificado = CertificadoLaboralVerificado | CertificadoPasantiaVerificado

export const verificacionCertificadoService = {
  verificar: (codigo: string) =>
    api
      .get<ApiResponse<CertificadoVerificado>>(`/certificados/verificar/${codigo}`)
      .then((r) => r.data.datos),
}
