// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from 'vitest'
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import permisosPorRol from '@/test/permisos-por-rol.json'
import { theme } from '@/config/mantine.theme'
import { useAuthStore } from '@/store/auth.store'
import type { Ticket } from '../services/tipos'
import type { ContratoParaEscalar } from '../services/tiposProveedor'
import { EscalarTicketModal } from './EscalarTicketModal'

/*
| Escalar al proveedor (2026-12-19, §4.2): el nivel 3 pide el contrato
| vigente, con el del equipo elegido de entrada, y el diagnóstico de TIC. Uno
| de otro contrato avisa que el equipo no figura en él; uno cuyo administrador
| no recibiría el aviso no se puede elegir. Un pedido de consumibles no va al
| proveedor.
*/

const mocks = vi.hoisted(() => ({ alProveedor: vi.fn(), contratos: [] as ContratoParaEscalar[] }))
vi.mock('../hooks/useTicketsTic', () => ({
  useTicketTicMutations: () => ({ escalar: { isPending: false, mutateAsync: vi.fn() } }),
}))
vi.mock('../hooks/useTickets', () => ({ useCatalogosHelpdesk: () => ({ data: undefined }) }))
vi.mock('../hooks/useProveedorTicket', () => ({
  useProveedorMutations: () => ({ escalar: { isPending: false, mutateAsync: mocks.alProveedor } }),
  useContratosParaEscalar: () => ({ data: mocks.contratos, isLoading: false }),
}))
vi.mock('@/features/inventario-ti/components/BuscarEquipoSelect', () => ({ BuscarEquipoSelect: () => null }))

const contrato = (id: number, proceso: string, cambios: Partial<ContratoParaEscalar> = {}): ContratoParaEscalar => ({
  id, proceso, tipo_contrato: 'subasta_inversa_electronica', tipo_contrato_etiqueta: 'Subasta Inversa Electrónica', proveedor: `Proveedor ${id}`,
  fecha_fin: '2027-06-01', administrador: 'Quiñónez Carlos', cubre_el_equipo: false, aviso_administrador: null, ...cambios,
})

const TICKET = {
  id: 12, folio: 'TIC-2026-00012', nivel: 2, es_actividad_relevante: false, unidad_tic: null,
  categoria: { id: 3, nombre: 'Hardware', es_hardware: true, es_consumibles: false },
  bien: { id: 1, codigo_institucional: '001774', tipo: 'Computador', marca: 'DELL', modelo: 'OPTIPLEX 7480' },
} as Ticket

function abrir(ticket: Ticket = TICKET) {
  useAuthStore.setState({
    isAuthenticated: true,
    usuario: { id: 7, email: 'prueba.tecnico-dtic@gadpe.test', roles: ['tecnico-dtic'], permisos: permisosPorRol['tecnico-dtic'] },
  })
  render(<MantineProvider theme={theme} env="test"><EscalarTicketModal ticket={ticket} onClose={() => {}} /></MantineProvider>)
}

const contratoElegido = () => screen.getByLabelText('Contrato', { exact: false, selector: 'input' }) as HTMLInputElement
const radio = (nombre: string) => screen.getByRole('radio', { name: nombre }) as HTMLInputElement

afterEach(() => {
  cleanup()
  mocks.alProveedor.mockReset()
})

describe('EscalarTicketModal: al proveedor', () => {
  it('en el nivel 2, abre en el proveedor con el contrato del equipo, y escala con el diagnóstico', async () => {
    mocks.contratos = [contrato(13, 'SIE-GADPE-018-2021', { cubre_el_equipo: true }), contrato(14, 'RE-2026-07')]
    mocks.alProveedor.mockResolvedValue({})
    abrir()

    expect(radio('3 · Proveedor').checked).toBe(true)
    expect(radio('2 · Especialista').disabled).toBe(true)
    await waitFor(() => expect(contratoElegido().value).toBe('SIE-GADPE-018-2021 · Proveedor 13'))

    fireEvent.change(screen.getByLabelText('Diagnóstico de TIC', { exact: false }), {
      target: { value: 'La fuente de poder no entrega voltaje en ninguna salida.' },
    })
    fireEvent.click(screen.getByRole('button', { name: 'Escalar al proveedor' }))

    await waitFor(() => expect(mocks.alProveedor).toHaveBeenCalledWith({
      id: 12, data: { contrato_vigencia_id: 13, diagnostico: 'La fuente de poder no entrega voltaje en ninguna salida.', bien_informatico_id: null },
    }))
  })

  it('otro contrato avisa que el equipo no figura en él; uno sin quien reciba el aviso no se elige', async () => {
    mocks.contratos = [
      contrato(13, 'SIE-GADPE-018-2021', { cubre_el_equipo: true }),
      contrato(14, 'RE-2026-07'),
      contrato(15, 'IC-2026-004', { aviso_administrador: 'El administrador del contrato no tiene cuenta en el SGTH: no recibiría el aviso.' }),
    ]
    abrir()
    await waitFor(() => expect(contratoElegido().value).toContain('SIE-GADPE-018-2021'))

    fireEvent.click(contratoElegido())
    expect(screen.getByText('El administrador del contrato no tiene cuenta en el SGTH: no recibiría el aviso.')).toBeTruthy()
    expect(screen.getByRole('option', { name: /IC-2026-004/ }).hasAttribute('data-combobox-disabled')).toBe(true)
    fireEvent.click(screen.getByRole('option', { name: /RE-2026-07/ }))

    expect(await screen.findByText(/El equipo 001774 no figura en ese contrato/)).toBeTruthy()
  })

  it('sin contratos vigentes, lo dice y no deja escalar al proveedor', () => {
    mocks.contratos = []
    abrir()

    expect(screen.getByText('No hay contratos vigentes')).toBeTruthy()
    expect((screen.getByRole('button', { name: 'Escalar al proveedor' }) as HTMLButtonElement).disabled).toBe(true)
  })

  it('un pedido de consumibles no va al proveedor', () => {
    mocks.contratos = [contrato(13, 'SIE-GADPE-018-2021', { cubre_el_equipo: true })]
    abrir({ ...TICKET, nivel: 1, categoria: { id: 9, nombre: 'Consumibles', es_hardware: true, es_consumibles: true } })

    expect(radio('3 · Proveedor').disabled).toBe(true)
    expect(radio('2 · Especialista').checked).toBe(true)
    expect(screen.getByText(/Un pedido de consumibles no se escala al proveedor/)).toBeTruthy()
  })
})
