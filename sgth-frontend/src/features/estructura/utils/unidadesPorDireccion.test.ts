import { describe, expect, it } from 'vitest'
import { direccionesParaElegir, unidadesPorDireccion } from './unidadesPorDireccion'

const UNIDADES = [
  { id: 1, nombre: 'GADPE', nivel: 1, unidad_padre_id: null },
  { id: 15, nombre: 'Gestión de Tecnologías de la Información', nivel: 2, unidad_padre_id: 1 },
  { id: 10, nombre: 'Gestión Administrativa', nivel: 2, unidad_padre_id: 1 },
  { id: 47, nombre: 'Soporte Técnico', nivel: 3, unidad_padre_id: 15 },
  { id: 45, nombre: 'Infraestructura y Redes', nivel: 3, unidad_padre_id: 15 },
  { id: 11, nombre: 'Activos Fijos y Bodega', nivel: 3, unidad_padre_id: 10 },
  { id: 99, nombre: 'Subunidad huérfana', nivel: 3, unidad_padre_id: 500 },
]

describe('unidadesPorDireccion', () => {
  it('agrupa por dirección, con la dirección primero y sus subunidades debajo, sin la institución', () => {
    const grupos = unidadesPorDireccion(UNIDADES)

    expect(grupos.map((g) => g.group)).toEqual(['Gestión Administrativa', 'Gestión de Tecnologías de la Información', 'Otras'])
    expect(grupos[1].items.map((i) => i.label)).toEqual(['Gestión de Tecnologías de la Información', 'Infraestructura y Redes', 'Soporte Técnico'])
    expect(grupos.flatMap((g) => g.items).some((i) => i.value === '1')).toBe(false)
  })

  it('una subunidad sin su dirección en la lista va en «Otras»', () => {
    expect(unidadesPorDireccion(UNIDADES).at(-1)).toEqual({ group: 'Otras', items: [{ value: '99', label: 'Subunidad huérfana' }] })
  })

  it('el valor ya guardado sigue a la vista aunque sea la institución', () => {
    const sinHuerfana = UNIDADES.filter((u) => u.id !== 99)

    expect(unidadesPorDireccion(sinHuerfana).map((g) => g.group)).not.toContain('Otras')
    expect(unidadesPorDireccion(sinHuerfana, 1).at(-1)).toEqual({ group: 'Otras', items: [{ value: '1', label: 'GADPE' }] })
  })
})

describe('direccionesParaElegir', () => {
  const CON_INACTIVA = [...UNIDADES, { id: 30, nombre: 'Dirección suprimida', nivel: 2, unidad_padre_id: 1, estado: false }]

  it('ofrece solo las direcciones activas, por nombre: ni la institución ni las subunidades', () => {
    expect(direccionesParaElegir(CON_INACTIVA)).toEqual([
      { value: '10', label: 'Gestión Administrativa' },
      { value: '15', label: 'Gestión de Tecnologías de la Información' },
    ])
  })

  it('un valor ya guardado que no es dirección va al final, para que se siga viendo', () => {
    expect(direccionesParaElegir(CON_INACTIVA, [47]).map((o) => o.label))
      .toEqual(['Gestión Administrativa', 'Gestión de Tecnologías de la Información', 'Soporte Técnico'])
  })
})
