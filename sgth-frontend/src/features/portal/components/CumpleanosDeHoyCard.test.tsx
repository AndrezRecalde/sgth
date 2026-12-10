// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest'
import { render, screen } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { theme } from '@/config/mantine.theme'
import type { CumpleanosDeHoy } from '@/types/api'
import { CumpleanosDeHoyCard } from './CumpleanosDeHoyCard'

/*
| «Cumpleaños de hoy» en el inicio del Portal: cada fila lleva el nombre y la
| unidad. El cargo salió el 2026-12-10, a pedido: en la lista basta la unidad,
| y el API ya no lo manda.
*/

const consulta = vi.hoisted(() => ({
  data: undefined as CumpleanosDeHoy | undefined,
  isLoading: false,
  isError: false,
}))

vi.mock('../hooks/useCumpleanosDeHoy', () => ({ useCumpleanosDeHoy: () => consulta }))

const pintar = () => render(<MantineProvider theme={theme} env="test"><CumpleanosDeHoyCard /></MantineProvider>)

describe('CumpleanosDeHoyCard', () => {
  it('muestra a cada uno con su unidad y marca al propio servidor', () => {
    consulta.data = {
      fecha: '2026-12-10',
      es_mi_cumpleanos: true,
      cumpleaneros: [
        { id: 1, nombre: 'LUIS ANDRADE', unidad: 'Dirección Financiera', es_usted: false },
        { id: 2, nombre: 'Ana Zambrano', unidad: 'Dirección de Talento Humano', es_usted: true },
      ],
    }
    pintar()

    expect(screen.getByText('10 de diciembre')).toBeTruthy()
    expect(screen.getAllByRole('listitem')).toHaveLength(2)
    expect(screen.getByText('Luis Andrade')).toBeTruthy()
    expect(screen.getByText('Dirección Financiera')).toBeTruthy()
    expect(screen.getByText('Dirección de Talento Humano')).toBeTruthy()
    expect(screen.getByText('Usted')).toBeTruthy()
  })

  it('sin unidad, la fila lleva solo el nombre', () => {
    consulta.data = {
      fecha: '2026-12-10',
      es_mi_cumpleanos: false,
      cumpleaneros: [{ id: 3, nombre: 'Rosa Bravo', unidad: null, es_usted: false }],
    }
    pintar()

    const fila = screen.getByRole('listitem')
    expect(fila.textContent).toBe('RBRosa Bravo')
  })

  it('un día sin cumpleaños lo dice', () => {
    consulta.data = { fecha: '2026-12-10', es_mi_cumpleanos: false, cumpleaneros: [] }
    pintar()

    expect(screen.getByText('Hoy nadie cumple años en la institución.')).toBeTruthy()
  })
})
