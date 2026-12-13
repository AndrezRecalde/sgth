import type { SemanticTone } from '@/config/design.tokens'
import { PAISES } from '@/lib/paises'
import type { SituacionConvenio } from '../services/conveniosService'
import type { TipoInstitucionEducativa } from '../services/institucionesService'
import type {
  AutoidentificacionEtnica, Genero, MotivoTerminacion, SituacionPasantia, TipoDiscapacidad, TipoDocumentoPasantia,
} from '../services/tiposPasantia'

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

/** Las sugerencias para el país de una institución extranjera: se puede escribir otro. */
export const PAISES_EXTRANJEROS = PAISES.filter((p) => p !== 'Ecuador')

export const OPCIONES_TIPO_INSTITUCION: { value: TipoInstitucionEducativa; label: string }[] = [
  { value: 'universidad',         label: 'Universidad' },
  { value: 'escuela_politecnica', label: 'Escuela politécnica' },
  { value: 'instituto_superior',  label: 'Instituto superior' },
  { value: 'colegio',             label: 'Colegio' },
]

/** El tono de cada situación de una pasantía: por cerrar espera algo de Talento Humano. */
export const TONO_SITUACION_PASANTIA: Record<SituacionPasantia, SemanticTone> = {
  por_iniciar: 'info',
  en_curso:    'success',
  por_cerrar:  'warning',
  finalizada:  'neutral',
  terminada:   'neutral',
  anulada:     'danger',
}

export const OPCIONES_SITUACION_PASANTIA: { value: SituacionPasantia; label: string }[] = [
  { value: 'en_curso',    label: 'En curso' },
  { value: 'por_iniciar', label: 'Por iniciar' },
  { value: 'por_cerrar',  label: 'Por cerrar' },
  { value: 'finalizada',  label: 'Finalizada' },
  { value: 'terminada',   label: 'Terminada antes de tiempo' },
  { value: 'anulada',     label: 'Anulada' },
]

export const OPCIONES_TIPO_DOCUMENTO: { value: 'cedula' | 'pasaporte'; label: string }[] = [
  { value: 'cedula',    label: 'Cédula' },
  { value: 'pasaporte', label: 'Pasaporte' },
]

export const OPCIONES_GENERO: { value: Genero; label: string }[] = [
  { value: 'femenino',  label: 'Femenino' },
  { value: 'masculino', label: 'Masculino' },
  { value: 'otro',      label: 'Otro' },
]

/** Las mismas del cuestionario psicosocial; el expediente del servidor no tiene el dato. */
export const OPCIONES_ETNIA: { value: AutoidentificacionEtnica; label: string }[] = [
  { value: 'mestizo',         label: 'Mestizo/a' },
  { value: 'afroecuatoriano', label: 'Afroecuatoriano/a' },
  { value: 'indigena',        label: 'Indígena' },
  { value: 'montubio',        label: 'Montubio/a' },
  { value: 'blanco',          label: 'Blanco/a' },
  { value: 'otro',            label: 'Otro' },
]

export const OPCIONES_TIPO_DISCAPACIDAD: { value: TipoDiscapacidad; label: string }[] = [
  { value: 'fisica',      label: 'Física' },
  { value: 'sensorial',   label: 'Sensorial' },
  { value: 'intelectual', label: 'Intelectual' },
  { value: 'psicosocial', label: 'Psicosocial o mental' },
  { value: 'visceral',    label: 'Visceral u orgánica' },
  { value: 'multiple',    label: 'Múltiple' },
]

/** Días ISO, como los guarda el backend. */
export const DIAS_SEMANA: { value: number; corto: string; label: string }[] = [
  { value: 1, corto: 'Lun', label: 'Lunes' },
  { value: 2, corto: 'Mar', label: 'Martes' },
  { value: 3, corto: 'Mié', label: 'Miércoles' },
  { value: 4, corto: 'Jue', label: 'Jueves' },
  { value: 5, corto: 'Vie', label: 'Viernes' },
  { value: 6, corto: 'Sáb', label: 'Sábado' },
  { value: 7, corto: 'Dom', label: 'Domingo' },
]

export const OPCIONES_TIPO_DOCUMENTO_PASANTIA: { value: TipoDocumentoPasantia; label: string }[] = [
  { value: 'oficio_institucion',     label: 'Oficio de la institución educativa' },
  { value: 'cedula',                 label: 'Copia de la cédula' },
  { value: 'matricula',              label: 'Certificado de matrícula' },
  { value: 'convenio_individual',    label: 'Convenio individual firmado' },
  { value: 'oficio_aceptacion',      label: 'Oficio de aceptación firmado' },
  { value: 'aviso_entrada_iess',     label: 'Aviso de entrada al IESS' },
  { value: 'aviso_salida_iess',      label: 'Aviso de salida del IESS' },
  { value: 'hoja_asistencia',        label: 'Hoja de control de asistencia' },
  { value: 'evaluacion_institucion', label: 'Evaluación de la institución educativa' },
  { value: 'otro',                   label: 'Otro' },
]

export const OPCIONES_MOTIVO_TERMINACION: { value: MotivoTerminacion; label: string }[] = [
  { value: 'renuncia',             label: 'Renuncia del estudiante' },
  { value: 'pedido_institucion',   label: 'Pedido de la institución educativa' },
  { value: 'abandono',             label: 'Abandono' },
  { value: 'incumplimiento',       label: 'Incumplimiento' },
  { value: 'terminacion_convenio', label: 'Terminación del convenio' },
  { value: 'otro',                 label: 'Otro' },
]
