// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from 'vitest'
import { cleanup, fireEvent, render, screen } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { theme } from '@/config/mantine.theme'
import type { TipoBien } from '../services/tipos'
import { TipoModal } from './TipoModal'

/*
| Al cambiar los años de vida útil de un tipo se recalculan sus equipos
| (2026-12-16): el formulario lo dice antes de guardar, y solo si hay equipos
| y los años cambian.
*/

vi.mock('../hooks/useCatalogosInventario', () => ({
  useCatalogoMutations: () => ({ guardar: { isPending: false, mutateAsync: vi.fn() } }),
}))

const COMPUTADOR: TipoBien = { id: 3, nombre: 'Computador', anios_vida_util: 0, ficha: 'general', bienes_count: 12 }

function abrir(tipo: TipoBien | null) {
  render(
    <MantineProvider theme={theme} env="test">
      <TipoModal opened onClose={() => {}} tipo={tipo} />
    </MantineProvider>,
  )
}

const anios = () => screen.getByLabelText('Vida útil (años)', { exact: false })
const aviso = () => screen.queryByText(/se recalcula el fin de la vida útil/)

afterEach(cleanup)

describe('TipoModal', () => {
  it('al cambiar los años avisa cuántos equipos se recalculan', () => {
    abrir(COMPUTADOR)
    expect(aviso()).toBeNull()

    fireEvent.change(anios(), { target: { value: '5' } })
    expect(aviso()?.textContent).toContain('de sus 12 equipos')

    // De vuelta a los años que tenía, no hay nada que recalcular.
    fireEvent.change(anios(), { target: { value: '0' } })
    expect(aviso()).toBeNull()
  })

  it('un tipo nuevo o sin equipos no avisa', () => {
    abrir({ ...COMPUTADOR, bienes_count: 0 })
    fireEvent.change(anios(), { target: { value: '5' } })
    expect(aviso()).toBeNull()

    cleanup()
    abrir(null)
    fireEvent.change(anios(), { target: { value: '5' } })
    expect(aviso()).toBeNull()
  })
})
