import { describe, expect, it } from 'vitest'
import { diaYMes, nombrePropio } from './cumpleanos'

describe('diaYMes', () => {
  it('dice el día y el mes, sin el año', () => {
    expect(diaYMes('2026-12-02')).toBe('2 de diciembre')
  })

  // A medianoche UTC del 1 de enero, en Ecuador todavía es 31 de diciembre.
  it('no cambia de día por la zona horaria', () => {
    expect(diaYMes('2027-01-01')).toBe('1 de enero')
  })

  it('no inventa una fecha que no se puede leer', () => {
    expect(diaYMes('mañana')).toBe('')
  })
})

describe('nombrePropio', () => {
  it('baja las mayúsculas sostenidas, con tildes y eñes', () => {
    expect(nombrePropio('ANA MARÍA QUIÑÓNEZ')).toBe('Ana María Quiñónez')
  })

  it('respeta un nombre que ya trae minúsculas', () => {
    expect(nombrePropio('María de los Ángeles')).toBe('María de los Ángeles')
  })

  it('quita los espacios de sobra', () => {
    expect(nombrePropio('  Luis   Andrade ')).toBe('Luis Andrade')
  })

  it('pone mayúscula después de un guion o un apóstrofo', () => {
    expect(nombrePropio("JUAN-PABLO O'BRIEN")).toBe("Juan-Pablo O'Brien")
  })
})
