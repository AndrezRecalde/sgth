import { z } from 'zod/v4'

/*
| El registro de una pasantía (docs/diseno-pasantias.md, 6.4): el estudiante y
| su práctica. Lo que depende de otras filas —el convenio que rige, las
| pasantías que se cruzan, el mínimo del reconocimiento con el salario básico
| del año— lo comprueba el backend, y cada error vuelve a su campo.
*/

const opcional = (max: number) => z.string().trim().max(max).nullish()
const requerido = (mensaje: string, max: number) => z.string({ message: mensaje }).trim().min(1, mensaje).max(max)
const hora = (mensaje: string) => z.string({ message: mensaje }).regex(/^\d{2}:\d{2}$/, mensaje)
const correo = z
  .string()
  .trim()
  .max(150)
  .refine((v) => !v || /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v), 'Escriba un correo válido')
  .nullish()

export const estudianteSchema = z
  .object({
    tipo_documento: z.enum(['cedula', 'pasaporte']),
    numero_documento: requerido('Escriba el número de documento', 20),
    nombres: requerido('Escriba los nombres', 150),
    apellidos: requerido('Escriba los apellidos', 150),
    genero: z.enum(['masculino', 'femenino', 'otro'], { message: 'Elija el género' }),
    fecha_nacimiento: requerido('Elija la fecha de nacimiento', 10),
    correo,
    telefono: opcional(30),
    contacto_emergencia_nombre: opcional(200),
    contacto_emergencia_parentesco: opcional(60),
    contacto_emergencia_telefono: opcional(30),
    tiene_discapacidad: z.boolean(),
    tipo_discapacidad: z.enum(['fisica', 'sensorial', 'intelectual', 'psicosocial', 'visceral', 'multiple']).nullish(),
    porcentaje_discapacidad: z.number().int().min(1, 'De 1 a 100').max(100, 'De 1 a 100').nullish(),
    autoidentificacion_etnica: z.enum(['indigena', 'mestizo', 'montubio', 'afroecuatoriano', 'blanco', 'otro']).nullish(),
    representante_nombre: opcional(200),
    representante_documento: opcional(20),
    representante_parentesco: opcional(60),
    representante_telefono: opcional(30),
  })
  .superRefine((v, ctx) => {
    if (v.tipo_documento === 'cedula' && v.numero_documento && !/^\d{10}$/.test(v.numero_documento.trim())) {
      ctx.addIssue({ code: 'custom', path: ['numero_documento'], message: 'La cédula tiene 10 dígitos' })
    }
    if (v.tiene_discapacidad && !v.tipo_discapacidad) {
      ctx.addIssue({ code: 'custom', path: ['tipo_discapacidad'], message: 'Elija el tipo de discapacidad' })
    }
    if (v.tiene_discapacidad && !v.porcentaje_discapacidad) {
      ctx.addIssue({ code: 'custom', path: ['porcentaje_discapacidad'], message: 'Escriba el porcentaje del carné' })
    }
    // Con el nombre del representante, el resto de sus datos.
    if (v.representante_nombre?.trim()) {
      for (const campo of ['representante_documento', 'representante_parentesco', 'representante_telefono'] as const) {
        if (!v[campo]?.trim()) ctx.addIssue({ code: 'custom', path: [campo], message: 'Complete los datos del representante' })
      }
    }
  })

export type EstudianteData = z.infer<typeof estudianteSchema>

const practicaBase = z.object({
  // La del Ministerio va al final a propósito: con la modalidad sin elegir, el
  // asterisco se calcula con la primera opción (lib/obligatorio.ts), y con ella
  // primero el convenio y el reconocimiento salían obligatorios antes de tiempo.
  modalidad: z.enum(['practica_laboral', 'servicio_comunitario', 'practica_bachillerato', 'pasantia'], {
    message: 'Elija la modalidad',
  }),
  institucion_educativa_id: z.number({ message: 'Elija la institución educativa' }),
  convenio_id: z.number().nullish(),
  oficio_institucion_numero: requerido('Escriba el número del oficio', 80),
  oficio_institucion_fecha: requerido('Elija la fecha del oficio', 10),
  oficio_institucion_firmante: requerido('Escriba quién firma el oficio', 200),
  oficio_institucion_cargo: requerido('Escriba su cargo', 200),
  carrera: requerido('Escriba la carrera', 200),
  nivel: opcional(80),
  tutor_academico_nombre: opcional(200),
  tutor_academico_correo: correo,
  tutor_academico_telefono: opcional(30),
  unidad_administrativa_id: z.number({ message: 'Elija la unidad' }),
  oficio_aceptacion_quipux: opcional(80),
  fecha_inicio: requerido('Elija la fecha de inicio', 10),
  fecha_fin_prevista: requerido('Elija la fecha de fin', 10),
  dias_jornada: z.array(z.number().int().min(1).max(7)).min(1, 'Marque al menos un día de la jornada'),
  hora_entrada: hora('Escriba la hora de entrada'),
  hora_salida: hora('Escriba la hora de salida'),
  horas_requeridas: z.number().int().min(1, 'Al menos 1').max(5000).nullish(),
  actividades_planificadas: requerido('Escriba las actividades planificadas', 4000),
  reconocimiento_mensual: z.number().min(0).max(99999).nullish(),
  certificacion_presupuestaria: opcional(80),
  iess_entrada: z.string().nullish(),
  iess_salida: z.string().nullish(),
})

type PracticaValores = z.infer<typeof practicaBase>

/** Las que dependen de otro campo: el asterisco las lee de aquí. */
function reglasDeLaPractica(v: PracticaValores, ctx: z.RefinementCtx) {
  if (v.fecha_inicio && v.fecha_fin_prevista && v.fecha_fin_prevista < v.fecha_inicio) {
    ctx.addIssue({ code: 'custom', path: ['fecha_fin_prevista'], message: 'No puede terminar antes de empezar' })
  }
  if (v.hora_entrada && v.hora_salida && v.hora_salida <= v.hora_entrada) {
    ctx.addIssue({ code: 'custom', path: ['hora_salida'], message: 'La salida va después de la entrada' })
  }
  // La del Ministerio del Trabajo se sustenta en un convenio y se paga (D3; diseño, 5.2).
  if (v.modalidad === 'pasantia' && !v.convenio_id) {
    ctx.addIssue({ code: 'custom', path: ['convenio_id'], message: 'La pasantía del Ministerio del Trabajo necesita un convenio vigente' })
  }
  if (v.modalidad === 'pasantia' && (v.reconocimiento_mensual === null || v.reconocimiento_mensual === undefined)) {
    ctx.addIssue({ code: 'custom', path: ['reconocimiento_mensual'], message: 'Escriba el reconocimiento mensual' })
  }
}

export const practicaSchema = practicaBase.superRefine(reglasDeLaPractica)
export type PracticaData = z.infer<typeof practicaSchema>

/** ¿Menor de edad ese día? Entonces se registra a su representante (diseño, 3.3). */
export function esMenorEn(fechaNacimiento: string | null | undefined, fecha: string | null | undefined): boolean {
  if (!fechaNacimiento || !fecha) return false
  const [anio, mes, dia] = fechaNacimiento.split('-').map(Number)

  return `${anio + 18}-${String(mes).padStart(2, '0')}-${String(dia).padStart(2, '0')}` > fecha
}

export const registroSchema = practicaBase.extend({ pasante: estudianteSchema }).superRefine((v, ctx) => {
  reglasDeLaPractica(v, ctx)
  if (esMenorEn(v.pasante.fecha_nacimiento, v.fecha_inicio) && !v.pasante.representante_nombre?.trim()) {
    ctx.addIssue({ code: 'custom', path: ['pasante', 'representante_nombre'], message: 'Es menor de edad al empezar: registre a su representante' })
  }
})

export type RegistroFormData = z.infer<typeof registroSchema>

/** Para corregir al estudiante: el mismo bloque, sin cambiar el documento. */
export const corregirEstudianteSchema = z.object({ pasante: estudianteSchema })
export type CorregirEstudianteFormData = z.infer<typeof corregirEstudianteSchema>

export const ampliarSchema = z.object({
  fecha_fin_prevista: requerido('Elija la nueva fecha de fin', 10),
  motivo: z.string().trim().min(5, 'Explique el motivo en unas palabras').max(1000),
})
export type AmpliarFormData = z.infer<typeof ampliarSchema>

export const subirDocumentoSchema = z.object({
  tipo: z.enum([
    'oficio_institucion', 'cedula', 'matricula', 'convenio_individual', 'oficio_aceptacion',
    'aviso_entrada_iess', 'aviso_salida_iess', 'hoja_asistencia', 'evaluacion_institucion', 'otro',
  ], { message: 'Elija qué documento es' }),
  archivo: z.instanceof(File, { message: 'Elija el archivo' }),
  observacion: opcional(500),
})
export type SubirDocumentoFormData = z.infer<typeof subirDocumentoSchema>

/** La evaluación final del tutor: cada criterio de 1 a 5 (docs/diseno-pasantias.md, 6.6). */
export const evaluacionSchema = z.object({
  criterios: z.record(z.string(), z.number({ message: 'Califique de 1 a 5' }).int().min(1, 'Califique de 1 a 5').max(5)),
  resultado: z.enum(['favorable', 'no_favorable'], { message: 'Elija el resultado' }),
  fortalezas: opcional(2000),
  por_mejorar: opcional(2000),
})
export type EvaluacionFormData = z.infer<typeof evaluacionSchema>

/** Terminar antes de tiempo: el día que se fue y el motivo (D7). */
export const terminarSchema = z.object({
  fecha_fin_real: requerido('Elija el día que dejó de asistir', 10),
  motivo: z.enum(['renuncia', 'pedido_institucion', 'abandono', 'incumplimiento', 'terminacion_convenio', 'otro'], {
    message: 'Elija el motivo',
  }),
  detalle: z.string().trim().min(5, 'Explique en unas palabras qué pasó').max(1000),
})
export type TerminarFormData = z.infer<typeof terminarSchema>

/** La salida del IESS, también con la pasantía cerrada o terminada. */
export const salidaIessSchema = z.object({
  iess_salida: requerido('Elija la fecha del aviso de salida', 10),
})
export type SalidaIessFormData = z.infer<typeof salidaIessSchema>

/** Emitir el certificado o la constancia: las actividades van impresas (6.7). */
export const emitirCertificadoSchema = z.object({
  actividades: z.string().trim().min(10, 'Escriba las actividades que realizó').max(3000, 'Hasta 3000 caracteres'),
})
export type EmitirCertificadoFormData = z.infer<typeof emitirCertificadoSchema>
