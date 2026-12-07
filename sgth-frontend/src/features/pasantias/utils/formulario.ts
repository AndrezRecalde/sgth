import type { EstudianteData, PracticaData } from '../schemas/pasantia.schema'
import type { Pasante, Pasantia } from '../services/tiposPasantia'

/**
 * Un estudiante vacío: el registro arranca con cédula y sin discapacidad; el
 * género, sin elegir. Lleva todas las claves: al buscar otro documento el
 * bloque vuelve a esto, y React Hook Form solo repinta las casillas de las
 * claves que recibe. Sin ellas, el correo o el representante del estudiante
 * anterior seguían en pantalla (revisión del #761).
 */
export const ESTUDIANTE_VACIO: Partial<EstudianteData> = {
  tipo_documento: 'cedula',
  numero_documento: '',
  nombres: '',
  apellidos: '',
  genero: undefined,
  fecha_nacimiento: '',
  correo: null,
  telefono: null,
  contacto_emergencia_nombre: null,
  contacto_emergencia_parentesco: null,
  contacto_emergencia_telefono: null,
  tiene_discapacidad: false,
  tipo_discapacidad: null,
  porcentaje_discapacidad: null,
  autoidentificacion_etnica: null,
  representante_nombre: null,
  representante_documento: null,
  representante_parentesco: null,
  representante_telefono: null,
}

/** Los datos de un estudiante que ya vino, para llenar o corregir el formulario. */
export function datosDelEstudiante(p: Pasante): EstudianteData {
  return {
    tipo_documento: p.tipo_documento,
    numero_documento: p.numero_documento,
    nombres: p.nombres,
    apellidos: p.apellidos,
    genero: p.genero,
    fecha_nacimiento: p.fecha_nacimiento,
    correo: p.correo,
    telefono: p.telefono,
    contacto_emergencia_nombre: p.contacto_emergencia_nombre,
    contacto_emergencia_parentesco: p.contacto_emergencia_parentesco,
    contacto_emergencia_telefono: p.contacto_emergencia_telefono,
    tiene_discapacidad: p.tiene_discapacidad,
    tipo_discapacidad: p.tipo_discapacidad,
    porcentaje_discapacidad: p.porcentaje_discapacidad,
    autoidentificacion_etnica: p.autoidentificacion_etnica,
    representante_nombre: p.representante_nombre,
    representante_documento: p.representante_documento,
    representante_parentesco: p.representante_parentesco,
    representante_telefono: p.representante_telefono,
  }
}

/** Los datos de la práctica, para corregirla. */
export function datosDeLaPractica(p: Pasantia): PracticaData {
  return {
    modalidad: p.modalidad,
    institucion_educativa_id: p.institucion_educativa_id,
    convenio_id: p.convenio_id,
    oficio_institucion_numero: p.oficio_institucion_numero,
    oficio_institucion_fecha: p.oficio_institucion_fecha,
    oficio_institucion_firmante: p.oficio_institucion_firmante,
    oficio_institucion_cargo: p.oficio_institucion_cargo,
    carrera: p.carrera,
    nivel: p.nivel,
    tutor_academico_nombre: p.tutor_academico_nombre,
    tutor_academico_correo: p.tutor_academico_correo,
    tutor_academico_telefono: p.tutor_academico_telefono,
    unidad_administrativa_id: p.unidad_administrativa_id,
    oficio_aceptacion_quipux: p.oficio_aceptacion_quipux,
    fecha_inicio: p.fecha_inicio,
    fecha_fin_prevista: p.fecha_fin_prevista,
    dias_jornada: p.dias_jornada,
    hora_entrada: p.hora_entrada,
    hora_salida: p.hora_salida,
    horas_requeridas: p.horas_requeridas,
    actividades_planificadas: p.actividades_planificadas,
    reconocimiento_mensual: p.reconocimiento_mensual,
    certificacion_presupuestaria: p.certificacion_presupuestaria,
    iess_entrada: p.iess_entrada,
    iess_salida: p.iess_salida,
  }
}
