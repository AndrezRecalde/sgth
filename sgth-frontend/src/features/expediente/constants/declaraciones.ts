import type { TipoDeclaracion } from '@/types/api'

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
