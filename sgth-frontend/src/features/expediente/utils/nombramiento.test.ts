import { describe, expect, it } from 'vitest'
import { admiteMarcacion, consecuenciaDeLaMarcacion, marcaPorDefecto } from './nombramiento'

/*
| La marcación biométrica tiene dos reglas distintas, y confundirlas fue el
| hallazgo H10.
|
| `admiteMarcacion()` es una restricción: tres modalidades no marcan en ningún
| caso y el backend lo fuerza. `marcaPorDefecto()` es una sugerencia: con qué
| valor nace el interruptor, según la regla que dio Talento Humano.
|
| El formulario solo aplicaba la primera —apagaba lo que no marca nunca— y
| nunca la segunda, así que un nombramiento permanente, que sí marca, abría
| apagado mientras el texto de ayuda decía «Sugerida según el nombramiento».
| La sugerencia existía en el backend (`TipoNombramiento::puedeMarcarPorDefecto`)
| y no llegaba a verse, porque el formulario mandaba siempre su `false` y el
| backend solo aplica su default cuando el cliente no manda nada.
|
| Las dos tablas espejan el enum del backend, que es de donde beben las dos.
*/

describe('admiteMarcacion', () => {
  it('tres modalidades no marcan en ningún caso', () => {
    expect(admiteMarcacion('servicios_profesionales')).toBe(false)
    expect(admiteMarcacion('libre_nombramiento_remocion')).toBe(false)
    expect(admiteMarcacion('eleccion_popular')).toBe(false)
  })

  it('el resto sí, el obrero incluido', () => {
    expect(admiteMarcacion('nombramiento_permanente')).toBe(true)
    expect(admiteMarcacion('nombramiento_provisional')).toBe(true)
    expect(admiteMarcacion('servicios_ocasionales')).toBe(true)
    expect(admiteMarcacion('codigo_trabajo')).toBe(true)
  })
})

describe('marcaPorDefecto', () => {
  it('nace encendida en el permanente, el provisional y el ocasional', () => {
    expect(marcaPorDefecto('nombramiento_permanente')).toBe(true)
    expect(marcaPorDefecto('nombramiento_provisional')).toBe(true)
    expect(marcaPorDefecto('servicios_ocasionales')).toBe(true)
  })

  it('el obrero admite marcación pero no se pre-marca: lo decide quien registra', () => {
    expect(admiteMarcacion('codigo_trabajo')).toBe(true)
    expect(marcaPorDefecto('codigo_trabajo')).toBe(false)
  })

  it('lo que no admite marcación tampoco la trae por defecto', () => {
    for (const tipo of ['servicios_profesionales', 'libre_nombramiento_remocion', 'eleccion_popular']) {
      expect(marcaPorDefecto(tipo)).toBe(false)
    }
  })

  it('sin modalidad elegida, apagada', () => {
    expect(marcaPorDefecto(null)).toBe(false)
    expect(marcaPorDefecto(undefined)).toBe(false)
    expect(marcaPorDefecto('')).toBe(false)
  })
})

/*
| El texto del interruptor decía «Sugerida según el nombramiento»: de dónde
| salía el valor, no lo que provocaba (observación O6). Ahora dice la
| consecuencia, y avisa cuando el valor se aparta de lo habitual.
*/
describe('consecuenciaDeLaMarcacion', () => {
  it('sin marcación, dice lo que se pierde', () => {
    const c = consecuenciaDeLaMarcacion('codigo_trabajo', false)

    expect(c.descripcion).toMatch(/^No marca: queda fuera del control de asistencia/)
    expect(c.tono).toBe('warning')
  })

  it('con marcación, dice que entra', () => {
    const c = consecuenciaDeLaMarcacion('nombramiento_permanente', true)

    expect(c.descripcion).toMatch(/^Marca: entra en el control de asistencia/)
    expect(c.etiqueta).toBe('Marca asistencia')
    expect(c.tono).toBe('success')
  })

  it('apagarla donde lo habitual es marcar se avisa', () => {
    expect(consecuenciaDeLaMarcacion('nombramiento_permanente', false).descripcion)
      .toContain('Lo habitual en este nombramiento es que marque.')
    expect(consecuenciaDeLaMarcacion('nombramiento_permanente', true).descripcion)
      .not.toContain('Lo habitual')
  })

  it('en el obrero no hay valor habitual: se pide decidirlo, marque o no', () => {
    for (const marca of [true, false]) {
      expect(consecuenciaDeLaMarcacion('codigo_trabajo', marca).descripcion)
        .toContain('decídalo en este caso')
    }
  })

  it('lo que no marca nunca no depende del valor', () => {
    const c = consecuenciaDeLaMarcacion('servicios_profesionales', true)

    expect(c.descripcion).toMatch(/^Esta modalidad no marca nunca/)
    expect(c.etiqueta).toBe('No marca asistencia')
    expect(c.tono).toBe('neutral')
  })
})

describe('consecuenciaDeLaMarcacion · sin nombramiento elegido', () => {
  it('no habla del Código del Trabajo ni de lo habitual: todavía no hay nombramiento', () => {
    const c = consecuenciaDeLaMarcacion(null, false)

    expect(c.descripcion).toBe(
      'No marca: queda fuera del control de asistencia y no verá sus marcaciones en el portal.',
    )
  })
})
