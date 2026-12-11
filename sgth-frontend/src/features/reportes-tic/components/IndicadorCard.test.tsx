// @vitest-environment jsdom
import { describe, expect, it } from 'vitest'
import { render, screen } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { theme } from '@/config/mantine.theme'
import type { IndicadorTickets } from '../services/reportesTicService'
import { IndicadorCard } from './IndicadorCard'

/*
| La tarjeta de un indicador de la mesa de ayuda (2026-12-11): la cifra, si
| cumple su meta, la cuenta y la fórmula, para leerla sin el PDF al lado.
*/

const pintar = (ui: React.ReactNode) => render(<MantineProvider theme={theme}>{ui}</MantineProvider>)

const eficacia: IndicadorTickets = {
  clave: 'eficacia',
  nombre: 'Eficacia',
  formula: 'Casos recibidos en el período que quedaron resueltos al cierre ÷ casos recibidos (sin los anulados)',
  numerador: 4,
  denominador: 6,
  valor: 67,
  unidad: '%',
  meta: 90,
  cumple: false,
}

describe('IndicadorCard', () => {
  it('la cifra, el estado, la cuenta con la meta y la fórmula', () => {
    pintar(<IndicadorCard indicador={eficacia} />)

    expect(screen.getByText('Eficacia')).toBeTruthy()
    expect(screen.getByText('67 %')).toBeTruthy()
    expect(screen.getByText('No cumple')).toBeTruthy()
    expect(screen.getByText('4 de 6 · Meta ≥ 90 %')).toBeTruthy()
    expect(screen.getByText(/quedaron resueltos al cierre/)).toBeTruthy()
  })

  it('sin datos no dice que cumple ni que no', () => {
    pintar(<IndicadorCard indicador={{ ...eficacia, clave: 'satisfaccion', nombre: 'Satisfacción de los usuarios', numerador: null, denominador: 0, valor: null, unidad: '/ 5', meta: 4, cumple: null }} />)

    expect(screen.getByText('Sin datos')).toBeTruthy()
    expect(screen.getByText('—')).toBeTruthy()
    expect(screen.getByText('Sin encuestas · Meta ≥ 4.0 / 5')).toBeTruthy()
  })
})
