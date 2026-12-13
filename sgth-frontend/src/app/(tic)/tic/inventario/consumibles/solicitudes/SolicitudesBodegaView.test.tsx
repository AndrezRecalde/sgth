// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest'
import { render, screen } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import permisosPorRol from '@/test/permisos-por-rol.json'
import { theme } from '@/config/mantine.theme'
import { useAuthStore } from '@/store/auth.store'
import { SolicitudesBodegaView } from './SolicitudesBodegaView'

/*
| El técnico ve solo las solicitudes a bodega de sus tickets (lo filtra el
| backend, 2026-12-12). Su lista vacía decía «Todavía no hay solicitudes a
| bodega», aunque las hubiera de otros técnicos (2026-12-13).
*/

vi.mock('@/features/consumibles-ti/hooks/useSolicitudes', () => ({
  useSolicitudes: () => ({ data: { data: [], total: 0 }, isLoading: false, error: null }),
  useSolicitudMutations: () => ({ anular: { isPending: false, mutate: vi.fn() }, pdf: { isPending: false, mutate: vi.fn() } }),
}))
vi.mock('@/features/consumibles-ti/components/DespacharSolicitudModal', () => ({ DespacharSolicitudModal: () => null }))

type Rol = keyof typeof permisosPorRol

function abrirComo(rol: Rol) {
  useAuthStore.setState({
    isAuthenticated: true,
    usuario: { id: 1, email: `prueba.${rol}@gadpe.test`, roles: [rol], permisos: permisosPorRol[rol] },
  })
  render(<MantineProvider theme={theme} env="test"><SolicitudesBodegaView /></MantineProvider>)
}

describe('Solicitudes a bodega · la lista vacía', () => {
  it('al técnico le dice que no hay de sus tickets, no que no haya ninguna', () => {
    abrirComo('tecnico-dtic')

    expect(screen.getByText('No hay solicitudes de sus tickets')).toBeTruthy()
    expect(screen.queryByText('Todavía no hay solicitudes a bodega')).toBeNull()
  })

  it('al jefe, que las ve todas, que todavía no hay', () => {
    abrirComo('jefe-tic')
    expect(screen.getByText('Todavía no hay solicitudes a bodega')).toBeTruthy()
  })

  it('el auditor también las ve todas', () => {
    abrirComo('auditor')
    expect(screen.getByText('Todavía no hay solicitudes a bodega')).toBeTruthy()
  })
})
