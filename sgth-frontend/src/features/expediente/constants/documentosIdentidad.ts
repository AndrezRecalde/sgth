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

/**
 * Los motivos de rechazo frecuentes, para elegir con un clic (diseño, 4.5).
 * «No se lee» abre al servidor los ejemplos de la guía de captura.
 */
export const MOTIVOS_RECHAZO: Record<DocumentoDeIdentidad, string[]> = {
  cedula_identidad: [
    'No se lee',
    'Falta el reverso',
    'La cédula está caducada',
    'Los datos no coinciden con su ficha. Acérquese a Talento Humano',
  ],
  papeleta_votacion: [
    'No se lee',
    'No es del último proceso electoral',
    'Los datos no coinciden con su ficha. Acérquese a Talento Humano',
  ],
}

/** Lo que revisa Talento Humano antes de validar (diseño, 4.5; D4, D5). */
export const QUE_SE_REVISA: Record<DocumentoDeIdentidad, string[]> = {
  cedula_identidad: [
    'Que estén las dos caras y se lean.',
    'Que la fecha de caducidad sea la que trae la cédula.',
    'Que el número y los nombres sean los de la ficha.',
    'Que el estado civil coincida con la ficha. Si no coincide, corrija la ficha antes de validar.',
  ],
  papeleta_votacion: [
    'Que se lea y sea del proceso que indica la campaña.',
    'Que sea lo que dice: certificado de votación, de exención o pago de la multa.',
    'Que el número coincida, si lo escribió: al validar, reemplaza al de la ficha.',
  ],
}
