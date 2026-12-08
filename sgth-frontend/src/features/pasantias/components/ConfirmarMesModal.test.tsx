// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { fireEvent, render, screen } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { theme } from '@/config/mantine.theme'
import type { DiaDelMes, MesAsistencia } from '../services/tiposPasantia'
import { ConfirmarMesModal } from './ConfirmarMesModal'

/*
| Confirmar un mes con la hoja de firmas (docs/diseno-pasantias.md, 6.5).
| Revisión del #764 (2026-12-07):
| - un mes que una ampliación dejó incompleto se completa con una hoja nueva;
| - el error de un día vuelve a ese día;
| - el total se marca bajo el mínimo que manda el backend, no bajo un 80 fijo.
*/

const confirmar = vi.fn()

vi.mock('../hooks/useSeguimiento', () => ({
  useConfirmarMes: () => ({ mutateAsync: confirmar, isPending: false }),
}))

// Del lunes 7 al viernes 11 de diciembre, de lunes a viernes.
const dia = (fecha: string, extra: Partial<DiaDelMes> = {}): DiaDelMes => ({
  fecha, dia: Number(fecha.slice(8, 10)) - 6, programado: true, feriado: false, futuro: false,
  excepcion: false, horas: 6, falta: null, ...extra,
})
const DIAS = ['2026-12-07', '2026-12-08', '2026-12-09', '2026-12-10', '2026-12-11'].map((f) => dia(f))

function mes(cambios: Partial<MesAsistencia> = {}): MesAsistencia {
  return {
    mes: '2026-12', etiqueta: 'diciembre de 2026', desde: '2026-12-07', hasta: '2026-12-11',
    confirmable: true, confirmado: false, incompleto: false, confirmado_hasta: null, sin_jornada: false, pendiente: true,
    confirmado_por: null, confirmado_en: null, actividades: null, hoja: null, dias: DIAS,
    horas_total: 30, dias_programados: 5, dias_asistidos: 5, faltas_justificadas: 0, faltas_injustificadas: 0,
    ...cambios,
  }
}

const pintar = (m: MesAsistencia, minimo = 80) =>
  render(
    <MantineProvider theme={theme} env="test">
      <ConfirmarMesModal pasantiaId={7} mes={m} horasDiarias={6} minimo={minimo} onClose={() => {}} />
    </MantineProvider>,
  )

const HOJA = { id: 3, nombre: 'hoja-diciembre.pdf' }

// Entre llaves: lo que devuelve `beforeEach`, Vitest lo llama al terminar la
// prueba, y `mockReset()` devuelve el propio simulado.
beforeEach(() => {
  confirmar.mockReset()
})

describe('ConfirmarMesModal', () => {
  it('un mes incompleto se completa con una hoja nueva, aunque ya tenga una', async () => {
    pintar(mes({ incompleto: true, confirmado_hasta: '2026-12-09', hoja: HOJA }))

    expect(screen.getByText('Completar diciembre de 2026')).toBeTruthy()
    fireEvent.click(screen.getByRole('button', { name: 'Completar el mes' }))

    expect(await screen.findByText('Suba la hoja de control del mes completo')).toBeTruthy()
    expect(confirmar).not.toHaveBeenCalled()
  })

  it('al corregir un mes confirmado, la hoja que hay basta', () => {
    confirmar.mockResolvedValue({})
    pintar(mes({ confirmado: true, hoja: HOJA }))

    fireEvent.click(screen.getByRole('button', { name: 'Guardar cambios' }))
    expect(confirmar).toHaveBeenCalledOnce()
  })

  it('el error de un día vuelve a ese día', async () => {
    confirmar.mockRejectedValue({
      response: { status: 422, data: { errores: { 'excepciones.2026-12-09': ['Anote otras horas o la falta.'] } } },
    })
    pintar(mes({ confirmado: true, hoja: HOJA }))

    fireEvent.click(screen.getByRole('button', { name: 'Guardar cambios' }))

    const celda = () => screen.getByLabelText('Día 2026-12-09').querySelector('.mantine-Paper-root')
    await vi.waitFor(() => expect(celda()?.getAttribute('style')).toContain('red'))
    expect(screen.getByLabelText('Día 2026-12-08').querySelector('.mantine-Paper-root')?.getAttribute('style') ?? '').not.toContain('red')
  })

  it('marca el total bajo el mínimo que manda el backend', () => {
    // 4 de 5 días: el 80 %.
    const conFalta = mes({ dias: DIAS.map((d) => (d.fecha === '2026-12-09' ? { ...d, excepcion: true, horas: null, falta: 'injustificada' as const } : d)) })
    const total = () => screen.getByText(/4 de 5 días/)

    const { unmount } = pintar(conFalta, 80)
    expect(total().getAttribute('style') ?? '').not.toContain('red')
    unmount()

    pintar(conFalta, 85)
    expect(total().getAttribute('style')).toContain('red')
  })
})
