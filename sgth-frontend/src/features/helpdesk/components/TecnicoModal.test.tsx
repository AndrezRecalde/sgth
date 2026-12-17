// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from 'vitest'
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { theme } from '@/config/mantine.theme'
import type { TecnicoHelpdesk } from '../services/tipos'
import { TecnicoModal } from './TecnicoModal'

/*
| El técnico ya no tiene nivel (2026-12-16): solo se mostraba junto a su
| nombre y no decidía nada. El nivel es del ticket. El formulario pide la
| subunidad y si atiende ahora, y no manda un nivel.
*/

const mocks = vi.hoisted(() => ({ guardar: vi.fn() }))
vi.mock('../hooks/useConfiguracionHelpdesk', () => ({
  useConfiguracionMutations: () => ({ guardar: { isPending: false, mutateAsync: mocks.guardar } }),
}))
vi.mock('../hooks/useTickets', () => ({
  useCatalogosHelpdesk: () => ({
    data: {
      categorias: [], problemas: [], prioridades: [],
      subunidades: [{ id: 45, nombre: 'Infraestructura y Redes' }, { id: 47, nombre: 'Soporte Técnico' }],
      tecnicos: [{ id: 21, nombre: 'Jorge Quiñónez', unidad_tic_id: 47 }],
    },
  }),
}))

const TECNICO: TecnicoHelpdesk = {
  id: 3, user_id: 21, nombre: 'Jorge Quiñónez', usuario_ti: 'jquinonez',
  unidad_tic_id: 47, unidad_tic: 'Soporte Técnico', estado: true,
}

afterEach(() => {
  cleanup()
  mocks.guardar.mockReset()
})

describe('TecnicoModal', () => {
  it('pide la subunidad y si atiende, sin nivel, y no lo manda al guardar', async () => {
    mocks.guardar.mockResolvedValue({})
    render(
      <MantineProvider theme={theme} env="test">
        <TecnicoModal opened onClose={() => {}} tecnico={TECNICO} registrados={[21]} />
      </MantineProvider>,
    )

    expect(screen.getByText('Subunidad de TIC')).toBeTruthy()
    expect(screen.queryByText('Nivel')).toBeNull()
    expect(screen.queryByText('Nivel 1')).toBeNull()

    fireEvent.click(screen.getByRole('button', { name: 'Guardar cambios' }))

    await waitFor(() => expect(mocks.guardar).toHaveBeenCalledWith({ id: 3, data: { unidad_tic_id: 47, estado: true } }))
  })
})
