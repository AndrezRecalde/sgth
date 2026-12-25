// @vitest-environment jsdom
import { useState } from 'react'
import { describe, expect, it, vi } from 'vitest'
import { fireEvent, render, screen } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { theme } from '@/config/mantine.theme'
import type { DeclaracionPorPresentar } from '@/types/api'
import { DeclaracionesJuramentadasView } from './DeclaracionesJuramentadasView'

vi.mock('./DeclaracionesRegistradas', () => ({
  DeclaracionesRegistradas: function Registradas() {
    const [buscar, setBuscar] = useState('')
    return <input aria-label="Buscar" value={buscar} onChange={(e) => setBuscar(e.target.value)} />
  },
}))
vi.mock('./EnviosDeDeclaraciones', () => ({ EnviosDeDeclaraciones: () => <p>Lista de envíos</p> }))
vi.mock('./DeclaracionesPorPresentar', () => ({
  DeclaracionesPorPresentar: function PorPresentar({ activa, mesInicial, onRegistrar }: {
    activa: boolean; mesInicial?: string; onRegistrar: (f: DeclaracionPorPresentar) => void
  }) {
    return (
      <button type="button" onClick={() => onRegistrar(FALTA)}>
        Faltan de {mesInicial ?? 'el mes anterior'}{activa ? '' : ', escondida'}
      </button>
    )
  },
}))
vi.mock('./DeclaracionModal', () => ({
  DeclaracionModal: ({ opened, falta, titular }: {
    opened: boolean; falta?: DeclaracionPorPresentar; titular?: { nombre: string }
  }) => (opened ? <p>Registra {falta?.tipo_declaracion ?? 'una nueva'} de {titular?.nombre ?? 'alguien'}</p> : null),
}))
vi.mock('./ArchivoContraloriaModal', () => ({
  ArchivoContraloriaModal: ({ opened, onGenerado }: { opened: boolean; onGenerado: () => void }) =>
    opened ? <button type="button" onClick={onGenerado}>Terminar de generar</button> : null,
}))

const FALTA: DeclaracionPorPresentar = {
  id: 'fin_gestion-4', servidor: { id: 7, nombre: 'Bone Luis', cedula: '0800000001' }, tipo_declaracion: 'fin_gestion',
  contrato_id: 4, vinculo: 'Servicios Profesionales', cargo: null, fecha: '2026-01-15', limite: '2026-02-12', dias_restantes: 3,
}

const pintar = (props: React.ComponentProps<typeof DeclaracionesJuramentadasView> = {}) => render(
  <MantineProvider theme={theme} env="test"><DeclaracionesJuramentadasView {...props} /></MantineProvider>,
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

  it('escondida, «Por presentar» no consulta', () => {
    pintar()
    screen.getByText('Faltan de el mes anterior, escondida')

    fireEvent.click(screen.getByRole('tab', { name: 'Por presentar' }))
    screen.getByText('Faltan de el mes anterior')
  })

  it('desde el Inicio abre en la pestaña y el mes que dice la dirección', () => {
    pintar({ destino: { pestana: 'por-presentar', mes: '2026-01' } })

    expect(screen.getByRole('tab', { name: 'Por presentar' }).getAttribute('aria-selected')).toBe('true')
    screen.getByText('Faltan de 2026-01')
  })

  it('registrar una que falta abre el formulario con esa fila; el botón de arriba, vacío', () => {
    pintar({ destino: { pestana: 'por-presentar' } })
    fireEvent.click(screen.getByRole('button', { name: /^Faltan de/ }))
    screen.getByText('Registra fin_gestion de Bone Luis')

    fireEvent.click(screen.getByRole('button', { name: 'Registrar declaración' }))
    screen.getByText('Registra una nueva de alguien')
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
