// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from 'vitest'
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import permisosPorRol from '@/test/permisos-por-rol.json'
import { theme } from '@/config/mantine.theme'
import { useAuthStore } from '@/store/auth.store'
import type { Ticket } from '../services/tipos'
import { ResolverTicketModal } from './ResolverTicketModal'

/*
| Proponer la baja del equipo al resolver el ticket (2026-12-16): un
| interruptor para quien trabaja el inventario, con lo que pide la ficha del
| equipo. El diagnóstico arranca con la solución y se corrige aparte.
*/

const mocks = vi.hoisted(() => ({ resolver: vi.fn() }))
vi.mock('../hooks/useTicketsTic', () => ({
  useTicketTicMutations: () => ({ resolver: { isPending: false, mutateAsync: mocks.resolver } }),
}))
vi.mock('@/features/inventario-ti/components/BuscarEquipoSelect', () => ({ BuscarEquipoSelect: () => null }))

const TICKET = {
  id: 41, folio: 'TIC-2026-00041', es_actividad_relevante: false,
  categoria: { id: 3, nombre: 'Hardware', es_hardware: true, es_consumibles: false },
  bien: { id: 756, codigo_institucional: '903001', tipo: 'Computador', marca: 'DELL', modelo: 'OptiPlex 3000' },
} as Ticket

const SOLUCION = 'Se revisó la placa madre: no enciende y el repuesto ya no se fabrica.'

function abrir(permisos: string[], ticket: Ticket = TICKET) {
  useAuthStore.setState({
    isAuthenticated: true,
    usuario: {
      id: 7, email: 'prueba.tecnico-dtic@gadpe.test', usuario_ti: 'prueba.tecnico-dtic', nombre_completo: 'Luis Quiñónez',
      roles: ['tecnico-dtic'], permisos,
    },
  })
  render(
    <MantineProvider theme={theme} env="test">
      <ResolverTicketModal ticket={ticket} onClose={() => {}} />
    </MantineProvider>,
  )
}

const interruptor = () => screen.queryByLabelText('Proponer la baja de este equipo', { exact: false })
const diagnostico = () => screen.getByLabelText('Diagnóstico técnico', { exact: false }) as HTMLTextAreaElement

afterEach(() => {
  cleanup()
  mocks.resolver.mockReset()
})

describe('ResolverTicketModal: proponer la baja', () => {
  it('el diagnóstico arranca con la solución, y la baja va con el resto al resolver', async () => {
    mocks.resolver.mockResolvedValue({})
    abrir(permisosPorRol['tecnico-dtic'])

    fireEvent.change(screen.getByLabelText('Solución', { exact: false }), { target: { value: SOLUCION } })
    fireEvent.click(interruptor() as HTMLElement)

    expect(diagnostico().value).toBe(SOLUCION)
    fireEvent.change(diagnostico(), { target: { value: 'La placa madre no enciende; el repuesto ya no se fabrica.' } })
    fireEvent.click(screen.getByRole('button', { name: 'Resolver' }))

    await waitFor(() => expect(mocks.resolver).toHaveBeenCalledWith({
      id: 41,
      data: expect.objectContaining({
        solucion: SOLUCION, proponer_baja: true, baja_motivo: 'dano_irreparable',
        baja_diagnostico: 'La placa madre no enciende; el repuesto ya no se fabrica.', baja_recomendacion: null,
      }),
    }))
  })

  it('un diagnóstico corto no se manda', async () => {
    abrir(permisosPorRol['tecnico-dtic'])

    fireEvent.change(screen.getByLabelText('Solución', { exact: false }), { target: { value: 'No tiene arreglo.' } })
    fireEvent.click(interruptor() as HTMLElement)
    fireEvent.click(screen.getByRole('button', { name: 'Resolver' }))

    expect(await screen.findByText(/Explique el diagnóstico \(mínimo 20 caracteres\)/)).toBeTruthy()
    expect(mocks.resolver).not.toHaveBeenCalled()
  })

  it('sin el interruptor no va nada de la baja', async () => {
    mocks.resolver.mockResolvedValue({})
    abrir(permisosPorRol['tecnico-dtic'])

    fireEvent.change(screen.getByLabelText('Solución', { exact: false }), { target: { value: SOLUCION } })
    fireEvent.click(screen.getByRole('button', { name: 'Resolver' }))

    await waitFor(() => expect(mocks.resolver).toHaveBeenCalled())
    expect(mocks.resolver.mock.calls[0][0].data).not.toHaveProperty('proponer_baja')
  })

  it('no lo ve quien no trabaja el inventario, ni el ticket sin equipo', () => {
    abrir(permisosPorRol['tecnico-dtic'].filter((p) => !p.endsWith('-inventario-ti')))
    expect(interruptor()).toBeNull()
    cleanup()

    abrir(permisosPorRol['tecnico-dtic'], { ...TICKET, bien: null, categoria: { ...TICKET.categoria!, es_hardware: false } })
    expect(interruptor()).toBeNull()
  })
})
