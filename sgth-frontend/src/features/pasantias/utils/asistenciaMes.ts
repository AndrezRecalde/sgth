import type { DiaDelMes, Excepcion, MesAsistencia } from '../services/tiposPasantia'

/*
| La regla de un mes de asistencia en el formulario (docs/diseno-pasantias.md,
| 6.5): la misma de `AsistenciaPasantia` en el backend, para enseñar el
| resultado mientras se anotan las excepciones. El que vale al guardar es el
| del backend.
*/

/** Lo que vale un día: la excepción anotada o, si es del horario, la jornada. */
export function valorDelDia(dia: DiaDelMes, excepciones: Record<string, Excepcion>, horasDiarias: number): Excepcion {
  return excepciones[dia.fecha] ?? { horas: dia.programado ? horasDiarias : null, falta: null }
}

/** Las excepciones que ya tiene un mes confirmado, para corregirlo. */
export function excepcionesDe(mes: Pick<MesAsistencia, 'dias'>): Record<string, Excepcion> {
  return Object.fromEntries(mes.dias.filter((d) => d.excepcion).map((d) => [d.fecha, { horas: d.horas, falta: d.falta }]))
}

export type TotalesMes = {
  horas: number
  programados: number
  asistidos: number
  justificadas: number
  injustificadas: number
  porcentaje: number | null
}

/** Faltas justificadas fuera del total; un día fuera del horario suma horas, no días. */
export function totalesDelMes(dias: DiaDelMes[], excepciones: Record<string, Excepcion>, horasDiarias: number): TotalesMes {
  const t = { horas: 0, programados: 0, asistidos: 0, justificadas: 0, injustificadas: 0 }

  for (const dia of dias) {
    const valor = valorDelDia(dia, excepciones, horasDiarias)
    t.horas += valor.horas ?? 0
    if (!dia.programado) continue
    t.programados++
    if ((valor.horas ?? 0) > 0) t.asistidos++
    else if (valor.falta === 'justificada') t.justificadas++
    else if (valor.falta === 'injustificada') t.injustificadas++
  }

  const base = t.programados - t.justificadas

  return {
    ...t,
    horas: Math.round(t.horas * 100) / 100,
    porcentaje: base > 0 ? Math.round((t.asistidos / base) * 1000) / 10 : null,
  }
}

/** `2026-12-07` → `07/12`. */
export const diaMes = (fecha: string) => `${fecha.slice(8, 10)}/${fecha.slice(5, 7)}`

/** «1 falta (1 justificada)», «3 faltas (2 justificadas)», o vacío sin faltas. */
export function textoFaltas(justificadas: number, injustificadas: number): string {
  const total = justificadas + injustificadas
  if (!total) return ''

  return `${total} ${total === 1 ? 'falta' : 'faltas'} (${justificadas} ${justificadas === 1 ? 'justificada' : 'justificadas'})`
}
