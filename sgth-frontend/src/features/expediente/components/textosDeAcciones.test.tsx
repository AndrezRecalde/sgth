// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest'
import { render, screen } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { theme } from '@/config/mantine.theme'
import type { MovimientoPersonal } from '@/types/api'
import { cuentaDeLaBandeja } from './BandejaAccionesPersonal'
import { RegistrarPosesionModal } from './RegistrarPosesionModal'
import { cuentaPorEstado } from '../utils/estadoAccionPersonal'
import { avisosDelActaFiniquito } from '../hooks/useTerminacionesObreros'
import { avisoDeLaPosesion } from '../hooks/useRegistrarPosesion'

/*
| Los textos de Acciones de Personal (revisión de diseño, 2026-12-02): las
| cuentas decían «1 acción(es) notificadas» y «3 borrador»; corregir un acta
| avisaba «registrada»; la presentación del ocasional hablaba de un documento
| que no tiene; y el plazo para presentarse decía «Tenía hasta…» con días por
| delante.
*/

vi.mock('../hooks/useRegistrarPosesion', async (importOriginal) => ({
  ...(await importOriginal<typeof import('../hooks/useRegistrarPosesion')>()),
  useRegistrarPosesion: () => ({ mutateAsync: vi.fn(), isPending: false }),
}))

const sinFiltro = { sinAcuse: false, sinPosesion: false, estado: null }

describe('las cuentas concuerdan con el número', () => {
  it('la bandeja dice «acción» o «acciones», y el participio con ella', () => {
    expect(cuentaDeLaBandeja(1, { ...sinFiltro, sinAcuse: true })).toBe('1 acción notificada sin acuse')
    expect(cuentaDeLaBandeja(3, { ...sinFiltro, sinAcuse: true })).toBe('3 acciones notificadas sin acuse')
    expect(cuentaDeLaBandeja(1, { ...sinFiltro, estado: 'borrador' })).toBe('1 acción en borrador')
    expect(cuentaDeLaBandeja(0, sinFiltro)).toBe('0 acciones en total')
  })

  it('los actos de un lote, por estado', () => {
    expect(cuentaPorEstado('borrador', 3)).toBe('3 borradores')
    expect(cuentaPorEstado('borrador', 1)).toBe('1 borrador')
    expect(cuentaPorEstado('anulada', 2)).toBe('2 anuladas')
  })
})

describe('las notificaciones dicen lo que pasó', () => {
  it('corregir un acta de finiquito no avisa «registrada»', () => {
    expect(avisosDelActaFiniquito(true)).toEqual({
      exito: 'Acta de finiquito corregida', fallo: 'No se pudo corregir el acta de finiquito',
    })
    expect(avisosDelActaFiniquito(false).exito).toBe('Acta de finiquito registrada')
  })

  it('el ocasional se presenta, sin documento; fuera de plazo es un aviso', () => {
    const ocasional = avisoDeLaPosesion({ instrumento: 'registro_contrato', posesion_fuera_de_plazo: false })
    expect(ocasional.titulo).toBe('Presentación registrada')
    expect(ocasional.mensaje).not.toMatch(/documento/)

    const tarde = avisoDeLaPosesion({ instrumento: 'registro_contrato', posesion_fuera_de_plazo: true })
    expect(tarde).toMatchObject({ aviso: true, titulo: 'Presentación registrada fuera de plazo' })

    const nombramiento = avisoDeLaPosesion({ instrumento: 'accion_personal', posesion_fuera_de_plazo: false })
    expect(nombramiento).toMatchObject({ aviso: false, titulo: 'Posesión registrada' })
  })
})

describe('el plazo para presentarse', () => {
  const pintar = (venceEl: string) => render(
    <MantineProvider theme={theme} env="test">
      <RegistrarPosesionModal
        opened
        onClose={() => {}}
        movimiento={{ id: 1, instrumento: 'registro_contrato', presentacion_vence_el: venceEl } as Partial<MovimientoPersonal> as MovimientoPersonal}
      />
    </MantineProvider>,
  )

  it('dice «Tiene hasta…» si todavía no vence', () => {
    pintar('2999-12-31')
    expect(screen.getByText(/^Tiene hasta el .* para presentarse: 24 horas/)).toBeTruthy()
  })

  it('dice «Tenía hasta…» si ya venció', () => {
    pintar('2020-01-01')
    expect(screen.getByText(/^Tenía hasta el .* para presentarse: 24 horas/)).toBeTruthy()
  })
})
