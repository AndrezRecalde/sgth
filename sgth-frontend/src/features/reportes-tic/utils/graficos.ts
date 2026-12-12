import type { ReporteTickets } from '../services/reportesTicService'

/*
| Los datos de los cuatro gráficos del reporte de la mesa de ayuda
| (2026-12-12). Son los mismos que dibuja el PDF (`_graficos-indicadores`):
| si cambia una regla aquí, cambia allá.
*/

export type ParteCarga = 'dentro' | 'fuera' | 'sinPlazo' | 'enCurso'

export const PARTES_CARGA: { clave: ParteCarga; etiqueta: string }[] = [
  { clave: 'dentro', etiqueta: 'Dentro del plazo' },
  { clave: 'fuera', etiqueta: 'Fuera del plazo' },
  { clave: 'sinPlazo', etiqueta: 'Sin plazo' },
  { clave: 'enCurso', etiqueta: 'En curso hoy' },
]

export type CargaTecnico = { tecnico: string; total: number } & Record<ParteCarga, number>

/**
 * Los casos de cada técnico asignado: los resueltos en el período, dentro del
 * plazo, fuera de él o sin plazo, y los que tiene en curso hoy. Sin los que
 * no tuvieron nada, de mayor a menor carga.
 */
export function cargaPorTecnico(filas: ReporteTickets['por_tecnico']): CargaTecnico[] {
  return filas
    .map((f) => {
      const partes = {
        dentro: f.en_plazo,
        fuera: Math.max(0, f.con_plazo - f.en_plazo),
        sinPlazo: Math.max(0, f.resueltos - f.con_plazo),
        enCurso: f.en_curso,
      }

      return { tecnico: f.tecnico, ...partes, total: partes.dentro + partes.fuera + partes.sinPlazo + partes.enCurso }
    })
    .filter((t) => t.total > 0)
    .sort((a, b) => b.total - a.total || a.tecnico.localeCompare(b.tecnico, 'es'))
}

/** Las partes que tienen algún caso: la leyenda no nombra lo que no aparece. */
export function partesUsadas(carga: CargaTecnico[]): typeof PARTES_CARGA {
  return PARTES_CARGA.filter((p) => carga.some((t) => t[p.clave] > 0))
}

/** Las subáreas que tuvieron casos en el período. */
export function areasConCasos(filas: ReporteTickets['por_area']): ReporteTickets['por_area'] {
  return filas.filter((f) => f.abiertos > 0 || f.resueltos > 0)
}

export type ProblemaPareto = { problema: string; casos: number; parte: number; acumulado: number; principal: boolean }

/**
 * El Pareto de los casos recibidos por problema: de mayor a menor, con su
 * parte del total y el acumulado, en porcentaje sin decimales. «Principal» son
 * los que juntos llegan al 80 %: los que más conviene resolver.
 */
export function paretoProblemas(filas: ReporteTickets['por_problema']): ProblemaPareto[] {
  const conCasos = filas.filter((f) => f.abiertos > 0).sort((a, b) => b.abiertos - a.abiertos)
  const total = conCasos.reduce((n, f) => n + f.abiertos, 0)
  let acumulado = 0

  return conCasos.map((f) => {
    const antes = acumulado
    acumulado += f.abiertos

    return {
      problema: f.problema,
      casos: f.abiertos,
      parte: Math.round((100 * f.abiertos) / total),
      acumulado: Math.round((100 * acumulado) / total),
      principal: (100 * antes) / total < 80,
    }
  })
}

/**
 * Un rótulo largo en varias líneas, partido por palabras y nunca a la mitad
 * de una: ECharts, con `overflow: 'break'`, partía «Infraestructura» en dos.
 */
export function partirEnLineas(texto: string, largo: number): string {
  const lineas: string[] = []
  for (const palabra of texto.split(/\s+/).filter(Boolean)) {
    const ultima = lineas.at(-1)
    if (ultima !== undefined && `${ultima} ${palabra}`.length <= largo) lineas[lineas.length - 1] = `${ultima} ${palabra}`
    else lineas.push(palabra)
  }

  return lineas.join('\n')
}

/** Dónde va una cifra en una barra de 0 a `maximo`, en porcentaje, sin salirse. */
export function posicionEnBarra(valor: number | null, maximo: number): number {
  if (valor === null || maximo <= 0) return 0

  return Math.max(0, Math.min(100, (100 * valor) / maximo))
}
