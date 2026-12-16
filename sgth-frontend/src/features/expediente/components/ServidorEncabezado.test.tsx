// @vitest-environment jsdom
import { describe, expect, it } from 'vitest'
import { render, screen } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { theme } from '@/config/mantine.theme'
import type { EncabezadoServidor } from '@/types/api'
import { ServidorEncabezado } from './ServidorEncabezado'

/*
| La cabecera del expediente. Desde el 2026-12-16 la usa también «Familia y
| condición» de Trabajo Social, con lo que trae `datos-personales`: el cargo,
| la unidad, el régimen, el nombramiento y los años de servicio, sin foto
| (la ve quien abre el expediente) y con el nombre como primera línea.
*/

const deTrabajoSocial: EncabezadoServidor = {
  nombre: 'Nelson',
  apellido: 'Arroyo',
  regimen_laboral: 'losep',
  anios_servicio: 9,
  unidad_administrativa: { nombre: 'Unidad vieja' },
  puesto: { cargo: { nombre: 'Cargo del puesto' } },
  contrato_vigente: {
    tipo_nombramiento: 'nombramiento_permanente',
    unidad_administrativa: { nombre: 'Gestión Administrativa' },
    puesto: { cargo: { nombre: 'Asistente Administrativo' } },
  },
}

function montar(servidor: EncabezadoServidor, conNombre?: boolean) {
  return render(
    <QueryClientProvider client={new QueryClient()}>
      <MantineProvider theme={theme}>
        <ServidorEncabezado servidor={servidor} conNombre={conNombre} />
      </MantineProvider>
    </QueryClientProvider>,
  )
}

describe('ServidorEncabezado', () => {
  it('con los datos de Trabajo Social pinta lo mismo que en el expediente', () => {
    montar(deTrabajoSocial, true)

    expect(screen.getByText('Arroyo Nelson')).toBeTruthy()
    // El cargo y la unidad del vínculo ganan sobre los del puesto.
    expect(screen.getByText('Asistente Administrativo')).toBeTruthy()
    expect(screen.getByText('Gestión Administrativa')).toBeTruthy()
    expect(screen.getByText('LOSEP')).toBeTruthy()
    expect(screen.getByText(/nombramiento permanente/i)).toBeTruthy()
    expect(screen.getByText('9 años de servicio')).toBeTruthy()
    // Sin foto, las iniciales.
    expect(screen.getByText('NA')).toBeTruthy()
  })

  it('sin conNombre, como en el expediente, no repite el nombre del título', () => {
    montar(deTrabajoSocial)

    expect(screen.queryByText('Arroyo Nelson')).toBeNull()
    expect(screen.getByText('Asistente Administrativo')).toBeTruthy()
  })

  it('sin vínculo, cae en el cargo y la unidad del puesto', () => {
    montar({ ...deTrabajoSocial, contrato_vigente: null }, true)

    expect(screen.getByText('Cargo del puesto')).toBeTruthy()
    expect(screen.getByText('Unidad vieja')).toBeTruthy()
  })
})
