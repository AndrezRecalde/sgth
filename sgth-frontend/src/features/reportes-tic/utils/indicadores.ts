import type { SemanticTone } from '@/config/design.tokens'
import type { IndicadorTickets } from '../services/reportesTicService'

/*
| Cómo se leen los indicadores de la mesa de ayuda (2026-12-11) en pantalla.
| Los decimales van con punto, como el resto del sistema («4.0 / 5»).
*/

/** «67 %», «4.0 / 5» o «—» si no hubo con qué calcularlo. */
export function valorIndicador(valor: number | null, unidad: IndicadorTickets['unidad']): string {
  if (valor === null) return '—'

  return unidad === '%' ? `${valor} %` : `${valor.toFixed(1)} / 5`
}

/** «≥ 90 %» o «≥ 4.0 / 5». */
export function metaIndicador(i: Pick<IndicadorTickets, 'meta' | 'unidad'>): string {
  if (i.meta === null) return 'Sin meta'

  return `≥ ${i.unidad === '%' ? `${Number.isInteger(i.meta) ? i.meta : i.meta.toFixed(1)} %` : `${i.meta.toFixed(1)} / 5`}`
}

/** «4 de 6», «3 encuestas» (el promedio no tiene numerador) o por qué falta. */
export function cuentaIndicador(i: Pick<IndicadorTickets, 'clave' | 'numerador' | 'denominador'>): string {
  if (i.denominador === 0) {
    if (i.clave === 'eficacia') return 'Sin casos recibidos'

    return i.clave.startsWith('satisfaccion') ? 'Sin encuestas' : 'Sin casos resueltos'
  }
  if (i.numerador === null) return `${i.denominador} ${i.denominador === 1 ? 'encuesta' : 'encuestas'}`

  return `${i.numerador} de ${i.denominador}`
}

/** Si una cifra de una fila no llega a su meta; sin dato, no se marca. */
export function debajoDeMeta(valor: number | null, meta: number | undefined): boolean {
  return valor !== null && meta !== undefined && valor < meta
}

export function estadoIndicador(cumple: boolean | null): { etiqueta: string; tono: SemanticTone } {
  if (cumple === null) return { etiqueta: 'Sin datos', tono: 'neutral' }

  return cumple ? { etiqueta: 'Cumple', tono: 'success' } : { etiqueta: 'No cumple', tono: 'danger' }
}
