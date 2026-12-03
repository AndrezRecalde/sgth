import type { SemanticTone } from '@/config/design.tokens'
import type { SituacionConvenio } from '../services/conveniosService'
import type { TipoInstitucionEducativa } from '../services/institucionesService'

/** El tono de cada situación de un convenio (regla 06): vencer es esperar algo, vencido terminó mal. */
export const TONO_SITUACION_CONVENIO: Record<SituacionConvenio, SemanticTone> = {
  por_iniciar: 'info',
  vigente:     'success',
  por_vencer:  'warning',
  vencido:     'danger',
  terminado:   'neutral',
}

export const OPCIONES_SITUACION_CONVENIO: { value: SituacionConvenio; label: string }[] = [
  { value: 'vigente',     label: 'Vigente' },
  { value: 'por_vencer',  label: 'Por vencer' },
  { value: 'por_iniciar', label: 'Por iniciar' },
  { value: 'vencido',     label: 'Vencido' },
  { value: 'terminado',   label: 'Terminado' },
]

export const OPCIONES_TIPO_INSTITUCION: { value: TipoInstitucionEducativa; label: string }[] = [
  { value: 'universidad',         label: 'Universidad' },
  { value: 'escuela_politecnica', label: 'Escuela politécnica' },
  { value: 'instituto_superior',  label: 'Instituto superior' },
  { value: 'colegio',             label: 'Colegio' },
]
