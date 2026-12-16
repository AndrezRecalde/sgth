// @vitest-environment jsdom
import { describe, expect, it } from 'vitest'
import { render, screen } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { theme } from '@/config/mantine.theme'
import type { ServidorBusqueda } from '@/types/api'
import { ServidorEncabezadoBasico } from './ServidorEncabezadoBasico'

/*
| La cabecera de «Familia y condición» (2026-12-16): el aspecto de la del
| expediente, con lo que ve Trabajo Social —nombre, unidad y cédula, e
| iniciales en vez de la foto—, sin datos del vínculo.
*/

const servidor = {
  id: 39,
  cedula: '0812345607',
  nombre: 'Nelson',
  apellido: 'Arroyo',
  regimen_laboral: 'losep',
  unidad_administrativa: { id: 4, nombre: 'Gestión Administrativa' },
} as ServidorBusqueda

function montar(s: ServidorBusqueda) {
  return render(
    <QueryClientProvider client={new QueryClient()}>
      <MantineProvider theme={theme}>
        <ServidorEncabezadoBasico servidor={s} />
      </MantineProvider>
    </QueryClientProvider>,
  )
}

describe('ServidorEncabezadoBasico', () => {
  it('muestra el nombre, la unidad, la cédula y las iniciales', () => {
    montar(servidor)

    expect(screen.getByText('Arroyo Nelson')).toBeTruthy()
    expect(screen.getByText('Gestión Administrativa')).toBeTruthy()
    expect(screen.getByText('Cédula 0812345607')).toBeTruthy()
    expect(screen.getByText('NA')).toBeTruthy()
  })

  it('no pinta el régimen aunque el buscador lo traiga', () => {
    montar(servidor)

    expect(screen.queryByText(/LOSEP/i)).toBeNull()
  })

  it('sin unidad, lo dice', () => {
    montar({ ...servidor, unidad_administrativa: null } as ServidorBusqueda)

    expect(screen.getByText('Sin unidad administrativa')).toBeTruthy()
  })
})
