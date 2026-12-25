// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest'
import { render, screen } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { theme } from '@/config/mantine.theme'
import type { FilaBandeja } from '../services/inicioThService'
import { PorAtenderTh } from './PorAtenderTh'

vi.mock('../hooks/usePuedeAbrir', () => ({ usePuedeAbrir: () => () => true }))

const fila = (cambios: Partial<FilaBandeja>): FilaBandeja => ({
  grupo: 'expediente', clave: 'declaraciones_por_informar', total: 0, periodo: '2026-12', desde: null,
  en_archivo: 0, sin_presentar: 0, limite: '2027-01-10', ...cambios,
})
const pintar = (f: FilaBandeja) => render(
  <MantineProvider theme={theme} env="test"><PorAtenderTh filas={[f]} /></MantineProvider>,
)

describe('PorAtenderTh', () => {
  it('un enlace que depende de la fila lleva a lo que falta hacer con ella', () => {
    pintar(fila({ total: 5, en_archivo: 5 }))

    expect(screen.getByRole('link').getAttribute('href')).toBe('/sgth/expediente/declaraciones-juramentadas?pestana=envios')
    screen.getByText('5')
  })

  // Un mes que nadie ha registrado no tiene nada por informar, y no está al día.
  it('sin nada por informar está al día solo si nadie falta por presentar', () => {
    const { unmount } = pintar(fila({}))
    screen.getByText('Al día')
    unmount()

    pintar(fila({ sin_presentar: 3 }))
    expect(screen.queryByText('Al día')).toBeNull()
    screen.getByText('0')
  })
})
