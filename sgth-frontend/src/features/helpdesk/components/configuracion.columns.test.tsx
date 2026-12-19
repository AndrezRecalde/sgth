// @vitest-environment jsdom
import { describe, expect, it } from 'vitest'
import { render, screen } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { theme } from '@/config/mantine.theme'
import type { CategoriaTicketConfig } from '../services/tipos'
import { columnasCategorias } from './configuracion.columns'

/*
| La columna «Al resolver» de las categorías de tickets (#846). Revisión con
| main (2026-12-19): Consumibles decía «Pide el equipo» porque está marcada de
| hardware, pero al resolver un pedido de consumibles nunca se pide el equipo.
*/

const COLUMNAS = columnasCategorias(() => [])

function categoria(cambios: Partial<CategoriaTicketConfig> = {}): CategoriaTicketConfig {
  return {
    id: 1, nombre: 'Hardware', descripcion: null, es_hardware: true, es_consumibles: false,
    tipo_soporte_sugerido: 'soporte_hardware', activa: true, unidad_tic_id: null, unidad_tic: null, tickets_count: 0,
    ...cambios,
  }
}

/** Pinta la celda «Al resolver», como la tabla. */
function alResolver(c: CategoriaTicketConfig) {
  const columna = COLUMNAS.find((col) => col.accessor === 'tipo_soporte_sugerido')

  return render(<MantineProvider theme={theme} env="test">{columna?.render?.(c, 0)}</MantineProvider>)
}

describe('la columna «Al resolver» de las categorías', () => {
  it('una de hardware sugiere su tipo y avisa que pide el equipo', () => {
    alResolver(categoria())

    expect(screen.getByText('Sugiere: Soporte de hardware')).toBeTruthy()
    expect(screen.getByText('Pide el equipo')).toBeTruthy()
  })

  it('Consumibles no dice que pide el equipo, aunque esté marcada de hardware', () => {
    alResolver(categoria({ nombre: 'Consumibles', es_consumibles: true, tipo_soporte_sugerido: null }))

    expect(screen.getByText('Sin sugerencia')).toBeTruthy()
    expect(screen.queryByText('Pide el equipo')).toBeNull()
  })

  it('una que no es de hardware tampoco lo dice', () => {
    alResolver(categoria({ nombre: 'Correo institucional', es_hardware: false, tipo_soporte_sugerido: 'soporte_usuarios' }))

    expect(screen.getByText('Sugiere: Soporte a usuarios')).toBeTruthy()
    expect(screen.queryByText('Pide el equipo')).toBeNull()
  })
})
