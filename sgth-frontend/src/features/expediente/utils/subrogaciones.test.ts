import { describe, expect, it } from 'vitest'
import type { PuestoConRelaciones, ServidorBusqueda } from '@/types/api'
import { esDignidad, laFigura, nombreDe, porQueNoCubre, porQueNoSeEncarga, todaviaNoEmpieza } from './subrogaciones'

/*
| El encargo aceptaba cualquier puesto vacante, y quien cubría no se miraba: en
| la tercera prueba de Acciones de Personal (hallazgo T1) se encargó un puesto
| de obreros. Talento Humano confirmó que el encargo es solo de jefaturas. Las
| dos funciones espejan las reglas de `SubrogacionService` para avisar antes de
| guardar.
*/

const puesto = (atributos: Partial<PuestoConRelaciones>) =>
  ({ id: 1, ...atributos }) as PuestoConRelaciones

const servidor = (contrato: ServidorBusqueda['contrato_vigente']) =>
  ({ id: 1, nombre: 'Ana', apellido: 'Pérez', contrato_vigente: contrato }) as ServidorBusqueda

describe('porQueNoSeEncarga', () => {
  it('una jefatura LOSEP se encarga', () => {
    expect(porQueNoSeEncarga(puesto({ es_jefe: true, regimen_laboral: 'losep' }))).toBeNull()
  })

  it('un puesto que no es de jefatura, no', () => {
    expect(porQueNoSeEncarga(puesto({ es_jefe: false, regimen_laboral: 'losep' }))).toBe('jefatura')
  })

  it('uno de obreros tampoco, aunque sea de jefatura: lo dice el régimen', () => {
    expect(porQueNoSeEncarga(puesto({ es_jefe: true, regimen_laboral: 'codigo_trabajo' }))).toBe('regimen')
  })

  it('sin puesto elegido no hay nada que decir', () => {
    expect(porQueNoSeEncarga(null)).toBeNull()
  })
})

describe('porQueNoCubre', () => {
  it('un servidor LOSEP en funciones cubre', () => {
    expect(porQueNoCubre(servidor({ tipo_nombramiento: 'nombramiento_permanente', remuneracion: '1200.00', supuesto_provisional: null })))
      .toBeNull()
  })

  it('sin vínculo vigente, no', () => {
    expect(porQueNoCubre(servidor(null))).toBe('sin_vinculo')
  })

  it('un obrero o un profesional, tampoco', () => {
    expect(porQueNoCubre(servidor({ tipo_nombramiento: 'codigo_trabajo', remuneracion: null, supuesto_provisional: null }))).toBe('regimen')
    expect(porQueNoCubre(servidor({ tipo_nombramiento: 'servicios_profesionales', remuneracion: null, supuesto_provisional: null })))
      .toBe('regimen')
  })

  it('si el buscador no mandó el vínculo, decide el backend', () => {
    expect(porQueNoCubre({ id: 1, nombre: 'Ana', apellido: 'Pérez' } as ServidorBusqueda)).toBeNull()
  })
})

/*
| Revisión del 2026-12-07. La Prefectura y la Viceprefectura no se subrogan ni
| se encargan desde este módulo, aunque estén vacantes: el backend las reconoce
| por el rol de dignatario, del puesto o de su grado, y el formulario avisa con
| la misma regla.
*/
describe('esDignidad', () => {
  it('lo dice el rol del puesto', () => {
    expect(esDignidad(puesto({ rol_puesto: 'dignatario' }))).toBe(true)
  })

  it('o, si el puesto no lo tiene, el de su grado', () => {
    expect(esDignidad(puesto({
      rol_puesto: null,
      grupo_ocupacional: { id: 10, grado_codigo: 'NJS-10', rol_puesto: 'dignatario' },
    }))).toBe(true)
  })

  it('una dirección NJS no lo es', () => {
    expect(esDignidad(puesto({ grupo_ocupacional: { id: 5, grado_codigo: 'NJS-3', rol_puesto: null } }))).toBe(false)
  })

  it('sin puesto, tampoco', () => {
    expect(esDignidad(null)).toBe(false)
  })
})

describe('laFigura y nombreDe', () => {
  it('nombran la figura con su artículo, también al empezar la frase', () => {
    expect(laFigura('encargo')).toBe('el encargo')
    expect(laFigura('subrogacion', { alEmpezar: true })).toBe('La subrogación')
  })

  it('el nombre va con el apellido delante, y sin persona no hay nombre', () => {
    expect(nombreDe({ nombre: 'Ana', apellido: 'Pérez' })).toBe('Pérez Ana')
    expect(nombreDe(null)).toBeNull()
  })
})

describe('todaviaNoEmpieza', () => {
  // Llega como medianoche de Ecuador en UTC; su día son los diez primeros caracteres.
  it('la que empieza mañana todavía no empieza', () => {
    expect(todaviaNoEmpieza('2026-12-08T05:00:00.000000Z', '2026-12-07')).toBe(true)
  })

  it('la que empieza hoy, sí', () => {
    expect(todaviaNoEmpieza('2026-12-07T05:00:00.000000Z', '2026-12-07')).toBe(false)
  })
})
