// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { fireEvent, render, screen } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { theme } from '@/config/mantine.theme'
import type { TableAction } from '@/components/ui/TableActions'
import type { DeclaracionPorPresentar } from '@/types/api'
import { buscarPorPresentar, resumenPorPresentar } from '../utils/faltanPorPresentar'
import { DeclaracionesPorPresentar } from './DeclaracionesPorPresentar'
import { getDeclaracionesPorPresentarColumns, plazoParaPresentar } from './declaracionesPorPresentar.columns'

const { consultar } = vi.hoisted(() => ({ consultar: vi.fn() }))
vi.mock('../hooks/useDeclaraciones', () => ({ useDeclaracionesPorPresentar: consultar }))
vi.mock('next/navigation', () => ({ useRouter: () => ({ push: vi.fn() }) }))

const falta = (n: number, cambios: Partial<DeclaracionPorPresentar> = {}): DeclaracionPorPresentar => ({
  id: `inicio_gestion-${n}`, servidor: { id: n, nombre: `Servidor ${n}`, cedula: `08${String(n).padStart(8, '0')}` },
  tipo_declaracion: 'inicio_gestion', contrato_id: n, vinculo: 'Nombramiento Provisional', cargo: 'Analista',
  fecha: '2026-01-12', limite: '2026-01-12', dias_restantes: -24, ...cambios,
})
const ROSA = falta(1, { servidor: { id: 1, nombre: 'Álava Mina Rosa', cedula: '0800000001' } })
const conDatos = (data: DeclaracionPorPresentar[]) =>
  consultar.mockReturnValue({ data, isLoading: false, error: null, refetch: vi.fn() })

const pintar = (nodo: React.ReactNode) =>
  render(<MantineProvider theme={theme} env="test">{nodo}</MantineProvider>)

describe('buscar y resumir a quienes faltan', () => {
  it('busca por nombre o cédula, sin mirar las tildes ni el orden de las palabras', () => {
    const filas = [ROSA, falta(2)]

    expect(buscarPorPresentar(filas, ' rosa alava ')).toEqual([ROSA])
    expect(buscarPorPresentar(filas, '0800000002')).toEqual([filas[1]])
    expect(buscarPorPresentar(filas, '')).toEqual(filas)
  })

  it('cuenta por tipo', () => {
    expect(resumenPorPresentar([ROSA, falta(2), falta(3, { tipo_declaracion: 'fin_gestion' })]))
      .toEqual({ total: 3, inicio_gestion: 2, periodica: 0, fin_gestion: 1 })
  })
})

describe('DeclaracionesPorPresentar', () => {
  beforeEach(() => { consultar.mockReset() })

  it('pide el mes con que llega y distingue «no falta nadie» de «no coincide nadie»', () => {
    conDatos([ROSA])
    const { unmount } = pintar(<DeclaracionesPorPresentar activa mesInicial="2026-01" onRegistrar={vi.fn()} />)
    expect(consultar).toHaveBeenLastCalledWith('2026-01', true)

    fireEvent.change(screen.getByLabelText('Buscar'), { target: { value: 'nadie' } })
    screen.getByText('Nadie coincide con esos filtros')
    unmount()

    conDatos([])
    pintar(<DeclaracionesPorPresentar activa mesInicial="2026-01" onRegistrar={vi.fn()} />)
    screen.getByText('No falta ninguna ese mes')
  })
})

// `mantine-datatable` no pinta filas en jsdom: las columnas se prueban por su fábrica.
describe('las columnas de «Por presentar»', () => {
  const alRegistrar = vi.fn()
  const columnas = getDeclaracionesPorPresentarColumns({ onRegistrar: alRegistrar, onExpediente: vi.fn() })
  const celda = (accessor: string, f: DeclaracionPorPresentar) =>
    columnas.find((c) => c.accessor === accessor)!.render!(f, 0)

  it('dice de qué fecha sale cada una', () => {
    pintar(<>
      {celda('tipo_declaracion', ROSA)}
      {celda('tipo_declaracion', falta(2, { tipo_declaracion: 'fin_gestion', fecha: '2026-01-20' }))}
      {celda('tipo_declaracion', falta(3, { tipo_declaracion: 'periodica', fecha: '2024-01-25' }))}
    </>)

    screen.getByText('Ingreso: 12/01/2026')
    screen.getByText('Salida: 20/01/2026')
    screen.getByText('La anterior: 25/01/2024')
  })

  it('registrar pasa la fila entera al formulario', () => {
    const { actions } = (celda('acciones', ROSA) as React.ReactElement<{ actions: TableAction[] }>).props
    expect(actions.map((a) => a.label)).toEqual(['Registrar declaración', 'Abrir expediente'])
    actions[0].onClick()

    expect(alRegistrar).toHaveBeenCalledWith(ROSA)
  })

  it('dice cuánto falta o cuánto hace que venció', () => {
    expect(plazoParaPresentar(-1)).toEqual({ texto: 'Venció hace 1 día', tono: 'danger' })
    expect(plazoParaPresentar(0)).toEqual({ texto: 'Vence hoy', tono: 'warning' })
    expect(plazoParaPresentar(7)).toEqual({ texto: 'En 7 días', tono: 'warning' })
    expect(plazoParaPresentar(8)).toEqual({ texto: 'En 8 días', tono: 'neutral' })
  })
})
