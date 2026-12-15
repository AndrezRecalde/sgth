// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from 'vitest'
import { cleanup, render, screen } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import permisosPorRol from '@/test/permisos-por-rol.json'
import { theme } from '@/config/mantine.theme'
import { useAuthStore } from '@/store/auth.store'
import { MantenimientoModal } from './MantenimientoModal'

/*
| Registrar un mantenimiento suelto. El jefe y el coordinador eligen al técnico;
| el técnico (2026-12-14) lo registra a su nombre: el campo «Técnico» lleva el
| suyo y no se cambia, y los técnicos de TIC ni se piden.
*/

const mocks = vi.hoisted(() => ({ tecnicosPedidos: [] as boolean[] }))
vi.mock('../hooks/useMantenimientos', () => ({
  useMantenimientoMutations: () => ({ registrar: { isPending: false, mutateAsync: vi.fn() } }),
  useTecnicosTic: (enabled = true) => {
    mocks.tecnicosPedidos.push(enabled)
    return { data: enabled ? [{ id: 21, nombre: 'Jorge Quiñónez' }] : undefined }
  },
}))
vi.mock('../hooks/useCatalogosInventario', () => ({ useCatalogosFormulario: () => ({ data: { contratos: [] } }) }))
vi.mock('./BuscarEquipoSelect', () => ({ BuscarEquipoSelect: () => null }))

function abrir(rol: keyof typeof permisosPorRol) {
  useAuthStore.setState({
    isAuthenticated: true,
    usuario: {
      id: 7, email: `prueba.${rol}@gadpe.test`, usuario_ti: `prueba.${rol}`, nombre_completo: 'Luis Quiñónez',
      roles: [rol], permisos: permisosPorRol[rol],
    },
  })
  render(
    <MantineProvider theme={theme} env="test">
      <MantenimientoModal opened onClose={() => {}} />
    </MantineProvider>,
  )
}

/** El que se escribe: el Select de Mantine también etiqueta su lista de opciones. */
const campoTecnico = () => screen.getAllByLabelText('Técnico').find((el) => el.tagName === 'INPUT') as HTMLInputElement

afterEach(() => {
  cleanup()
  mocks.tecnicosPedidos = []
})

describe('MantenimientoModal', () => {
  it('el técnico lo registra a su nombre: el campo lleva el suyo y no se cambia', () => {
    abrir('tecnico-dtic')

    expect(campoTecnico().value).toBe('Luis Quiñónez')
    expect(campoTecnico().readOnly).toBe(true)
    expect(mocks.tecnicosPedidos).not.toContain(true)
  })

  it.each(['jefe-tic', 'coordinador-mesa-ayuda'] as const)('%s elige a cualquier técnico', (rol) => {
    abrir(rol)

    expect(campoTecnico().readOnly).toBe(false)
    expect(mocks.tecnicosPedidos).toContain(true)
  })
})
