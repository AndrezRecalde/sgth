// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from 'vitest'
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { theme } from '@/config/mantine.theme'
import { hoyIso } from '@/lib/fecha'
import type { Ticket } from '../services/tipos'
import { VeredictoProveedorModal } from './VeredictoProveedorModal'

/*
| El veredicto del proveedor (2026-12-19, §4.6): sin valor de entrada; el
| técnico del proveedor es obligatorio si lo resolvió, porque firma la
| constancia; el estado del equipo, solo con el mantenimiento que deja; y la
| fecha, la de hoy en la hora local.
*/

const mocks = vi.hoisted(() => ({ veredicto: vi.fn() }))
vi.mock('../hooks/useProveedorTicket', () => ({
  useProveedorMutations: () => ({ veredicto: { isPending: false, mutateAsync: mocks.veredicto } }),
}))
vi.mock('@/features/expediente/components/ZonaArchivo', () => ({ ZonaArchivo: () => null }))

const TICKET = { id: 12, folio: 'TIC-2026-00012', tecnico: { id: 7, nombre: 'Mina Luis' } } as Ticket

function abrir() {
  render(<MantineProvider theme={theme} env="test"><VeredictoProveedorModal ticket={TICKET} onClose={() => {}} /></MantineProvider>)
}

const escribir = (etiqueta: string, valor: string) =>
  fireEvent.change(screen.getByLabelText(etiqueta, { exact: false, selector: 'input, textarea' }), { target: { value: valor } })
const enviar = () => fireEvent.click(screen.getByRole('button', { name: 'Registrar el veredicto' }))

afterEach(() => {
  cleanup()
  mocks.veredicto.mockReset()
})

describe('VeredictoProveedorModal', () => {
  it('sin veredicto no se envía, y atendido pide quién atendió por el proveedor', async () => {
    abrir()
    escribir('Resolución del proveedor', 'Cambió la fuente de poder y probó el equipo.')
    enviar()
    expect(await screen.findByText('Elija lo que dijo el proveedor')).toBeTruthy()

    fireEvent.click(screen.getByRole('radio', { name: /Atendido/ }))
    enviar()
    expect(await screen.findByText('Indique quién atendió por el proveedor: firma la constancia')).toBeTruthy()
    expect(mocks.veredicto).not.toHaveBeenCalled()
  })

  it('atendido: con la fecha local de hoy, el técnico y cómo queda el equipo', async () => {
    mocks.veredicto.mockResolvedValue({})
    abrir()
    fireEvent.click(screen.getByRole('radio', { name: /Atendido/ }))
    escribir('Resolución del proveedor', 'Cambió la fuente de poder y probó el equipo.')
    escribir('Quién atendió por el proveedor', 'Jorge Preciado')
    expect(screen.getByLabelText('Cómo queda el equipo', { exact: false, selector: 'input' })).toBeTruthy()
    enviar()

    await waitFor(() => expect(mocks.veredicto).toHaveBeenCalledWith({ id: 12, data: {
      veredicto: 'atendido', resolucion_proveedor: 'Cambió la fuente de poder y probó el equipo.', atendido_en: hoyIso(),
      tecnico_proveedor: 'Jorge Preciado', estado_equipo: null, informe: null,
    } }))
  })

  it('sin arreglo: no pide al técnico del proveedor ni el estado del equipo, y dice que vuelve al técnico', async () => {
    mocks.veredicto.mockResolvedValue({})
    abrir()
    fireEvent.click(screen.getByRole('radio', { name: /Sin arreglo/ }))
    escribir('Resolución del proveedor', 'La placa madre está quemada y ya no se fabrica.')

    expect(screen.queryByLabelText('Cómo queda el equipo', { exact: false, selector: 'input' })).toBeNull()
    expect(screen.getByText('El ticket vuelve a Mina Luis, que recibe el aviso por correo.')).toBeTruthy()
    enviar()

    await waitFor(() => expect(mocks.veredicto).toHaveBeenCalledWith({ id: 12, data: expect.objectContaining({
      veredicto: 'sin_arreglo', tecnico_proveedor: null, estado_equipo: null,
    }) }))
  })
})
