// @vitest-environment jsdom
import { useState } from 'react'
import { describe, expect, it, vi } from 'vitest'
import { fireEvent, render, screen } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { theme } from '@/config/mantine.theme'
import { DeclaracionesJuramentadasView } from './DeclaracionesJuramentadasView'

vi.mock('./DeclaracionesRegistradas', () => ({
  DeclaracionesRegistradas: function Registradas() {
    const [buscar, setBuscar] = useState('')
    return <input aria-label="Buscar" value={buscar} onChange={(e) => setBuscar(e.target.value)} />
  },
}))
vi.mock('./EnviosDeDeclaraciones', () => ({ EnviosDeDeclaraciones: () => <p>Lista de envíos</p> }))
vi.mock('./DeclaracionModal', () => ({ DeclaracionModal: () => null }))
vi.mock('./ArchivoContraloriaModal', () => ({
  ArchivoContraloriaModal: ({ opened, onGenerado }: { opened: boolean; onGenerado: () => void }) =>
    opened ? <button type="button" onClick={onGenerado}>Terminar de generar</button> : null,
}))

const pintar = () => render(
  <MantineProvider theme={theme} env="test"><DeclaracionesJuramentadasView /></MantineProvider>,
)

describe('DeclaracionesJuramentadasView', () => {
  it('conserva los filtros de «Registradas» al ir a «Envíos» y volver', () => {
    pintar()
    fireEvent.change(screen.getByLabelText('Buscar'), { target: { value: 'ejemplo' } })

    fireEvent.click(screen.getByRole('tab', { name: 'Envíos' }))
    screen.getByText('Lista de envíos')

    fireEvent.click(screen.getByRole('tab', { name: 'Registradas' }))
    screen.getByDisplayValue('ejemplo')
  })

  it('al generar un archivo pasa a «Envíos» y cierra la ventana', () => {
    pintar()
    expect(screen.queryByText('Lista de envíos')).toBeNull()

    fireEvent.click(screen.getByRole('button', { name: 'Generar archivo' }))
    fireEvent.click(screen.getByRole('button', { name: 'Terminar de generar' }))

    screen.getByText('Lista de envíos')
    expect(screen.queryByRole('button', { name: 'Terminar de generar' })).toBeNull()
  })
})
