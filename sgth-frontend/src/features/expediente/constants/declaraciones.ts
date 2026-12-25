import type { SemanticTone } from '@/config/design.tokens'
import type { EstadoDeclaracion, TipoDeclaracion } from '@/types/api'

export const TIPO_DECLARACION_LABELS: Record<TipoDeclaracion, string> = {
  inicio_gestion: 'Inicio de gestión',
  periodica:      'Periódica',
  fin_gestion:    'Fin de gestión',
}

export const TIPO_DECLARACION_OPTIONS: { value: TipoDeclaracion; label: string }[] = [
  { value: 'inicio_gestion', label: TIPO_DECLARACION_LABELS.inicio_gestion },
  { value: 'periodica',      label: TIPO_DECLARACION_LABELS.periodica },
  { value: 'fin_gestion',    label: TIPO_DECLARACION_LABELS.fin_gestion },
]

export const ESTADO_DECLARACION_LABELS: Record<EstadoDeclaracion, string> = {
  por_informar: 'Por informar',
  en_archivo:   'En archivo',
  informada:    'Informada',
}

export const TONO_ESTADO_DECLARACION: Record<EstadoDeclaracion, SemanticTone> = {
  por_informar: 'warning',
  en_archivo:   'info',
  informada:    'success',
}

export const ESTADO_DECLARACION_OPTIONS: { value: EstadoDeclaracion; label: string }[] = [
  { value: 'por_informar', label: ESTADO_DECLARACION_LABELS.por_informar },
  { value: 'en_archivo',   label: ESTADO_DECLARACION_LABELS.en_archivo },
  { value: 'informada',    label: ESTADO_DECLARACION_LABELS.informada },
]
