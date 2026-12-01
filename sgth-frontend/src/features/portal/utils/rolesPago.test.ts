import { describe, expect, it } from 'vitest'
import { mesDelRol, mesDelRolTitulo } from './rolesPago'

describe('mesDelRol', () => {
  it('dice el mes y el año del período', () => {
    expect(mesDelRol('2026-10-01')).toBe('octubre de 2026')
    expect(mesDelRolTitulo('2026-10-01')).toBe('Octubre de 2026')
  })

  // El primer día del mes a medianoche UTC es el último del mes anterior en
  // Ecuador: sin `timeZone`, enero salía como diciembre del año anterior.
  it('no cambia de mes por la zona horaria', () => {
    expect(mesDelRol('2026-01-01')).toBe('enero de 2026')
  })

  it('pone un guion si la fecha no se puede leer', () => {
    expect(mesDelRol('')).toBe('—')
  })
})
