// @vitest-environment jsdom
import { describe, expect, it } from 'vitest'
import { render, screen } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { theme } from '@/config/mantine.theme'
import type { TicketDelEquipo } from '../services/tiposHistorial'
import { columnasTicketsDelEquipo } from './actividadDelEquipo.columns'

/*
| Los tickets del equipo en el Historial de la ficha (D15, 2026-12-19): el folio
| abre el ticket solo a quien lo ve en la bandeja, y el tipo de soporte dice si
| dejó un mantenimiento.
*/

function ticket(cambios: Partial<TicketDelEquipo> = {}): TicketDelEquipo {
  return {
    id: 15, codigo_ticket: 'TIC-2026-00015', fecha: '2026-12-19T10:00:00-05:00', asunto: 'La laptop no enciende',
    estado: 'resuelto', estado_etiqueta: 'Resuelto', tecnico: 'Andrés Quiñónez',
    tipo_soporte: 'correctivo', tipo_soporte_etiqueta: 'Mantenimiento correctivo',
    actividad_relevante: false, dejo_mantenimiento: true, puede_abrir: true,
    ...cambios,
  }
}

/** Pinta una celda, como la tabla. */
function celda(accessor: keyof TicketDelEquipo, t: TicketDelEquipo) {
  const columna = columnasTicketsDelEquipo.find((col) => col.accessor === accessor)

  return render(<MantineProvider theme={theme} env="test">{columna?.render?.(t, 0)}</MantineProvider>)
}

describe('los tickets del equipo', () => {
  it('el folio enlaza al ticket a quien lo puede abrir', () => {
    celda('codigo_ticket', ticket())

    expect(screen.getByRole('link', { name: 'TIC-2026-00015' }).getAttribute('href')).toBe('/tic/tickets/15')
  })

  it('a quien no lo puede abrir, el folio es solo texto', () => {
    celda('codigo_ticket', ticket({ puede_abrir: false }))

    expect(screen.getByText('TIC-2026-00015')).toBeTruthy()
    expect(screen.queryByRole('link')).toBeNull()
  })

  it('el tipo de soporte avisa cuando dejó un mantenimiento', () => {
    celda('tipo_soporte', ticket())

    expect(screen.getByText('Mantenimiento correctivo')).toBeTruthy()
    expect(screen.getByText('Dejó un mantenimiento')).toBeTruthy()
  })

  it('un resuelto antes del tipo de soporte queda sin clasificar', () => {
    celda('tipo_soporte', ticket({ tipo_soporte: null, tipo_soporte_etiqueta: null, dejo_mantenimiento: false }))

    expect(screen.getByText('Sin clasificar')).toBeTruthy()
    expect(screen.queryByText('Dejó un mantenimiento')).toBeNull()
  })

  it('uno en curso todavía no tiene tipo de soporte', () => {
    celda('tipo_soporte', ticket({ estado: 'en_proceso', tipo_soporte: null, tipo_soporte_etiqueta: null, dejo_mantenimiento: false }))

    expect(screen.getByText('—')).toBeTruthy()
  })

  it('una actividad relevante se marca bajo el asunto', () => {
    celda('asunto', ticket({ actividad_relevante: true }))

    expect(screen.getByText('Actividad relevante')).toBeTruthy()
  })
})
