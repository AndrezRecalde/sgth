import { describe, expect, it } from 'vitest'
import { diaLargo, esFinDeSemana, etiquetaSemana, semanaDe } from './agenda'

describe('etiquetaSemana', () => {
  it('dice la semana que se ve, no el día elegido', () => {
    expect(etiquetaSemana(semanaDe('2026-12-10', false))).toBe('Del 7 al 11 de diciembre')
  })

  it('con los dos meses si la semana los cruza', () => {
    expect(etiquetaSemana(semanaDe('2026-12-02', true))).toBe('Del 30 de noviembre al 6 de diciembre')
  })
})

describe('diaLargo', () => {
  it('lee el día como se dice', () => {
    expect(diaLargo('2026-12-10')).toBe('jueves 10 de diciembre')
  })
})

describe('esFinDeSemana', () => {
  it('acepta la fecha con o sin hora', () => {
    expect(esFinDeSemana('2026-12-12')).toBe(true)
    expect(esFinDeSemana('2026-12-13 00:00:00')).toBe(true)
    expect(esFinDeSemana('2026-12-14')).toBe(false)
  })
})
