// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from 'vitest'
import { cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react'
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
|
| El contrato del equipo (observación del 2026-12-20): con su vigencia y su
| administrador; vencido, o con un administrador sin cuenta, lo dice sin abrir
| la lista y no viene elegido. Si el ticket no tiene equipo, el que se elige
| trae su contrato.
*/

const mocks = vi.hoisted(() => ({
  alProveedor: vi.fn(),
  contratos: [] as ContratoParaEscalar[],
  /** Lo que devuelve el backend con el equipo elegido en el formulario. */
  delElegido: [] as ContratoParaEscalar[],
}))
vi.mock('../hooks/useTicketsTic', () => ({
  useTicketTicMutations: () => ({ escalar: { isPending: false, mutateAsync: vi.fn() } }),
}))
vi.mock('../hooks/useTickets', () => ({ useCatalogosHelpdesk: () => ({ data: undefined }) }))
vi.mock('../hooks/useProveedorTicket', () => ({
  useProveedorMutations: () => ({ escalar: { isPending: false, mutateAsync: mocks.alProveedor } }),
  useContratosParaEscalar: (_ticket: number, bienId: number | null) => ({ data: bienId ? mocks.delElegido : mocks.contratos, isLoading: false }),
}))
vi.mock('@/features/inventario-ti/components/BuscarEquipoSelect', () => ({
  BuscarEquipoSelect: ({ onChange }: { onChange: (id: number) => void }) => (
    <button type="button" onClick={() => onChange(2201)}>Elegir equipo</button>
  ),
}))

const contrato = (id: number, proceso: string, cambios: Partial<ContratoParaEscalar> = {}): ContratoParaEscalar => ({
  id, proceso, tipo_contrato: 'subasta_inversa_electronica', tipo_contrato_etiqueta: 'Subasta Inversa Electrónica', proveedor: `Proveedor ${id}`,
  fecha_inicio: '2021-06-01', fecha_fin: '2027-06-01', vigente: true, administrador: 'Quiñónez Carlos', cubre_el_equipo: false,
  aviso_administrador: null, ...cambios,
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
    // La lista está oculta hasta que Mantine calcula dónde va.
    expect((await screen.findByRole('option', { name: /IC-2026-004/ })).hasAttribute('data-combobox-disabled')).toBe(true)
    fireEvent.click(screen.getByRole('option', { name: /RE-2026-07/ }))

    expect(await screen.findByText(/El equipo 001774 no figura en ese contrato/)).toBeTruthy()
  })

  it('sin contratos vigentes, lo dice y no deja escalar al proveedor', () => {
    mocks.contratos = []
    abrir()

    expect(screen.getByText('No hay contratos vigentes')).toBeTruthy()
    expect((screen.getByRole('button', { name: 'Escalar al proveedor' }) as HTMLButtonElement).disabled).toBe(true)
  })

  it('el contrato del equipo, con su vigencia y su administrador, antes de la lista', async () => {
    mocks.contratos = [contrato(13, 'SIE-GADPE-018-2021', { cubre_el_equipo: true }), contrato(14, 'RE-2026-07')]
    abrir()

    expect(screen.getByText('Contrato del equipo: SIE-GADPE-018-2021')).toBeTruthy()
    expect(screen.getByText('Del 01/06/2021 al 01/06/2027')).toBeTruthy()
    expect(screen.getByText('Vigente')).toBeTruthy()
    expect(screen.getByText('Administrador: Quiñónez Carlos')).toBeTruthy()
    await waitFor(() => expect(contratoElegido().value).toBe('SIE-GADPE-018-2021 · Proveedor 13'))
  })

  it('vencido, lo dice y no viene elegido; se puede escalar con otro vigente', async () => {
    mocks.contratos = [
      contrato(13, 'SIE-GADPE-018-2021', { cubre_el_equipo: true, vigente: false, fecha_fin: '2026-09-30' }),
      contrato(14, 'RE-2026-07'),
    ]
    abrir()

    expect(screen.getByText('Vencido')).toBeTruthy()
    expect(screen.getByText(/El contrato venció el 30\/09\/2026: con él no se puede escalar/)).toBeTruthy()
    expect(contratoElegido().value).toBe('')
    fireEvent.click(contratoElegido())
    expect(screen.getByRole('option', { name: /SIE-GADPE-018-2021/ }).hasAttribute('data-combobox-disabled')).toBe(true)
    expect((screen.getByRole('button', { name: 'Escalar al proveedor' }) as HTMLButtonElement).disabled).toBe(false)
  })

  it('con un administrador que no recibiría el aviso, lo dice sin abrir la lista', () => {
    mocks.contratos = [contrato(13, 'SIE-GADPE-018-2021', {
      cubre_el_equipo: true, aviso_administrador: 'El administrador del contrato no tiene cuenta en el SGTH: no recibiría el aviso.',
    })]
    abrir()

    // En el bloque, fuera de la lista: Mantine deja montadas las opciones aunque esté cerrada.
    const bloque = screen.getByText('Contrato del equipo: SIE-GADPE-018-2021').closest('[role=alert]') as HTMLElement
    expect(within(bloque).getByText('El administrador del contrato no tiene cuenta en el SGTH: no recibiría el aviso.')).toBeTruthy()
    expect(contratoElegido().value).toBe('')
  })

  it('sin equipo en el ticket, el que se elige trae su contrato, elegido', async () => {
    mocks.contratos = [contrato(14, 'RE-2026-07')]
    mocks.delElegido = [contrato(15, 'IC-2026-004', { cubre_el_equipo: true }), contrato(14, 'RE-2026-07')]
    abrir({ ...TICKET, bien: null })

    expect(screen.queryByText(/Contrato del equipo/)).toBeNull()
    fireEvent.click(screen.getByRole('button', { name: 'Elegir equipo' }))

    expect(await screen.findByText('Contrato del equipo: IC-2026-004')).toBeTruthy()
    await waitFor(() => expect(contratoElegido().value).toBe('IC-2026-004 · Proveedor 15'))
  })

  it('al cambiar de equipo, el contrato propuesto para el anterior se vacía', async () => {
    mocks.contratos = [contrato(14, 'RE-2026-07')]
    mocks.delElegido = [contrato(15, 'IC-2026-004', { cubre_el_equipo: true }), contrato(14, 'RE-2026-07')]
    abrir({ ...TICKET, bien: null })
    fireEvent.click(screen.getByRole('button', { name: 'Elegir equipo' }))
    await waitFor(() => expect(contratoElegido().value).toBe('IC-2026-004 · Proveedor 15'))

    // El siguiente equipo está en un contrato cuyo administrador no recibiría el aviso.
    mocks.delElegido = [contrato(16, 'IC-2026-009', { cubre_el_equipo: true, aviso_administrador: 'Sin cuenta.' }), contrato(14, 'RE-2026-07')]
    fireEvent.click(screen.getByRole('button', { name: 'Elegir equipo' }))

    await waitFor(() => expect(contratoElegido().value).toBe(''))
  })

  it('de vuelta al primer equipo, su contrato se propone otra vez', async () => {
    const primero = [contrato(15, 'IC-2026-004', { cubre_el_equipo: true }), contrato(14, 'RE-2026-07')]
    mocks.contratos = [contrato(14, 'RE-2026-07')]
    mocks.delElegido = primero
    abrir({ ...TICKET, bien: null })
    fireEvent.click(screen.getByRole('button', { name: 'Elegir equipo' }))
    await waitFor(() => expect(contratoElegido().value).toBe('IC-2026-004 · Proveedor 15'))

    mocks.delElegido = [contrato(14, 'RE-2026-07')]
    fireEvent.click(screen.getByRole('button', { name: 'Elegir equipo' }))
    await waitFor(() => expect(contratoElegido().value).toBe(''))

    mocks.delElegido = primero
    fireEvent.click(screen.getByRole('button', { name: 'Elegir equipo' }))
    await waitFor(() => expect(contratoElegido().value).toBe('IC-2026-004 · Proveedor 15'))
  })

  it('un equipo sin contrato de vigencia lo dice', () => {
    mocks.contratos = [contrato(14, 'RE-2026-07')]
    abrir()

    expect(screen.getByText(/El equipo no está ligado a un contrato de vigencia tecnológica/)).toBeTruthy()
  })

  it('un pedido de consumibles no va al proveedor', () => {
    mocks.contratos = [contrato(13, 'SIE-GADPE-018-2021', { cubre_el_equipo: true })]
    abrir({ ...TICKET, nivel: 1, categoria: { id: 9, nombre: 'Consumibles', es_hardware: true, es_consumibles: true } })

    expect(radio('3 · Proveedor').disabled).toBe(true)
    expect(radio('2 · Especialista').checked).toBe(true)
    expect(screen.getByText(/Un pedido de consumibles no se escala al proveedor/)).toBeTruthy()
  })
})
