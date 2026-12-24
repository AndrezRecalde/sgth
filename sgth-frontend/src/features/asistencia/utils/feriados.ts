import { toDateValue } from '@/lib/fecha'
import type { DiaNoLaborable } from '../services/feriadoService'

/** El día de la semana de una fecha `YYYY-MM-DD`: «jueves». */
export function diaDeLaSemana(fecha: string): string {
  return toDateValue(fecha)?.toLocaleDateString('es-EC', { weekday: 'long' }) ?? ''
}

export function esFinDeSemana(fecha: string): boolean {
  return [0, 6].includes(toDateValue(fecha)?.getDay() ?? -1)
}

/**
 * Los días que no se ofrecen para descansar: el fin de semana y los que ya se
 * descansan, que no cambiarían ningún plazo. El backend lo vuelve a mirar.
 */
export function noSirveDeDescanso(dias: DiaNoLaborable[], elMismo?: DiaNoLaborable) {
  const ocupados = new Set(dias.filter((d) => d !== elMismo).map((d) => d.descanso))

  return (fecha: string): boolean => esFinDeSemana(fecha) || ocupados.has(fecha.slice(0, 10))
}
