import { describe, expect, it } from 'vitest'
import { esMenorEn, registroSchema } from './pasantia.schema'

/*
| El registro de una pasantía (docs/diseno-pasantias.md, 6.4): lo que el
| formulario comprueba antes de enviar. Revisión del #761 (2026-12-07): el
| esquema y sus reglas cruzadas no tenían pruebas.
*/

describe('esMenorEn', () => {
  it('es menor hasta la víspera de cumplir 18', () => {
    expect(esMenorEn('2008-12-20', '2026-12-19')).toBe(true)
    expect(esMenorEn('2008-12-20', '2026-12-20')).toBe(false)
  })

  it('quien nació un 29 de febrero cumple 18 el 1 de marzo, como en el backend', () => {
    expect(esMenorEn('2008-02-29', '2026-02-28')).toBe(true)
    expect(esMenorEn('2008-02-29', '2026-03-01')).toBe(false)
  })

  it('sin alguna de las dos fechas no lo da por menor', () => {
    expect(esMenorEn(null, '2026-12-07')).toBe(false)
    expect(esMenorEn('2008-12-20', '')).toBe(false)
    expect(esMenorEn('2008-12-20', undefined)).toBe(false)
  })
})

const ESTUDIANTE = {
  tipo_documento: 'cedula', numero_documento: '0801234567', nombres: 'María José', apellidos: 'Quiñónez Cortez',
  genero: 'femenino', fecha_nacimiento: '2003-05-20', tiene_discapacidad: false,
}

const PRACTICA = {
  modalidad: 'practica_laboral', institucion_educativa_id: 1, convenio_id: null,
  oficio_institucion_numero: 'UTP-FCI-2026-0450', oficio_institucion_fecha: '2026-11-25',
  oficio_institucion_firmante: 'Carlos Mina', oficio_institucion_cargo: 'Decano', carrera: 'Ingeniería en Sistemas',
  unidad_administrativa_id: 2, fecha_inicio: '2026-12-07', fecha_fin_prevista: '2027-02-26',
  dias_jornada: [1, 2, 3, 4, 5], hora_entrada: '08:00', hora_salida: '14:00', actividades_planificadas: 'Apoyo en procesos.',
}

/** Los errores por campo, con la ruta escrita como la usa el formulario. */
function errores(practica: Record<string, unknown> = {}, estudiante: Record<string, unknown> = {}) {
  const resultado = registroSchema.safeParse({ ...PRACTICA, ...practica, pasante: { ...ESTUDIANTE, ...estudiante } })

  return resultado.success ? {} : Object.fromEntries(resultado.error.issues.map((i) => [i.path.join('.'), i.message]))
}

describe('registroSchema', () => {
  it('una práctica completa pasa', () => {
    expect(errores()).toEqual({})
  })

  it('la del Ministerio pide convenio y reconocimiento', () => {
    expect(errores({ modalidad: 'pasantia' })).toEqual({
      convenio_id: 'La pasantía del Ministerio del Trabajo necesita un convenio vigente',
      reconocimiento_mensual: 'Escriba el reconocimiento mensual',
    })
  })

  it('la salida va después de la entrada, y el fin después del inicio', () => {
    expect(errores({ hora_salida: '08:00', fecha_fin_prevista: '2026-12-06' })).toEqual({
      hora_salida: 'La salida va después de la entrada',
      fecha_fin_prevista: 'No puede terminar antes de empezar',
    })
  })

  it('un menor de edad al empezar lleva a su representante, con todos sus datos', () => {
    expect(errores({}, { fecha_nacimiento: '2008-12-20' })).toEqual({
      'pasante.representante_nombre': 'Es menor de edad al empezar: registre a su representante',
    })
    expect(errores({}, { fecha_nacimiento: '2008-12-20', representante_nombre: 'Rosa Cortez' })).toEqual({
      'pasante.representante_documento': 'Complete los datos del representante',
      'pasante.representante_parentesco': 'Complete los datos del representante',
      'pasante.representante_telefono': 'Complete los datos del representante',
    })
  })

  it('la cédula tiene 10 dígitos; el pasaporte, no', () => {
    expect(errores({}, { numero_documento: '080123456' })).toEqual({ 'pasante.numero_documento': 'La cédula tiene 10 dígitos' })
    expect(errores({}, { tipo_documento: 'pasaporte', numero_documento: 'AB123456' })).toEqual({})
  })
})
