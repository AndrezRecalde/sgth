import { describe, expect, it } from 'vitest'
import { ANCHO_DE_LA_TABLA, columnasContratos, columnasRequerimientos } from './contratos.columns'

/*
| Las columnas del reporte por contrato (revisión con main, 2026-12-21). Una
| columna sin ancho se encoge a su mínimo cuando la tabla no cabe: en un
| teléfono, el contrato y el equipo quedaban en 105 px, con una palabra por
| renglón. Todas llevan ancho, y a 1366 px siguen cabiendo sin desplazarse.
*/

const tablas = {
  'por contrato': columnasContratos,
  'requerimientos de todos los contratos': columnasRequerimientos(true),
  'requerimientos de un contrato': columnasRequerimientos(false),
}

describe('las columnas del reporte por contrato', () => {
  it.each(Object.entries(tablas))('%s: todas llevan ancho y suman menos que la tabla a 1366 px', (_tabla, columnas) => {
    const anchos = columnas.map((c) => c.width)

    expect(anchos.every((a) => typeof a === 'number')).toBe(true)
    expect(anchos.reduce<number>((suma, a) => suma + (typeof a === 'number' ? a : 0), 0)).toBeLessThanOrEqual(ANCHO_DE_LA_TABLA)
  })
})
