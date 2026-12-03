// @vitest-environment jsdom
import { describe, expect, it } from 'vitest'
import { act, renderHook } from '@testing-library/react'
import type { Asistencia, DiaAsistencia, SemanaAsistencia } from '../services/tiposPasantia'
import { useEdicionAsistencia } from './useEdicionAsistencia'

/*
| La edición de la tabla de asistencia (docs/diseno-pasantias.md, 6.5): llenar
| una semana con el horario, qué se envía y adónde vuelven los errores del
| backend, que llegan por el orden en que se enviaron las semanas.
*/

const dia = (n: number, fecha: string, extra: Partial<DiaAsistencia> = {}): DiaAsistencia => ({
  dia: n, fecha, en_periodo: true, programado: n <= 5, feriado: false, futuro: false, horas: null, falta: null, ...extra,
})

const semana = (lunes: string, dias: DiaAsistencia[], extra: Partial<SemanaAsistencia> = {}): SemanaAsistencia => ({
  semana: lunes, dias, registrada: false, pendiente: false, horas_total: 0, actividades: null, observaciones: null, ...extra,
})

const fechas = (dd: number) => Array.from({ length: 7 }, (_, i) => `2026-12-${String(dd + i).padStart(2, '0')}`)

const asistencia: Asistencia = {
  editable: true,
  resumen: {
    horas: 0, horas_requeridas: 240, dias_programados: 0, dias_asistidos: 0, faltas_justificadas: 0,
    faltas_injustificadas: 0, porcentaje: null, minimo: 80, alcanza_minimo: null,
    semanas_total: 2, semanas_registradas: 0, semanas_pendientes: 1,
  },
  semanas: [
    // El viernes 11 tiene una falta ya guardada.
    semana('2026-12-07', fechas(7).map((f, i) => dia(i + 1, f, i === 4 ? { falta: 'justificada' } : {}))),
    // El miércoles 16 todavía no llega.
    semana('2026-12-14', fechas(14).map((f, i) => dia(i + 1, f, { futuro: i >= 2 }))),
  ],
}

describe('useEdicionAsistencia', () => {
  it('llena la semana con el horario sin pisar la falta, ni los días que no tocan o no llegan', () => {
    const { result } = renderHook(() => useEdicionAsistencia(asistencia, 6))

    act(() => result.current.llenarConHorario(asistencia.semanas[0]))
    act(() => result.current.llenarConHorario(asistencia.semanas[1]))

    expect([1, 2, 3, 4, 5, 6, 7].map((d) => result.current.valorDe('2026-12-07', d))).toEqual([
      ...Array(4).fill({ horas: 6, falta: null }),
      { horas: null, falta: 'justificada' },
      { horas: null, falta: null },
      { horas: null, falta: null },
    ])
    expect(result.current.horasDe('2026-12-14')).toBe(12)
    expect(result.current.tocadas).toEqual(['2026-12-07', '2026-12-14'])
  })

  it('pide confirmar las horas en un día fuera del horario', () => {
    const { result } = renderHook(() => useEdicionAsistencia(asistencia, 6))

    act(() => result.current.cambiarDia('2026-12-07', 6, { horas: 4, falta: null }))

    expect(result.current.conJornadaDiferenciada).toBe(true)
    expect(result.current.aGuardar()[0].dias[6]).toEqual({ horas: 4, falta: null })
  })

  it('lleva cada error del backend a su semana y su día, y devuelve los sueltos', () => {
    const { result } = renderHook(() => useEdicionAsistencia(asistencia, 6))
    act(() => result.current.cambiarActividades('2026-12-14', ''))
    act(() => result.current.cambiarActividades('2026-12-07', 'Archivo'))
    const enviadas = result.current.aGuardar()

    const error = {
      response: {
        status: 422,
        data: {
          errores: {
            'semanas.0.dias.3': ['Anote las horas o la falta del miércoles 09/12.'],
            'semanas.1.actividades': ['Escriba las actividades de la semana.'],
            semanas: ['Algo general.'],
          },
        },
      },
    }
    let recibidos = { enSemanas: 0, sueltos: [] as string[] }
    act(() => { recibidos = result.current.recibirErrores(error, enviadas) })

    expect(enviadas.map((s) => s.semana)).toEqual(['2026-12-07', '2026-12-14'])
    expect(result.current.errorDe('2026-12-07.dias.3')).toBe('Anote las horas o la falta del miércoles 09/12.')
    expect(result.current.errorDe('2026-12-14.actividades')).toBe('Escriba las actividades de la semana.')
    expect(recibidos).toEqual({ enSemanas: 2, sueltos: ['Algo general.'] })
    expect(result.current.conError('2026-12-07')).toBe(true)

    // Al tocar la semana, sus errores se van.
    act(() => result.current.cambiarDia('2026-12-07', 3, { horas: 6, falta: null }))
    expect(result.current.errorDe('2026-12-07.dias.3')).toBeUndefined()
    expect(result.current.errorDe('2026-12-14.actividades')).toBe('Escriba las actividades de la semana.')
  })
})
