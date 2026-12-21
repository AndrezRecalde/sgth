// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { render, screen } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { theme } from '@/config/mantine.theme'
import { ReportesTicView } from './ReportesTicView'

/*
| La pestaña «Contratos» de los reportes (PR E, D18): la ve quien ve toda la
| mesa de ayuda, y el administrador de algún contrato, que es personal de TIC.
| A los demás no se les pide la lista, que el backend les negaría.
*/

const estado = vi.hoisted(() => ({
  permisos: [] as string[],
  contratos: [] as { id: number }[],
  habilitada: [] as boolean[],
}))

vi.mock('@/hooks/useAuth', () => ({ useAuth: () => ({ hasPermiso: (p: string) => estado.permisos.includes(p) }) }))
vi.mock('@/features/reportes-tic/hooks/useReportesTic', () => ({
  useContratosDelReporte: (habilitado: boolean) => {
    estado.habilitada.push(habilitado)
    return { data: habilitado ? estado.contratos : undefined }
  },
}))
// Los paneles, fuera: aquí solo importan las pestañas.
vi.mock('@/features/reportes-tic/components/ReporteConsumosPanel', () => ({ ReporteConsumosPanel: () => null }))
vi.mock('@/features/reportes-tic/components/ReporteContratosPanel', () => ({ ReporteContratosPanel: () => null }))
vi.mock('@/features/reportes-tic/components/ReporteInventarioPanel', () => ({ ReporteInventarioPanel: () => null }))
vi.mock('@/features/reportes-tic/components/ReporteObsolescenciaPanel', () => ({ ReporteObsolescenciaPanel: () => null }))
vi.mock('@/features/reportes-tic/components/ReporteSaldoConsumiblesPanel', () => ({ ReporteSaldoConsumiblesPanel: () => null }))
vi.mock('@/features/reportes-tic/components/ReporteSatisfaccionPanel', () => ({ ReporteSatisfaccionPanel: () => null }))
vi.mock('@/features/reportes-tic/components/ReporteTicketsPanel', () => ({ ReporteTicketsPanel: () => null }))

const pintar = () => render(<MantineProvider theme={theme} env="test"><ReportesTicView /></MantineProvider>)
const pestanas = () => screen.getAllByRole('tab').map((t) => t.textContent)

beforeEach(() => {
  estado.habilitada = []
  estado.contratos = []
})

describe('la pestaña Contratos de los reportes de TIC', () => {
  it('la ve quien ve toda la mesa de ayuda', () => {
    estado.permisos = ['ver-tickets-todos']
    pintar()

    expect(pestanas()).toContain('Contratos')
  })

  it('el técnico la ve si administra algún contrato', () => {
    estado.permisos = ['ver-inventario-ti', 'gestionar-tickets']
    estado.contratos = [{ id: 1 }]
    pintar()

    expect(pestanas()).toContain('Contratos')
  })

  it('el técnico que no administra ninguno no la ve', () => {
    estado.permisos = ['ver-inventario-ti', 'gestionar-tickets']
    pintar()

    expect(pestanas()).not.toContain('Contratos')
    expect(pestanas()).toContain('Inventario')
  })

  it('a quien solo consulta el inventario no se le pide la lista', () => {
    estado.permisos = ['ver-inventario-ti']
    pintar()

    expect(estado.habilitada.every((h) => h === false)).toBe(true)
    expect(pestanas()).not.toContain('Contratos')
  })
})
