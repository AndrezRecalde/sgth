import { estudianteSchema, practicaSchema } from '../schemas/pasantia.schema'

/*
| Los tres pasos del registro (docs/diseno-pasantias.md, 6.4): el estudiante,
| de dónde viene y su práctica en el GADPE. Un error del backend puede caer en
| cualquiera: se vuelve al paso que lo tiene.
*/

export const CAMPOS_ESTUDIANTE = Object.keys(estudianteSchema.shape).map((campo) => `pasante.${campo}`)

export const CAMPOS_PRACTICA = [
  'modalidad', 'institucion_educativa_id', 'convenio_id',
  'oficio_institucion_numero', 'oficio_institucion_fecha', 'oficio_institucion_firmante', 'oficio_institucion_cargo',
  'carrera', 'nivel', 'tutor_academico_nombre', 'tutor_academico_correo', 'tutor_academico_telefono',
] as const

const PRACTICA: readonly string[] = CAMPOS_PRACTICA

export const CAMPOS_JORNADA = Object.keys(practicaSchema.shape).filter((campo) => !PRACTICA.includes(campo))

/** Todos, para llevar los errores del backend a su campo. */
export const CAMPOS_REGISTRO = [...CAMPOS_ESTUDIANTE, ...CAMPOS_PRACTICA, ...CAMPOS_JORNADA]

/** El primer paso que tiene alguno de esos campos con error. */
export function pasoConError(campos: string[]): number | null {
  if (campos.some((c) => c.startsWith('pasante'))) return 0
  if (campos.some((c) => PRACTICA.includes(c))) return 1
  if (campos.length) return 2

  return null
}
