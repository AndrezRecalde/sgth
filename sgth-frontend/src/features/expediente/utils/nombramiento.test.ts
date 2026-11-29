import { describe, expect, it } from 'vitest'
import { admiteMarcacion, marcaPorDefecto } from './nombramiento'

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
