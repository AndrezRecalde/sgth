import { describe, expect, it } from 'vitest'
import { CAMPOS_ESTUDIANTE, CAMPOS_JORNADA, CAMPOS_PRACTICA, pasoConError } from './pasosRegistro'

/*
| Los tres pasos del registro (docs/diseno-pasantias.md, 6.4). Un error, del
| formulario o del backend, lleva al paso que tiene su campo. Revisión del #761
| (2026-12-07): no tenía pruebas.
*/

describe('pasoConError', () => {
  it('lleva cada error al paso que tiene su campo', () => {
    expect(pasoConError(['pasante.representante_nombre'])).toBe(0)
    expect(pasoConError(['convenio_id'])).toBe(1)
    expect(pasoConError(['fecha_inicio'])).toBe(2)
    expect(pasoConError(['reconocimiento_mensual'])).toBe(2)
  })

  it('con errores en varios pasos, va al primero', () => {
    expect(pasoConError(['fecha_inicio', 'convenio_id'])).toBe(1)
    // Así llegan los del formulario: el bloque del estudiante, como un objeto.
    expect(pasoConError(['fecha_inicio', 'pasante'])).toBe(0)
  })

  it('sin errores no cambia de paso', () => {
    expect(pasoConError([])).toBeNull()
  })
})

describe('los campos de cada paso', () => {
  it('no se repiten entre pasos', () => {
    const todos = [...CAMPOS_ESTUDIANTE, ...CAMPOS_PRACTICA, ...CAMPOS_JORNADA]

    expect(new Set(todos).size).toBe(todos.length)
  })

  it('la jornada se queda con lo del GADPE y lo del Ministerio', () => {
    expect(CAMPOS_JORNADA).toEqual(expect.arrayContaining(['unidad_administrativa_id', 'fecha_inicio', 'reconocimiento_mensual', 'iess_entrada']))
    expect(CAMPOS_JORNADA).not.toContain('convenio_id')
    expect(CAMPOS_ESTUDIANTE).toContain('pasante.representante_nombre')
  })
})
