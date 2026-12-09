import type { SemanticTone } from '@/config/design.tokens'
import type { DocumentoDeIdentidad, EstadoCampanaDocumentos } from '@/types/api'

/**
 * La cédula y la papeleta que Talento Humano pide con una campaña
 * (docs/diseno-actualizacion-documentos-identidad.md). Espeja
 * `App\Enums\DocumentoDeIdentidad`.
 */
export const DOCUMENTO_IDENTIDAD_LABELS: Record<DocumentoDeIdentidad, string> = {
  cedula_identidad:  'Cédula de identidad',
  papeleta_votacion: 'Papeleta de votación',
}

export const OPCIONES_DOCUMENTO_IDENTIDAD = Object.entries(DOCUMENTO_IDENTIDAD_LABELS)
  .map(([value, label]) => ({ value, label }))

/** Abierta es lo que está en marcha; programada, lo que viene; cerrada, lo que pasó. */
export const TONO_ESTADO_CAMPANA: Record<EstadoCampanaDocumentos, SemanticTone> = {
  programada: 'info',
  abierta:    'success',
  cerrada:    'neutral',
}

/** Lo que sugiere el formulario; Talento Humano lo cambia (D9). */
export const DIAS_SUGERIDOS_CAMPANA = 30

export const esDocumentoIdentidad = (v: string): v is DocumentoDeIdentidad => v in DOCUMENTO_IDENTIDAD_LABELS
