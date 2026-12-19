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
| equipo. La solución es para el usuario y el diagnóstico para el informe que
| se firma: el diagnóstico no se copia de la solución.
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

const SOLUCION = 'Su computador no tiene reparación; se propuso su baja al jefe de TIC.'
const DIAGNOSTICO = 'La placa madre no enciende; el repuesto ya no se fabrica.'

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
  it('cada campo dice para quién es, y la baja va con el resto al resolver', async () => {
    mocks.resolver.mockResolvedValue({})
    abrir(permisosPorRol['tecnico-dtic'])

    expect(screen.getByText('La lee el usuario al confirmar: escríbala para él.')).toBeTruthy()
    fireEvent.change(screen.getByLabelText('Solución', { exact: false }), { target: { value: SOLUCION } })
    fireEvent.click(interruptor() as HTMLElement)

    // Con la baja, al usuario se le dice qué pasa con su equipo; lo técnico va aparte, sin copiarse.
    expect(screen.getByText('La lee el usuario: dígale qué pasa con su equipo. El detalle técnico va en el diagnóstico.')).toBeTruthy()
    expect(diagnostico().value).toBe('')
    fireEvent.change(diagnostico(), { target: { value: DIAGNOSTICO } })
    fireEvent.click(screen.getByRole('button', { name: 'Resolver' }))

    await waitFor(() => expect(mocks.resolver).toHaveBeenCalledWith({
      id: 41,
      data: expect.objectContaining({
        solucion: SOLUCION, proponer_baja: true, baja_motivo: 'dano_irreparable',
        baja_diagnostico: DIAGNOSTICO, baja_recomendacion: null,
      }),
    }))
  })

  it('un diagnóstico corto no se manda', async () => {
    abrir(permisosPorRol['tecnico-dtic'])

    fireEvent.change(screen.getByLabelText('Solución', { exact: false }), { target: { value: SOLUCION } })
    fireEvent.click(interruptor() as HTMLElement)
    fireEvent.change(diagnostico(), { target: { value: 'No tiene arreglo.' } })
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

describe('ResolverTicketModal: el mantenimiento que se pidió (2026-12-18)', () => {
  const PEDIDO = {
    ...TICKET, categoria: { ...TICKET.categoria!, es_hardware: false },
    tipo_mantenimiento: 'repotenciacion', cierra_al_resolver: true,
  } as Ticket

  it('arranca en el tipo previsto y lo deja aunque la categoría no sea de hardware', async () => {
    mocks.resolver.mockResolvedValue({})
    abrir(permisosPorRol['tecnico-dtic'], PEDIDO)

    expect((screen.getByRole('radio', { name: 'Repotenciación' }) as HTMLInputElement).checked).toBe(true)
    expect(screen.getByText('El equipo no tiene custodio que confirme: el ticket se cierra al resolverlo.')).toBeTruthy()
    expect(screen.getByText('Queda en el ticket y en el historial del equipo: no tiene custodio que la confirme.')).toBeTruthy()
    fireEvent.change(screen.getByLabelText('Solución', { exact: false }), { target: { value: 'Se cambió el disco por un SSD de 480 GB.' } })
    fireEvent.click(screen.getByRole('button', { name: 'Resolver' }))

    await waitFor(() => expect(mocks.resolver).toHaveBeenCalled())
    expect(mocks.resolver.mock.calls[0][0].data).toMatchObject({ registrar_mantenimiento: true, tipo_mantenimiento: 'repotenciacion' })
  })

  it('sin tipo previsto arranca en correctivo y también ofrece la repotenciación', () => {
    abrir(permisosPorRol['tecnico-dtic'])

    expect((screen.getByRole('radio', { name: 'Correctivo' }) as HTMLInputElement).checked).toBe(true)
    expect(screen.getByRole('radio', { name: 'Repotenciación' })).toBeTruthy()
  })
})
