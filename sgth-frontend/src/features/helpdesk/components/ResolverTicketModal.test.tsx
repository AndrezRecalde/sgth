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
|
| El tipo de soporte (2026-12-19): obligatorio, sin valor marcado, con la
| sugerencia de la categoría. Los de mantenimiento piden el equipo en
| cualquier categoría, sin «no es del inventario».
*/

const mocks = vi.hoisted(() => ({ resolver: vi.fn() }))
vi.mock('../hooks/useTicketsTic', () => ({
  useTicketTicMutations: () => ({ resolver: { isPending: false, mutateAsync: mocks.resolver } }),
}))
vi.mock('@/features/inventario-ti/components/BuscarEquipoSelect', () => ({
  BuscarEquipoSelect: ({ onChange, error }: { onChange: (id: number) => void; error?: string }) => (
    <>
      <button type="button" onClick={() => onChange(757)}>Elegir equipo</button>
      {error && <p>{error}</p>}
    </>
  ),
}))

const TICKET = {
  id: 41, folio: 'TIC-2026-00041', es_actividad_relevante: false,
  categoria: { id: 3, nombre: 'Hardware', es_hardware: true, es_consumibles: false, tipo_soporte_sugerido: 'soporte_hardware' },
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
const tipo = (nombre: string) => fireEvent.click(screen.getByRole('radio', { name: nombre }))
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
    tipo('Mantenimiento correctivo')
    fireEvent.click(screen.getByRole('button', { name: 'Resolver' }))

    await waitFor(() => expect(mocks.resolver).toHaveBeenCalledWith({
      id: 41,
      data: expect.objectContaining({
        solucion: SOLUCION, tipo_soporte: 'correctivo', proponer_baja: true, baja_motivo: 'dano_irreparable',
        baja_diagnostico: DIAGNOSTICO, baja_recomendacion: null,
      }),
    }))
  })

  it('un diagnóstico corto no se manda', async () => {
    abrir(permisosPorRol['tecnico-dtic'])

    fireEvent.change(screen.getByLabelText('Solución', { exact: false }), { target: { value: SOLUCION } })
    fireEvent.click(interruptor() as HTMLElement)
    fireEvent.change(diagnostico(), { target: { value: 'No tiene arreglo.' } })
    tipo('Mantenimiento correctivo')
    fireEvent.click(screen.getByRole('button', { name: 'Resolver' }))

    expect(await screen.findByText(/Explique el diagnóstico \(mínimo 20 caracteres\)/)).toBeTruthy()
    expect(mocks.resolver).not.toHaveBeenCalled()
  })

  it('sin el interruptor no va nada de la baja', async () => {
    mocks.resolver.mockResolvedValue({})
    abrir(permisosPorRol['tecnico-dtic'])

    fireEvent.change(screen.getByLabelText('Solución', { exact: false }), { target: { value: SOLUCION } })
    tipo('Soporte de hardware')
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

describe('ResolverTicketModal: el tipo de soporte (2026-12-19)', () => {
  const RED = { ...TICKET, bien: null, categoria: { id: 4, nombre: 'Red e internet', es_hardware: false, es_consumibles: false, tipo_soporte_sugerido: null } } as Ticket

  it('es obligatorio, no viene marcado y muestra la sugerencia de la categoría', async () => {
    abrir(permisosPorRol['tecnico-dtic'])

    expect(screen.getByText('La categoría sugiere «Soporte de hardware»: elija lo que hizo.')).toBeTruthy()
    expect(screen.getAllByRole('radio').filter((r) => (r as HTMLInputElement).name && (r as HTMLInputElement).checked)).toHaveLength(0)
    fireEvent.change(screen.getByLabelText('Solución', { exact: false }), { target: { value: 'Se reconectó el mouse del puesto.' } })
    fireEvent.click(screen.getByRole('button', { name: 'Resolver' }))

    expect(await screen.findByText('Elija el tipo de soporte que dio')).toBeTruthy()
    expect(mocks.resolver).not.toHaveBeenCalled()
  })

  it('el soporte de hardware no pide cómo queda el equipo ni deja mantenimiento', async () => {
    mocks.resolver.mockResolvedValue({})
    abrir(permisosPorRol['tecnico-dtic'])
    fireEvent.change(screen.getByLabelText('Solución', { exact: false }), { target: { value: 'Se reconectó el mouse del puesto.' } })
    tipo('Soporte de hardware')

    expect(screen.queryByText(/El equipo 903001 queda/)).toBeNull()
    fireEvent.click(screen.getByRole('button', { name: 'Resolver' }))
    await waitFor(() => expect(mocks.resolver).toHaveBeenCalled())
    expect(mocks.resolver.mock.calls[0][0].data).toMatchObject({ tipo_soporte: 'soporte_hardware', estado_equipo: null })
  })

  it('un mantenimiento pide el equipo aunque la categoría no sea de equipos, sin «no es del inventario»', async () => {
    mocks.resolver.mockResolvedValue({})
    abrir(permisosPorRol['tecnico-dtic'], RED)
    fireEvent.change(screen.getByLabelText('Solución', { exact: false }), { target: { value: 'Se cambió la tarjeta de red del equipo.' } })

    expect(screen.queryByText('Elegir equipo')).toBeNull()
    tipo('Mantenimiento correctivo')
    expect(screen.queryByLabelText('No es un equipo del inventario', { exact: false })).toBeNull()
    fireEvent.click(screen.getByRole('button', { name: 'Resolver' }))
    expect(await screen.findByText('Elija el equipo atendido: el mantenimiento queda en su ficha')).toBeTruthy()

    fireEvent.click(screen.getByText('Elegir equipo'))
    expect(screen.getByText('El equipo queda')).toBeTruthy()
    fireEvent.click(screen.getByRole('button', { name: 'Resolver' }))
    await waitFor(() => expect(mocks.resolver).toHaveBeenCalled())
    expect(mocks.resolver.mock.calls[0][0].data).toMatchObject({ tipo_soporte: 'correctivo', bien_informatico_id: 757, motivo_sin_equipo: null })
  })

  it('un pedido de consumibles ofrece la entrega y no los mantenimientos', () => {
    abrir(permisosPorRol['tecnico-dtic'], { ...TICKET, categoria: { id: 8, nombre: 'Consumibles', es_hardware: true, es_consumibles: true, tipo_soporte_sugerido: null } } as Ticket)

    expect(screen.getByRole('radio', { name: 'Entrega de consumibles' })).toBeTruthy()
    expect(screen.queryByRole('radio', { name: 'Mantenimiento correctivo' })).toBeNull()
    expect(screen.getByText('La categoría sugiere «Entrega de consumibles»: elija lo que hizo.')).toBeTruthy()
  })
})
