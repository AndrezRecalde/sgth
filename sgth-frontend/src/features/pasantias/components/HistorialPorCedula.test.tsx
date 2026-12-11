// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest'
import { fireEvent, render, screen } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { theme } from '@/config/mantine.theme'
import type { PasanteEncontrado } from '../services/tiposPasantia'
import { HistorialPorCedula } from './HistorialPorCedula'

/*
| El historial por cédula: busca el documento y, si no tiene pasantías, lo
| dice, y si es de un servidor, también.
*/

let encontrado: PasanteEncontrado | undefined
const buscar = vi.fn()

vi.mock('next/navigation', () => ({ useRouter: () => ({ push: vi.fn() }) }))
vi.mock('../hooks/usePasantias', () => ({
  useBuscarPasante: () => ({ mutate: buscar, isPending: false, data: encontrado }),
}))

const montar = () => render(<MantineProvider theme={theme}><HistorialPorCedula /></MantineProvider>)

describe('HistorialPorCedula', () => {
  it('busca el documento escrito, sin espacios', () => {
    encontrado = undefined
    montar()

    fireEvent.change(screen.getByLabelText('Cédula o pasaporte'), { target: { value: ' 0801234567 ' } })
    fireEvent.click(screen.getByRole('button', { name: 'Buscar' }))
    expect(buscar).toHaveBeenCalledWith('0801234567')
  })

  it('sin pasantías, lo dice, y nombra al servidor si lo es', () => {
    encontrado = { pasante: null, servidor: 'Valencia Rosa', pasantias: [] }
    montar()

    expect(screen.getByText(/no tiene ninguna pasantía registrada/)).toBeTruthy()
    expect(screen.getByText(/Es de un servidor con vínculo vigente: Valencia Rosa/)).toBeTruthy()
  })
})
