// @vitest-environment jsdom
import { describe, expect, it } from 'vitest'
import { render, screen } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { theme } from '@/config/mantine.theme'
import type { ActividadDelEquipo, ConstatacionDelEquipo } from '../services/tiposHistorial'
import { ResumenDelEquipo } from './ResumenDelEquipo'

/*
| El resumen arriba del Historial de la ficha (D15, 2026-12-19): cuánto se ha
| atendido el equipo en el último año y la última constatación en que se
| encontró, con aviso si una posterior no lo encontró.
*/

const SIN_CONSTATACION: ActividadDelEquipo['constatacion'] = { encontrado: null, no_encontrado_despues: null }

function constatacion(cambios: Partial<ConstatacionDelEquipo> = {}): ConstatacionDelEquipo {
  return {
    id: 4, nombre: 'Piso 2, junio', fecha: '2026-06-19', en_curso: false,
    resultado: 'en_su_lugar', resultado_etiqueta: 'En su lugar', ...cambios,
  }
}

function pintar(resumen: ActividadDelEquipo['resumen'], c: ActividadDelEquipo['constatacion'] = SIN_CONSTATACION) {
  return render(<MantineProvider theme={theme} env="test"><ResumenDelEquipo resumen={resumen} constatacion={c} /></MantineProvider>)
}

describe('el resumen del equipo', () => {
  it('cuenta los tickets y mantenimientos del último año, en plural', () => {
    pintar({ tickets: 5, mantenimientos: 3 })

    expect(screen.getByText('5 tickets y 3 mantenimientos')).toBeTruthy()
  })

  it('y en singular cuando es uno', () => {
    pintar({ tickets: 1, mantenimientos: 0 })

    expect(screen.getByText('1 ticket y 0 mantenimientos')).toBeTruthy()
  })

  it('dice si el equipo nunca pasó por una constatación', () => {
    pintar({ tickets: 0, mantenimientos: 0 })

    expect(screen.getByText('No ha pasado por ninguna constatación.')).toBeTruthy()
  })

  it('enlaza la última constatación en que se encontró', () => {
    pintar({ tickets: 0, mantenimientos: 0 }, { encontrado: constatacion(), no_encontrado_despues: null })

    expect(screen.getByRole('link', { name: 'Piso 2, junio' }).getAttribute('href')).toBe('/tic/inventario/constataciones/4')
    expect(screen.getByText(/En su lugar/)).toBeTruthy()
  })

  it('avisa cuando una constatación posterior no lo encontró', () => {
    pintar({ tickets: 0, mantenimientos: 0 }, {
      encontrado: constatacion(),
      no_encontrado_despues: constatacion({ id: 9, nombre: 'Piso 2, diciembre', fecha: '2026-12-09', resultado: 'no_encontrado' }),
    })

    expect(screen.getByRole('link', { name: 'Piso 2, diciembre' }).getAttribute('href')).toBe('/tic/inventario/constataciones/9')
    expect(screen.getByText(/No se encontró en/)).toBeTruthy()
  })

  it('si nunca se encontró pero una lo dio por no encontrado, lo dice', () => {
    pintar({ tickets: 0, mantenimientos: 0 }, {
      encontrado: null,
      no_encontrado_despues: constatacion({ resultado: 'no_encontrado' }),
    })

    expect(screen.getByText('No se ha encontrado en ninguna.')).toBeTruthy()
    expect(screen.getByText(/No se encontró en/)).toBeTruthy()
  })
})
