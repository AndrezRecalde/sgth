// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from 'vitest'
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import permisosPorRol from '@/test/permisos-por-rol.json'
import { theme } from '@/config/mantine.theme'
import { useAuthStore } from '@/store/auth.store'
import type { BienInformatico, TicketRecienteEquipo } from '../services/tipos'
import { MantenimientoModal } from './MantenimientoModal'

/*
| Registrar un mantenimiento suelto. El jefe y el coordinador eligen al técnico;
| el técnico (2026-12-14) lo registra a su nombre: el campo «Técnico» lleva el
| suyo y no se cambia, y los técnicos de TIC ni se piden.
|
| Al elegir el equipo (2026-12-15) avisa si tiene un ticket resuelto en los
| últimos 7 días: si ya dejó su mantenimiento, que ese trabajo ya quedó; si
| no, deja ligar el nuevo a ese ticket.
*/

const mocks = vi.hoisted(() => ({
  tecnicosPedidos: [] as boolean[],
  registrar: vi.fn(),
  reciente: null as TicketRecienteEquipo | null,
}))
vi.mock('../hooks/useMantenimientos', () => ({
  useMantenimientoMutations: () => ({ registrar: { isPending: false, mutateAsync: mocks.registrar } }),
  useTecnicosTic: (enabled = true) => {
    mocks.tecnicosPedidos.push(enabled)
    return { data: enabled ? [{ id: 21, nombre: 'Jorge Quiñónez' }] : undefined }
  },
  useTicketRecienteDelEquipo: (bienId: number | null) => ({ data: bienId === null ? undefined : mocks.reciente }),
}))
vi.mock('../hooks/useCatalogosInventario', () => ({ useCatalogosFormulario: () => ({ data: { contratos: [] } }) }))
vi.mock('./BuscarEquipoSelect', () => ({ BuscarEquipoSelect: () => null }))

const EQUIPO = {
  id: 756, codigo_institucional: '903001', contrato_vigencia_id: null, modelo: 'OptiPlex 3000',
  tipo: { nombre: 'Computador' }, marca: { nombre: 'DELL' },
} as BienInformatico

const TICKET: TicketRecienteEquipo = {
  id: 9, folio: 'TIC-2026-00006', resuelto_en: '2026-12-10', equipo: '903001', mantenimiento: null, puede_ver: true,
}

function abrir(rol: keyof typeof permisosPorRol, bien?: BienInformatico) {
  useAuthStore.setState({
    isAuthenticated: true,
    usuario: {
      id: 7, email: `prueba.${rol}@gadpe.test`, usuario_ti: `prueba.${rol}`, nombre_completo: 'Luis Quiñónez',
      roles: [rol], permisos: permisosPorRol[rol],
    },
  })
  render(
    <MantineProvider theme={theme} env="test">
      <MantenimientoModal opened onClose={() => {}} bien={bien} />
    </MantineProvider>,
  )
}

/** El que se escribe: el Select de Mantine también etiqueta su lista de opciones. */
const campoTecnico = () => screen.getAllByLabelText('Técnico').find((el) => el.tagName === 'INPUT') as HTMLInputElement

const casilla = () => screen.queryByRole('checkbox', { name: /Es del ticket/ })

afterEach(() => {
  cleanup()
  mocks.tecnicosPedidos = []
  mocks.reciente = null
  mocks.registrar.mockReset()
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

  it('sin un ticket reciente del equipo no hay aviso', () => {
    abrir('tecnico-dtic', EQUIPO)

    expect(screen.queryByRole('alert')).toBeNull()
  })

  it('el ticket que ya dejó su mantenimiento: avisa que ya quedó y no ofrece ligarlo', () => {
    mocks.reciente = { ...TICKET, mantenimiento: 'Correctivo' }
    abrir('jefe-tic', EQUIPO)

    expect(screen.getByRole('alert').textContent).toContain(
      'El equipo 903001 ya tiene un mantenimiento correctivo del ticket TIC-2026-00006, resuelto el 10/12/2026.',
    )
    // Quien puede abrir el ticket lo tiene a un clic, en otra pestaña.
    expect(screen.getByRole('link', { name: 'TIC-2026-00006' }).getAttribute('href')).toBe('/tic/tickets/9')
    expect(casilla()).toBeNull()
  })

  it('el que se resolvió sin mantenimiento: se marca y el registro va ligado a él', async () => {
    mocks.registrar.mockResolvedValue({ id: 30 })
    mocks.reciente = { ...TICKET, puede_ver: false }
    abrir('tecnico-dtic', EQUIPO)

    expect(screen.getByRole('alert').textContent).toContain('se resolvió el 10/12/2026 sin dejar mantenimiento')
    // El técnico no abre un ticket que no tiene asignado: el folio no es enlace.
    expect(screen.queryByRole('link')).toBeNull()

    fireEvent.click(casilla() as HTMLElement)
    fireEvent.change(screen.getByLabelText('Qué se hizo', { exact: false }), { target: { value: 'Cambio de la fuente de poder.' } })
    fireEvent.click(screen.getByRole('button', { name: 'Registrar mantenimiento' }))

    await waitFor(() => expect(mocks.registrar).toHaveBeenCalledWith(expect.objectContaining({ bien_informatico_id: 756, ticket_id: 9 })))
  })
})
