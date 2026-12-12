// @vitest-environment jsdom
import { describe, expect, it } from 'vitest'
import { render, screen } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { theme } from '@/config/mantine.theme'
import type { IndicadorTickets } from '../../services/reportesTicService'
import { IndicadoresFrenteMeta } from './IndicadoresFrenteMeta'

/*
| El gráfico 1 del reporte de la mesa de ayuda (2026-12-12): cada indicador
| como una barra con su meta. El estado va escrito, no solo en el color.
*/

const pintar = (ui: React.ReactNode) => render(<MantineProvider theme={theme}>{ui}</MantineProvider>)

const indicador = (i: Partial<IndicadorTickets>): IndicadorTickets => ({
  clave: 'eficacia', nombre: 'Eficacia', formula: '', numerador: 4, denominador: 6, valor: 67, unidad: '%', meta: 90, cumple: false, ...i,
})

describe('IndicadoresFrenteMeta', () => {
  it('dibuja la cifra y la meta de cada indicador, con el estado escrito', () => {
    pintar(<IndicadoresFrenteMeta indicadores={[
      indicador({}),
      indicador({ clave: 'satisfaccion', nombre: 'Satisfacción de los usuarios', valor: 4.3, unidad: '/ 5', meta: 4, cumple: true }),
      indicador({ clave: 'efectividad', nombre: 'Efectividad', valor: null, cumple: null }),
    ]} />)

    expect(screen.getByText('No cumple · ≥ 90 %')).toBeTruthy()
    expect(screen.getByText('Cumple · ≥ 4.0 / 5')).toBeTruthy()
    expect(screen.getByText('Sin datos · ≥ 90 %')).toBeTruthy()

    const eficacia = screen.getByRole('img', { name: 'Eficacia: 67 %, meta ≥ 90 %' })
    const [relleno, meta] = Array.from(eficacia.children) as HTMLElement[]
    expect(relleno.style.width).toBe('67%')
    expect(meta.style.left).toBe('90%')

    // La satisfacción va de 1 a 5: 4.3 llena el 86 % y la meta 4.0 queda en el 80 %.
    const satisfaccion = screen.getByRole('img', { name: /Satisfacción de los usuarios/ })
    expect((satisfaccion.children[0] as HTMLElement).style.width).toBe('86%')
    expect((satisfaccion.children[1] as HTMLElement).style.left).toBe('80%')

    // Sin dato no hay barra, solo la meta.
    expect(screen.getByRole('img', { name: /Efectividad/ }).children).toHaveLength(1)
  })
})
