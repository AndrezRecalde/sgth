// @vitest-environment jsdom
import { describe, expect, it } from 'vitest'
import { estadoInicialDeLaBandeja } from './BandejaAccionesPersonal'

/*
| La bandeja de acciones abre en el `?estado=` de la URL: así llegan «Acciones
| por registrar» y «por notificar» del Inicio de Talento Humano
| (docs/diseno-inicio-talento-humano.md, PR 3).
*/

describe('el estado con que abre la bandeja', () => {
  it('es el de la URL cuando es un estado de las acciones', () => {
    expect(estadoInicialDeLaBandeja('suscrita')).toBe('suscrita')
    expect(estadoInicialDeLaBandeja('registrada')).toBe('registrada')
  })

  it('sin estado, o con uno que no existe, son los borradores', () => {
    expect(estadoInicialDeLaBandeja(undefined)).toBe('borrador')
    expect(estadoInicialDeLaBandeja('aprobadas')).toBe('borrador')
    expect(estadoInicialDeLaBandeja('constructor')).toBe('borrador')
  })
})
