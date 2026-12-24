// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { fireEvent, render, screen, within } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import type { DataTableColumn } from 'mantine-datatable'
import { theme } from '@/config/mantine.theme'
import type { CalendarioDeFeriados, DiaNoLaborable } from '@/features/asistencia/services/feriadoService'
import { FeriadosView } from './FeriadosView'

/*
| La pantalla «Feriados» (docs/diseno-feriados.md, sección 4): qué enseña a
| quien gestiona, a quien consulta y en un año cerrado. Lo que se puede hacer
| viene del backend; aquí, que la pantalla lo respete.
*/

const estado = vi.hoisted(() => ({ datos: undefined as CalendarioDeFeriados | undefined, pedidos: [] as (number | null)[] }))

vi.mock('@/features/asistencia/services/feriadoService', () => ({
  feriadoService: {
    ver: (anio: number | null) => {
      estado.pedidos.push(anio)
      return Promise.resolve(estado.datos)
    },
  },
}))

// mantine-datatable no pinta sus filas en jsdom: una por registro, con cada
// celda de sus columnas.
vi.mock('@/components/ui', async (original) => ({
  ...(await original<typeof import('@/components/ui')>()),
  SgthTable: ({ records, columns }: { records: DiaNoLaborable[]; columns: DataTableColumn<DiaNoLaborable>[] }) => (
    <div>
      {records.map((r, i) => (
        <div key={r.clave} data-testid={r.clave}>
          {columns.map((c) => <div key={String(c.accessor)}>{c.render?.(r, i)}</div>)}
        </div>
      ))}
    </div>
  ),
}))

const dia = (cambios: Partial<DiaNoLaborable>): DiaNoLaborable => ({
  clave: 'f1', anio: 2027, nombre: 'Primer Grito de Independencia', tipo: 'nacional', tipo_etiqueta: 'Nacional',
  fecha: '2027-08-10', descanso: '2027-08-09', trasladado: true, norma: null, se_repite: true,
  puede_cambiar: true, puede_quitar: false, ...cambios,
})

const CALENDARIO: CalendarioDeFeriados = {
  anio: 2027, anios: [2026, 2027, 2028], cerrado: false, por_confirmar: true, puede_gestionar: true,
  confirmado_en: null, confirmado_por: null, norma: null,
  dias: [
    dia({}),
    dia({ clave: 'f2', nombre: 'Año Nuevo', anio: 2028, fecha: '2028-01-01', descanso: '2027-12-31', puede_cambiar: false }),
  ],
}

function pintar(cambios: Partial<CalendarioDeFeriados> = {}) {
  estado.datos = { ...CALENDARIO, ...cambios }
  render(
    <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
      <MantineProvider theme={theme}><FeriadosView /></MantineProvider>
    </QueryClientProvider>,
  )
}

describe('la pantalla de feriados', () => {
  beforeEach(() => { estado.pedidos = [] })

  it('enseña la fecha, el día en que se descansa y de qué calendario es', async () => {
    pintar()

    const agosto = within(await screen.findByTestId('f1'))
    expect(agosto.getByText('Primer Grito de Independencia')).toBeTruthy()
    // El 10 cae martes y se descansa el lunes 9.
    expect(agosto.getByText('09/08/2027')).toBeTruthy()
    expect(agosto.getByText('lunes')).toBeTruthy()
    expect(agosto.getByText('10/08/2027')).toBeTruthy()
    expect(agosto.getByText('martes')).toBeTruthy()
    expect(agosto.getByText('Trasladado')).toBeTruthy()
    expect(agosto.getByRole('button')).toBeTruthy()

    // El Año Nuevo que se adelanta es del otro calendario: aquí no se cambia.
    const anioNuevo = within(screen.getByTestId('f2'))
    expect(anioNuevo.getByText('Del calendario de 2028')).toBeTruthy()
    expect(anioNuevo.queryByRole('button')).toBeNull()
    // Sin elegir año, lo decide el backend.
    expect(estado.pedidos).toEqual([null])
  })

  it('a quien gestiona le ofrece registrar y confirmar', async () => {
    pintar()

    fireEvent.click(await screen.findByRole('button', { name: 'Confirmar calendario' }))
    expect(await screen.findByLabelText(/Norma del cronograma/)).toBeTruthy()
    expect(screen.getByText('Registrar día no laborable')).toBeTruthy()
  })

  it('a quien consulta le dice que está sin confirmar, sin botones', async () => {
    pintar({ puede_gestionar: false })

    expect(await screen.findByText('El calendario de 2027 está sin confirmar')).toBeTruthy()
    expect(screen.queryByRole('button', { name: 'Confirmar calendario' })).toBeNull()
    expect(screen.queryByText('Registrar día no laborable')).toBeNull()
  })

  it('confirmado, dice quién, cuándo y con qué norma', async () => {
    pintar({ por_confirmar: false, confirmado_en: '2026-12-28T15:00:00+00:00', confirmado_por: 'ZETA BETO', norma: 'Decreto 600' })

    expect(await screen.findByText('Confirmado por ZETA BETO el 28/12/2026, con Decreto 600.')).toBeTruthy()
    expect(screen.getByRole('button', { name: 'Cambiar la norma' })).toBeTruthy()
  })

  it('un año cerrado es solo de consulta', async () => {
    pintar({ anio: 2026, cerrado: true, por_confirmar: false, puede_gestionar: false })

    expect(await screen.findByText('El calendario de 2026 es solo de consulta.')).toBeTruthy()
    expect(screen.queryByText('Registrar día no laborable')).toBeNull()
  })
})
