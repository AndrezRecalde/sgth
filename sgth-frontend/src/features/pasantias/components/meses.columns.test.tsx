// @vitest-environment jsdom
import { describe, expect, it } from 'vitest'
import { fireEvent, render, screen } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { theme } from '@/config/mantine.theme'
import type { MesAsistencia } from '../services/tiposPasantia'
import { getColumnasMeses } from './meses.columns'

/*
| La asistencia mes por mes (docs/diseno-pasantias.md, 6.5). Revisión del #764
| (2026-12-07): un mes que una ampliación del plazo dejó incompleto se ve como
| tal, con sus cifras, y se ofrece completarlo.
*/

const COLUMNAS = getColumnasMeses({ editable: true, puedeVerHojas: false, onConfirmar: () => {}, onDescargarHoja: () => {} })

function mes(cambios: Partial<MesAsistencia> = {}): MesAsistencia {
  return {
    mes: '2027-02', etiqueta: 'febrero de 2027', desde: '2027-02-01', hasta: '2027-02-26',
    confirmable: true, confirmado: false, incompleto: false, confirmado_hasta: null, sin_jornada: false, pendiente: false,
    confirmado_por: null, confirmado_en: null, actividades: null, hoja: null, dias: [],
    horas_total: 60, dias_programados: 10, dias_asistidos: 10, faltas_justificadas: 0, faltas_injustificadas: 0,
    ...cambios,
  }
}

/** Pinta la celda de una columna, como la tabla. */
function celda(accessor: string, m: MesAsistencia) {
  const columna = COLUMNAS.find((c) => c.accessor === accessor)

  return render(<MantineProvider theme={theme} env="test">{columna?.render?.(m, 0)}</MantineProvider>)
}

describe('las columnas de los meses', () => {
  it('dice en qué está cada mes', () => {
    const casos: [Partial<MesAsistencia>, string][] = [
      [{ confirmado: true }, 'Confirmado'],
      [{ incompleto: true, confirmado_hasta: '2027-02-12', pendiente: true }, 'Confirmado hasta el 12/02'],
      [{ pendiente: true }, 'Por confirmar'],
      // Segunda revisión del #764: un mes sin días del horario no se pide.
      [{ sin_jornada: true }, 'Sin días del horario'],
      [{ confirmable: false, dias: [{ fecha: '2027-02-01', dia: 1, programado: true, feriado: false, futuro: true, excepcion: false, horas: 6, falta: null }] }, 'Por venir'],
    ]

    for (const [cambios, texto] of casos) {
      const { unmount } = celda('mes', mes(cambios))
      expect(screen.getByText(texto)).toBeTruthy()
      unmount()
    }
  })

  it('un mes incompleto enseña lo que ya se confirmó y se ofrece completarlo', async () => {
    const incompleto = mes({ incompleto: true, confirmado_hasta: '2027-02-12', pendiente: true })

    const { unmount } = celda('dias_asistidos', incompleto)
    expect(screen.getByText('10 de 10')).toBeTruthy()
    unmount()

    celda('acciones', incompleto)
    fireEvent.click(screen.getByRole('button', { name: 'Acciones de la fila' }))
    expect(await screen.findByText('Completar el mes')).toBeTruthy()
  })

  it('un mes sin confirmar no enseña cifras', () => {
    celda('horas_total', mes({ pendiente: true }))
    expect(screen.getByText('—')).toBeTruthy()
  })
})
