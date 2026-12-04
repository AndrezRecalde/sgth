import { describe, expect, it } from 'vitest'
import type { DiaDelMes } from '../services/tiposPasantia'
import { excepcionesDe, textoFaltas, totalesDelMes, valorDelDia } from './asistenciaMes'

/*
| La regla del mes en el formulario, la misma que el backend
| (`AsistenciaPasantia`): los días del horario valen la jornada salvo que se
| anote otra cosa; la falta justificada sale del total; un sábado con horas
| suma horas y no días.
*/

const dia = (fecha: string, programado: boolean, extra: Partial<DiaDelMes> = {}): DiaDelMes => ({
  fecha, dia: 1, programado, feriado: false, futuro: false, excepcion: false, horas: programado ? 6 : null, falta: null, ...extra,
})

// Del lunes 7 al domingo 13 de diciembre, de lunes a viernes.
const semana = [
  dia('2026-12-07', true), dia('2026-12-08', true), dia('2026-12-09', true), dia('2026-12-10', true),
  dia('2026-12-11', true), dia('2026-12-12', false), dia('2026-12-13', false),
]

describe('la asistencia de un mes', () => {
  it('sin excepciones, todos los días del horario cuentan como asistidos', () => {
    expect(totalesDelMes(semana, {}, 6)).toEqual({
      horas: 30, programados: 5, asistidos: 5, justificadas: 0, injustificadas: 0, porcentaje: 100,
    })
  })

  it('las faltas, otras horas y el sábado cambian lo que dice el backend', () => {
    const excepciones = {
      '2026-12-08': { horas: null, falta: 'justificada' as const },
      '2026-12-09': { horas: null, falta: 'injustificada' as const },
      '2026-12-10': { horas: 4, falta: null },
      '2026-12-12': { horas: 3, falta: null },
    }

    // 3 asistidos de 5, menos la justificada: 3 ÷ 4.
    expect(totalesDelMes(semana, excepciones, 6)).toEqual({
      horas: 19, programados: 5, asistidos: 3, justificadas: 1, injustificadas: 1, porcentaje: 75,
    })
    expect(valorDelDia(semana[6], excepciones, 6)).toEqual({ horas: null, falta: null })
  })

  it('al corregir un mes, arranca con las excepciones que ya tenía', () => {
    const conFalta = semana.map((d) => (d.fecha === '2026-12-09' ? { ...d, excepcion: true, horas: null, falta: 'justificada' as const } : d))

    expect(excepcionesDe({ dias: conFalta })).toEqual({ '2026-12-09': { horas: null, falta: 'justificada' } })
  })

  it('cuenta las faltas en singular y en plural', () => {
    expect(textoFaltas(1, 0)).toBe('1 falta (1 justificada)')
    expect(textoFaltas(2, 1)).toBe('3 faltas (2 justificadas)')
    expect(textoFaltas(0, 0)).toBe('')
  })
})
