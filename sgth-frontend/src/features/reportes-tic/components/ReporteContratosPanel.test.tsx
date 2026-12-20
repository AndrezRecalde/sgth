// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { fireEvent, render, screen, within } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import type { DataTableColumn } from 'mantine-datatable'
import { theme } from '@/config/mantine.theme'
import type { ParametrosReporte } from '../services/reportesTicService'
import type { CifrasContrato, ContratoDelReporte, ReporteContratos, RequerimientoDelReporte } from '../services/tiposReporteContratos'
import { ReporteContratosPanel } from './ReporteContratosPanel'

/*
| El reporte por contrato (PR E): las cifras del período, una tabla por
| contrato cuando se ven todos y cada requerimiento con sus días, en
| calendario y en hábiles (D17). Los que siguen con el proveedor dicen hasta
| hoy; los que se cuentan desde la recepción lo dicen (D16). Lo secundario va
| debajo de lo principal, en la misma celda, para que las tablas quepan.
*/

const estado = vi.hoisted(() => ({
  reporte: undefined as ReporteContratos | undefined,
  parametros: [] as ParametrosReporte[],
}))

type Fila = Record<string, unknown>

// `mantine-datatable` no pinta filas en jsdom: los encabezados y una fila por
// registro con las mismas columnas, para probar lo que pinta cada una.
vi.mock('@/components/ui', async (original) => ({
  ...(await original<typeof import('@/components/ui')>()),
  SgthTable: ({ records, columns }: { records: Fila[]; columns: DataTableColumn<Fila>[] }) => (
    <div>
      <div>{columns.map((c) => <span key={String(c.accessor)}>{c.title}</span>)}</div>
      {records.map((r, i) => (
        <div key={i}>
          {columns.map((c) => <div key={String(c.accessor)}>{c.render ? c.render(r, i) : String(r[String(c.accessor)] ?? '')}</div>)}
        </div>
      ))}
    </div>
  ),
}))

vi.mock('../hooks/useReportesTic', () => ({
  useReporteTic: (_reporte: string, parametros: ParametrosReporte) => {
    estado.parametros.push(parametros)
    return { data: estado.reporte, isLoading: false, error: null }
  },
  useContratosDelReporte: () => ({
    data: [
      { id: 1, proceso: 'SIE-GADPE-018-2026', proveedor: 'Compusur S.A.', vigente: true },
      { id: 2, proceso: 'RE-GADPE-004-2025', proveedor: 'Redes S.A.', vigente: false },
    ],
  }),
  useDescargaReporteTic: () => ({ isPending: false, variables: undefined, mutate: vi.fn() }),
}))

const cifras = (c: Partial<CifrasContrato> = {}): CifrasContrato => ({
  requerimientos: 0, resueltos: 0, atendidos: 0, reemplazados: 0, no_cubiertos: 0, sin_arreglo: 0, devueltos: 0, anulados: 0,
  en_curso: 0, dias_promedio: null, dias_maximo: null, dias_habiles_promedio: null, dias_habiles_maximo: null, ...c,
})

const contrato = (id: number, proceso: string, c: Partial<CifrasContrato>): ContratoDelReporte => ({
  id, proceso, tipo: 'Subasta Inversa Electrónica', proveedor: 'Compusur S.A.', administrador: 'Quiñónez Carlos',
  fecha_inicio: '2026-01-01', fecha_fin: '2026-12-31', ...cifras(c),
})

const requerimiento = (r: Partial<RequerimientoDelReporte>): RequerimientoDelReporte => ({
  id: 1, numero: 'RP-2026-0001', contrato_id: 1, contrato: 'SIE-GADPE-018-2026', ticket_id: 10, folio: 'TIC-2026-00010',
  asunto: 'La impresora no imprime', equipo: '902031 · Impresora LaserJet', escalado_en: '2026-10-05T15:00:00+00:00',
  recibido_en: '2026-10-05T20:00:00+00:00', requerimiento_en: '2026-10-06T13:30:00+00:00', atendido_en: '2026-10-12',
  situacion: 'atendido', situacion_etiqueta: 'Atendido', veredicto: 'atendido', tecnico_proveedor: 'Jorge Preciado',
  dias_desde: 'requerimiento', dias: 6, dias_habiles: 3, en_curso: false, ...r,
})

const reporte = (r: Partial<ReporteContratos> = {}): ReporteContratos => ({
  desde: '2026-10-01', hasta: '2026-10-14', contrato_id: null,
  totales: cifras({
    requerimientos: 8, resueltos: 2, atendidos: 1, reemplazados: 1, no_cubiertos: 1, sin_arreglo: 1, devueltos: 1, en_curso: 2,
    dias_promedio: 3.3, dias_maximo: 6, dias_habiles_promedio: 1.8, dias_habiles_maximo: 3,
  }),
  contratos: [
    contrato(2, 'RE-GADPE-004-2025', { requerimientos: 1, sin_arreglo: 1 }),
    contrato(1, 'SIE-GADPE-018-2026', { requerimientos: 7, resueltos: 2, dias_promedio: 3.7, dias_maximo: 6 }),
  ],
  requerimientos: [
    requerimiento({}),
    requerimiento({ id: 2, numero: 'RP-2026-0002', situacion: 'no_cubierto', situacion_etiqueta: 'No cubierto por el contrato', dias_desde: 'recepcion', dias: 4, dias_habiles: 1 }),
    requerimiento({ id: 4, numero: 'RP-2026-0004', situacion: 'con_proveedor', situacion_etiqueta: 'Con el proveedor', atendido_en: null, dias: 2, dias_habiles: 2, en_curso: true }),
  ],
  ...r,
})

const pintar = () => render(<MantineProvider theme={theme}><ReporteContratosPanel /></MantineProvider>)

const tablaDe = (titulo: string) => {
  const seccion = screen.getByRole('heading', { name: titulo }).closest('.mantine-Card-root')
  if (!(seccion instanceof HTMLElement)) throw new Error(`No está la sección ${titulo}`)
  return seccion
}

beforeEach(() => {
  estado.reporte = reporte()
  estado.parametros = []
})

describe('ReporteContratosPanel', () => {
  it('con todos los contratos muestra las cifras, una fila por contrato y cada requerimiento con su contrato', () => {
    pintar()

    // En singular cuando es uno.
    expect(screen.getByText('2 en curso · 1 devuelto a TIC')).toBeTruthy()
    expect(screen.getByText('1 atendido · 1 reemplazado')).toBeTruthy()
    expect(screen.getByText('1 no cubierto · 1 sin arreglo')).toBeTruthy()
    expect(screen.getByText('3.3')).toBeTruthy()
    expect(screen.getByText('Promedio · 1.8 hábiles · máximo 6')).toBeTruthy()

    const porContrato = tablaDe('Por contrato')
    expect(within(porContrato).getByText('RE-GADPE-004-2025')).toBeTruthy()
    expect(within(porContrato).getByText('3.7 / 6')).toBeTruthy()
    expect(within(porContrato).getAllByText('Administra Quiñónez Carlos')).toHaveLength(2)

    const filas = tablaDe('Requerimientos')
    // Con todos los contratos, cada RP lleva el suyo debajo.
    expect(within(filas).getAllByText('SIE-GADPE-018-2026')).toHaveLength(3)
    expect(within(filas).getByText('6 · 3 hábiles')).toBeTruthy()
    expect(within(filas).getByText('4 · 1 hábil')).toBeTruthy()
    expect(within(filas).getByText('en curso, hasta hoy')).toBeTruthy()
    expect(within(filas).getByText('desde la recepción')).toBeTruthy()
    // Las fechas de después, sin el año si es el mismo.
    expect(within(filas).getAllByText('recibido 05/10')).toHaveLength(3)
    // En la tabla basta «No cubierto»: el reporte ya es del contrato.
    expect(within(filas).getByText('No cubierto')).toBeTruthy()
  })

  it('al elegir un contrato lo pide al backend y deja de mostrar la tabla por contrato', () => {
    pintar()

    const campo = screen.getAllByLabelText('Contrato').find((el): el is HTMLInputElement => el.tagName === 'INPUT')
    if (!campo) throw new Error('Falta el campo «Contrato»')
    fireEvent.click(campo)
    fireEvent.click(screen.getByRole('option', { name: /RE-GADPE-004-2025 \(vencido\)/, hidden: true }))

    expect(estado.parametros.at(-1)).toMatchObject({ desde: expect.any(String), contrato_vigencia_id: '2' })
    expect(screen.queryByText('Por contrato')).toBeNull()
    // Con uno solo, su vigencia y su administrador, como en el PDF.
    expect(screen.getByText(/vigencia del 01\/01\/2026 al 31\/12\/2026 · administra Quiñónez Carlos/)).toBeTruthy()
    expect(within(tablaDe('Requerimientos')).queryByText('SIE-GADPE-018-2026')).toBeNull()
  })

  it('sin requerimientos ni contratos en el período lo dice', () => {
    estado.reporte = reporte({ totales: cifras(), contratos: [], requerimientos: [] })
    pintar()

    expect(screen.getByText('Sin requerimientos en el período')).toBeTruthy()
    expect(screen.getByText('Promedio de los que respondió')).toBeTruthy()
  })
})
