// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest'
import { render, screen } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { theme } from '@/config/mantine.theme'
import type { IndicadoresPasantias as Datos } from '../services/reportesPasantiasService'
import { IndicadoresPasantias } from './IndicadoresPasantias'

/*
| Los indicadores del período: los totales y, por cada grupo, cuántos
| estudiantes hay en cada valor. Sin pasantías, lo dice.
*/

let datos: Datos | undefined

vi.mock('../hooks/useReportesPasantias', () => ({
  useIndicadoresPasantias: () => ({ data: datos, isLoading: false, error: null, refetch: vi.fn() }),
}))

const montar = () => render(
  <MantineProvider theme={theme}>
    <IndicadoresPasantias periodo={{ desde: '2026-01-01', hasta: '2026-12-31', modalidades: [] }} />
  </MantineProvider>,
)

describe('IndicadoresPasantias', () => {
  it('enseña los totales y cada grupo', () => {
    datos = {
      desde: '2026-01-01', hasta: '2026-12-31', pasantias: 3, estudiantes: 2,
      grupos: [
        { clave: 'genero', titulo: 'Género', filas: [{ etiqueta: 'Femenino', total: 1 }, { etiqueta: 'Masculino', total: 1 }] },
        { clave: 'discapacidad', titulo: 'Discapacidad', filas: [{ etiqueta: 'Con discapacidad', total: 1 }] },
      ],
    }
    montar()

    expect(screen.getByText('Estudiantes')).toBeTruthy()
    expect(screen.getByText('Cada uno cuenta una vez')).toBeTruthy()
    expect(screen.getByText('Género')).toBeTruthy()
    expect(screen.getByText('Femenino')).toBeTruthy()
    expect(screen.getByText('Con discapacidad')).toBeTruthy()
  })

  it('sin pasantías en el período, lo dice', () => {
    datos = { desde: '2026-01-01', hasta: '2026-12-31', pasantias: 0, estudiantes: 0, grupos: [] }
    montar()

    expect(screen.getByText('Ninguna pasantía en el período')).toBeTruthy()
  })
})
