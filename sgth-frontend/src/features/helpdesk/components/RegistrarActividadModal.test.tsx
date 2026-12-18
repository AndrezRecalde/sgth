// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { theme } from '@/config/mantine.theme'
import { hoyIso } from '@/lib/fecha'
import type { CatalogosHelpdesk } from '../services/tipos'
import { RegistrarActividadModal } from './RegistrarActividadModal'

/*
| Registrar una actividad relevante (2026-12-14): lo que el Jefe de TIC le
| pidió al técnico. El formulario dice quién la pidió y cuándo, con una
| referencia opcional; ya no pregunta cómo (2026-12-14). Ya realizada, pide el
| día y lo que se hizo.
*/

const mocks = vi.hoisted(() => ({
  jefe: { servidor_id: 8, nombre: 'Mariana Estupiñán', es_usted: false } as CatalogosHelpdesk['jefe_tic'],
  registrar: vi.fn(),
}))
vi.mock('../hooks/useTickets', () => ({ useCatalogosHelpdesk: () => ({ data: { jefe_tic: mocks.jefe } }) }))
vi.mock('../hooks/useTicketsTic', () => ({
  useTicketTicMutations: () => ({ registrarActividad: { isPending: false, mutateAsync: mocks.registrar } }),
}))
vi.mock('@/features/inventario-ti/components/BuscarEquipoSelect', () => ({ BuscarEquipoSelect: () => null }))
vi.mock('@/features/expediente/components/ZonaArchivo', () => ({ ZonaArchivo: () => null }))

function abrir() {
  render(
    <MantineProvider theme={theme} env="test">
      <RegistrarActividadModal opened onClose={() => {}} onCreado={() => {}} />
    </MantineProvider>,
  )
}

const escribir = (etiqueta: string, valor: string) =>
  fireEvent.change(screen.getByLabelText(etiqueta, { exact: false }), { target: { value: valor } })

beforeEach(() => {
  mocks.jefe = { servidor_id: 8, nombre: 'Mariana Estupiñán', es_usted: false }
  mocks.registrar.mockReset().mockResolvedValue({ id: 5 })
})
afterEach(cleanup)

describe('Registrar una actividad relevante', () => {
  it('dice quién la pidió y no pregunta cómo; la referencia está siempre, opcional', () => {
    abrir()

    expect(screen.getByText('Mariana Estupiñán')).toBeTruthy()
    expect(screen.queryByText('¿Cómo se la pidió?')).toBeNull()
    expect(screen.queryByLabelText('Por correo')).toBeNull()
    expect(screen.getByLabelText('Referencia')).toBeTruthy()
  })

  it('ya realizada, pide el día y lo que hizo', () => {
    abrir()

    expect(screen.queryByLabelText('¿Qué hizo?', { exact: false })).toBeNull()
    fireEvent.click(screen.getByRole('switch', { name: /Ya la realicé/ }))
    expect(screen.getByLabelText('¿Qué hizo?', { exact: false })).toBeTruthy()
    expect(screen.getByLabelText('Día en que la realizó', { exact: false })).toBeTruthy()
  })

  it('manda lo que se pidió, con la referencia o sin ella', async () => {
    abrir()
    escribir('Asunto', 'Respaldo de los buzones')
    escribir('¿Qué le pidieron?', 'Sacar el respaldo antes de la migración del servidor.')
    fireEvent.click(screen.getByRole('button', { name: 'Registrar' }))

    await waitFor(() => expect(mocks.registrar).toHaveBeenCalledTimes(1))
    const enviado = mocks.registrar.mock.calls[0][0]
    expect(enviado).toMatchObject({ asunto: 'Respaldo de los buzones', referencia_pedido: null, pedido_en: hoyIso(), realizada: false })
    expect(enviado).not.toHaveProperty('medio_pedido')

    escribir('Referencia', 'GADPE-TIC-2026-0145-M')
    fireEvent.click(screen.getByRole('button', { name: 'Registrar' }))
    await waitFor(() => expect(mocks.registrar).toHaveBeenCalledTimes(2))
    expect(mocks.registrar.mock.calls[1][0]).toMatchObject({ referencia_pedido: 'GADPE-TIC-2026-0145-M' })
  })

  it('sin jefe en la estructura, lo avisa y no deja registrar', () => {
    mocks.jefe = null
    abrir()

    expect(screen.getByText(/no tiene jefe en la estructura orgánica/)).toBeTruthy()
    expect(screen.getByRole('button', { name: 'Registrar' }).hasAttribute('disabled')).toBe(true)
  })
})
