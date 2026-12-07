import { describe, expect, it } from 'vitest'
import { avisoDeEspera, hoyIso, sumarDias } from './fecha'

/*
| Tres formularios piden una fecha posterior a un hecho que todavía no ha
| ocurrido —el acta de finiquito es posterior a la terminación, el informe del
| instructor posterior al período de prueba— y a la vez no admiten futuro.
| Entre las dos reglas no queda ningún día válido, y el calendario salía con
| todos los días en gris y las flechas de mes deshabilitadas, sin una línea
| que dijera desde cuándo (hallazgo N13).
|
| Las reglas son correctas: no se fecha un papel que no se ha escrito. Lo que
| faltaba era decirlo.
*/

describe('avisoDeEspera', () => {
  it('avisa cuando el día mínimo todavía no ha llegado', () => {
    const manana = sumarDias(hoyIso(), 1)

    expect(avisoDeEspera(manana)).toContain('Todavía no')
    expect(avisoDeEspera(manana)).toContain('se podrá registrar desde el')
  })

  it('da el día en el formato de la aplicación', () => {
    // Una fecha lejana: con «2026-12-05» la prueba caducó ese mismo día,
    // porque un mínimo que ya pasó no da aviso.
    expect(avisoDeEspera('2099-12-05')).toContain('05/12/2099')
  })

  it('calla cuando hoy ya sirve', () => {
    expect(avisoDeEspera(hoyIso())).toBeUndefined()
  })

  it('calla cuando el mínimo ya pasó', () => {
    expect(avisoDeEspera(sumarDias(hoyIso(), -1))).toBeUndefined()
  })

  it('calla sin fecha: ahí no hay espera que anunciar', () => {
    expect(avisoDeEspera(null)).toBeUndefined()
    expect(avisoDeEspera(undefined)).toBeUndefined()
    expect(avisoDeEspera('')).toBeUndefined()
  })

  it('admite una marca de tiempo completa, como la que sirve el API', () => {
    expect(avisoDeEspera('2099-01-15T00:00:00.000000Z')).toContain('15/01/2099')
  })

  it('admite un Date, que es lo que devuelve el calendario', () => {
    const pasado = new Date(2020, 0, 15)

    expect(avisoDeEspera(pasado)).toBeUndefined()
  })
})
