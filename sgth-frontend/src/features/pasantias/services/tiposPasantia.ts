import type { ModalidadPasantia } from './modalidadesService'

/*
| Los tipos de las pasantías (docs/diseno-pasantias.md, 6.3 y 6.4). Los
| recursos del backend se resuelven a mano en el controlador, así que el
| OpenAPI no los describe: se escriben aquí, como los de los convenios.
*/

/** Se guarda el estado; la situación de una registrada sale de las fechas. */
export type SituacionPasantia = 'por_iniciar' | 'en_curso' | 'por_cerrar' | 'finalizada' | 'terminada' | 'anulada'
export type EstadoPasantia = 'registrada' | 'finalizada' | 'terminada' | 'anulada'

export type TipoDocumentoPasantia =
  | 'oficio_institucion' | 'cedula' | 'matricula' | 'convenio_individual' | 'oficio_aceptacion'
  | 'aviso_entrada_iess' | 'aviso_salida_iess' | 'hoja_asistencia' | 'evaluacion_institucion' | 'otro'

export type Genero = 'masculino' | 'femenino' | 'otro'
export type TipoDiscapacidad = 'fisica' | 'sensorial' | 'intelectual' | 'psicosocial' | 'visceral' | 'multiple'
export type AutoidentificacionEtnica = 'indigena' | 'mestizo' | 'montubio' | 'afroecuatoriano' | 'blanco' | 'otro'

/** El estudiante: la persona, una sola vez por documento. No es un servidor. */
export type Pasante = {
  id: number
  tipo_documento: 'cedula' | 'pasaporte'
  numero_documento: string
  nombres: string
  apellidos: string
  nombre_completo: string
  genero: Genero
  fecha_nacimiento: string
  correo: string | null
  telefono: string | null
  contacto_emergencia_nombre: string | null
  contacto_emergencia_parentesco: string | null
  contacto_emergencia_telefono: string | null
  tiene_discapacidad: boolean
  tipo_discapacidad: TipoDiscapacidad | null
  tipo_discapacidad_etiqueta: string | null
  porcentaje_discapacidad: number | null
  autoidentificacion_etnica: AutoidentificacionEtnica | null
  autoidentificacion_etnica_etiqueta: string | null
  representante_nombre: string | null
  representante_documento: string | null
  representante_parentesco: string | null
  representante_telefono: string | null
  /**
   * El inicio de su primera pasantía no anulada. Si entonces era menor de
   * edad, lleva a su representante en todas (revisión del #761).
   */
  primer_inicio: string | null
}

/** Una fila del listado. */
export type PasantiaFila = {
  id: number
  pasante: { id: number; numero_documento: string; nombre_completo: string }
  modalidad: ModalidadPasantia
  modalidad_etiqueta: string
  institucion: string | null
  institucion_siglas: string | null
  carrera: string
  unidad: string | null
  /** Solo el nombre del servidor. */
  tutor: string | null
  fecha_inicio: string
  fecha_fin_prevista: string
  estado: EstadoPasantia
  situacion: SituacionPasantia
  situacion_etiqueta: string
}

export type DocumentoPasantia = {
  id: number
  tipo: TipoDocumentoPasantia
  tipo_etiqueta: string
  nombre: string
  observacion: string | null
  subido_en: string | null
}

/** La ficha completa. */
export type Pasantia = Omit<PasantiaFila, 'pasante'> & {
  pasante: Pasante
  es_pagada: boolean
  institucion_educativa_id: number
  convenio_id: number | null
  convenio_numero: string | null
  oficio_institucion_numero: string
  oficio_institucion_fecha: string
  oficio_institucion_firmante: string
  oficio_institucion_cargo: string
  nivel: string | null
  tutor_academico_nombre: string | null
  tutor_academico_correo: string | null
  tutor_academico_telefono: string | null
  unidad_administrativa_id: number
  tutor_servidor_id: number | null
  /** Vacía: es el jefe que puso el sistema al registrar. */
  tutor_designado_en: string | null
  oficio_aceptacion_quipux: string | null
  /** Días ISO: 1 = lunes … 7 = domingo. */
  dias_jornada: number[]
  hora_entrada: string
  hora_salida: string
  horas_diarias: number
  horas_semanales: number
  horas_requeridas: number | null
  actividades_planificadas: string
  reconocimiento_mensual: number | null
  certificacion_presupuestaria: string | null
  iess_entrada: string | null
  iess_salida: string | null
  /** El día que se fue, si terminó antes; el previsto, si se cerró. */
  fecha_fin_real: string | null
  motivo_terminacion: MotivoTerminacion | null
  motivo_terminacion_etiqueta: string | null
  detalle_terminacion: string | null
  cerrada_en: string | null
  cerrada_por: string | null
  motivo_anulacion: string | null
  anulada_en: string | null
  documentos: DocumentoPasantia[]
  /** Los de la lista de Talento Humano que todavía no se suben. */
  documentos_faltantes: { tipo: TipoDocumentoPasantia; etiqueta: string }[]
  /** Lo que conviene revisar y no impide guardar. */
  advertencias: string[]
}

/** Lo que se sabe de un documento antes de registrar. */
export type PasanteEncontrado = {
  pasante: Pasante | null
  /** El nombre, si es de un servidor con vínculo vigente: no se registra. */
  servidor: string | null
  pasantias: PasantiaFila[]
}

export type TutorPosible = { id: number; nombre: string; unidad: string | null }

export type FiltrosPasantias = {
  buscar?: string
  situacion?: SituacionPasantia
  modalidad?: ModalidadPasantia
  institucion_educativa_id?: number
  unidad_administrativa_id?: number
}

// ── El seguimiento (PR 3, docs/diseno-pasantias.md, 6.5) ──────────

export type Falta = 'justificada' | 'injustificada'

/** Lo anotado en un día: otras horas o la falta. */
export type Excepcion = { horas: number | null; falta: Falta | null }

/** Un día del mes dentro del período, con lo que vale. */
export type DiaDelMes = {
  fecha: string
  /** ISO: 1 = lunes … 7 = domingo. */
  dia: number
  /** Del horario y no feriado: cuenta como asistido salvo que se anote otra cosa. */
  programado: boolean
  feriado: boolean
  futuro: boolean
  /** Lo que vale no es lo del horario: se anotó. */
  excepcion: boolean
  horas: number | null
  falta: Falta | null
}

export type MesAsistencia = {
  /** `YYYY-MM`. */
  mes: string
  etiqueta: string
  /** Los días del mes dentro de la pasantía. */
  desde: string
  hasta: string
  /** Ya terminó: se puede confirmar. */
  confirmable: boolean
  /** Confirmado en todos sus días del horario. */
  confirmado: boolean
  /** Se confirmó, pero una ampliación del plazo le agregó días del horario que nadie confirmó. */
  incompleto: boolean
  /** El último día que cubrió la confirmación, si la hubo. */
  confirmado_hasta: string | null
  /**
   * Ningún día del horario cae en él: no se pide, aunque se puede confirmar
   * si hubo jornada diferenciada (segunda revisión del #764).
   */
  sin_jornada: boolean
  /** Terminó y nadie lo confirmó, o quedó incompleto. */
  pendiente: boolean
  confirmado_por: string | null
  confirmado_en: string | null
  actividades: string | null
  /** La hoja de control escaneada que lo respalda. */
  hoja: { id: number; nombre: string } | null
  dias: DiaDelMes[]
  horas_total: number
  dias_programados: number
  dias_asistidos: number
  faltas_justificadas: number
  faltas_injustificadas: number
}

/** El avance: la regla de `AsistenciaPasantia`, la misma del cierre. */
export type ResumenAsistencia = {
  horas: number
  horas_requeridas: number | null
  dias_programados: number
  dias_asistidos: number
  faltas_justificadas: number
  faltas_injustificadas: number
  /** Sobre los meses confirmados; vacío si todavía no hay ninguno. */
  porcentaje: number | null
  minimo: number
  alcanza_minimo: boolean | null
  meses_total: number
  meses_confirmados: number
  meses_pendientes: number
}

export type Asistencia = {
  resumen: ResumenAsistencia
  meses: MesAsistencia[]
  /** Las horas de un día de la jornada: las que vale un día del horario. */
  horas_diarias: number
  /** Si quien mira puede confirmar: el tutor o Talento Humano, mientras esté registrada. */
  editable: boolean
}

/** Lo que se envía al confirmar un mes. */
export type MesAConfirmar = {
  excepciones: Record<string, Excepcion>
  actividades: string | null
  archivo: File | null
}

/** Una pasantía como la ven el tutor y el jefe: sin los datos personales del estudiante. */
export type PasantiaPortal = {
  id: number
  estudiante: string
  modalidad_etiqueta: string
  institucion: string | null
  carrera: string
  unidad: string | null
  tutor_servidor_id: number | null
  tutor: string | null
  /** Dejó la institución: ya no entra, y en «Mi equipo» se pide otro (segunda revisión del #764). */
  tutor_sin_vinculo: boolean
  fecha_inicio: string
  fecha_fin_prevista: string
  /** El día que se fue, si terminó antes de tiempo. */
  fecha_fin_real: string | null
  dias_jornada: number[]
  hora_entrada: string
  hora_salida: string
  situacion: SituacionPasantia
  situacion_etiqueta: string
  avance: ResumenAsistencia
  /** Desde diez días antes del fin, hasta que el tutor la registre. */
  evaluacion_pendiente: boolean
  /** Solo en el detalle. */
  actividades_planificadas?: string
  nivel?: string | null
  tutor_academico_nombre?: string | null
  tutor_academico_correo?: string | null
  tutor_academico_telefono?: string | null
}

// ── La evaluación, el cierre y la terminación (PR 4, docs/diseno-pasantias.md, 6.6 y 6.7) ──

export type MotivoTerminacion = 'renuncia' | 'pedido_institucion' | 'abandono' | 'incumplimiento' | 'terminacion_convenio' | 'otro'
export type ResultadoEvaluacion = 'favorable' | 'no_favorable'

export type EvaluacionPasantia = {
  criterios: { clave: string; etiqueta: string; valor: number }[]
  /** Sobre 100. */
  puntaje: number
  resultado: ResultadoEvaluacion
  resultado_etiqueta: string
  fortalezas: string | null
  por_mejorar: string | null
  evaluador: string | null
  evaluado_en: string | null
}

export type DatosEvaluacion = {
  evaluacion: EvaluacionPasantia | null
  criterios: { clave: string; etiqueta: string }[]
  /** Se registra desde diez días antes del fin. */
  abre_el: string
  habilitada: boolean
  /** Si quien mira la puede registrar: el tutor o Talento Humano. */
  editable: boolean
}

export type EvaluacionAGuardar = {
  criterios: Record<string, number>
  resultado: ResultadoEvaluacion
  fortalezas: string | null
  por_mejorar: string | null
}

/** Lo que impide cerrar y lo que conviene saber antes. */
export type RevisionCierre = {
  puede_cerrar: boolean
  bloqueos: string[]
  avisos: string[]
  /** Lo que se entregará: con menos del 80 %, la constancia de horas. */
  documento: 'certificado' | 'constancia'
  resumen: ResumenAsistencia
}
