// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest'
import { render, screen } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { theme } from '@/config/mantine.theme'
import type { MovimientoPersonal } from '@/types/api'
import { AccionPersonalDetalleDrawer } from './AccionPersonalDetalleDrawer'

/*
| El cajón de detalle no decía de quién era la acción: la cabecera ponía solo
| «Acción de personal», y el servidor y el código se iban con el scroll antes
| de llegar a «Anular» o «Pasar a Registrada». Y al aprobar un ingreso
| avisaba que se pedirían el número de contrato y la remuneración aunque no
| faltaran (revisión de diseño de Acciones de Personal, 2026-12-02).
*/

let accion: Partial<MovimientoPersonal> = {}

vi.mock('../hooks/useMovimientoMutations', () => ({
  useMovimiento: () => ({ data: accion, isLoading: false, error: null, refetch: () => {} }),
}))

// Consultan la API o abren formularios propios; aquí no hacen falta.
vi.mock('./AccionAnotaciones', () => ({ AccionAnotaciones: () => null }))
vi.mock('./ActosDelLoteModal', () => ({ ActosDelLoteModal: () => null }))
vi.mock('./AccionLoQueCorresponde', () => ({ AccionLoQueCorresponde: () => null }))
vi.mock('./AccionBotonEditar', () => ({ AccionBotonEditar: () => null }))
vi.mock('./AccionPersonalPie', () => ({ AccionPersonalPie: () => null }))
vi.mock('./AccionPosesion', () => ({ AccionPosesion: () => null }))
vi.mock('./AccionRelacionada', () => ({ AccionRelacionada: () => null }))
vi.mock('./AccionRespaldos', () => ({ AccionRespaldos: () => null }))
vi.mock('./AccionSituacionBloques', () => ({ AccionSituacionBloques: () => null }))
vi.mock('./MovimientoModal', () => ({ MovimientoModal: () => null }))
vi.mock('./CompletarVinculoModal', () => ({ CompletarVinculoModal: () => null }))
vi.mock('./DictamenPresupuestarioModal', () => ({ DictamenPresupuestarioModal: () => null }))

const SERVIDOR = {
  apellido: 'Zambrano', segundo_apellido: 'Vera', nombre: 'Paola', segundo_nombre: 'Andrea', cedula: '0812345609',
} as MovimientoPersonal['servidor']

const pintar = (m: Partial<MovimientoPersonal>) => {
  accion = { id: 7, etiqueta: 'Ingreso', servidor: SERVIDOR, ...m }

  return render(
    <MantineProvider theme={theme} env="test">
      <AccionPersonalDetalleDrawer opened onClose={() => {}} movimientoId={7} />
    </MantineProvider>,
  )
}

describe('AccionPersonalDetalleDrawer · de quién es', () => {
  it('la cabecera dice el servidor y el código', () => {
    pintar({ estado: 'registrada', clase: 'traslado', codigo_registro: 'AP-2026-0012' })

    expect(screen.getByText('Zambrano Vera Paola Andrea · AP-2026-0012')).toBeTruthy()
  })

  it('sin código todavía, la cabecera dice solo el servidor', () => {
    pintar({ estado: 'borrador', clase: 'traslado', codigo_registro: null })

    // En la cabecera y en «Servidor», con los cuatro nombres en los dos.
    expect(screen.getAllByText('Zambrano Vera Paola Andrea')).toHaveLength(2)
  })
})

describe('AccionPersonalDetalleDrawer · el aviso al aprobar el vínculo', () => {
  it('el nombramiento permanente no anuncia que falte el número de contrato', () => {
    pintar({
      estado: 'suscrita',
      clase: 'ingreso',
      tipo_nombramiento_propuesto: 'nombramiento_permanente',
      puesto_destino: { rmu: 1212 } as MovimientoPersonal['puesto_destino'],
    })

    expect(screen.queryByText(/número de contrato/)).toBeNull()
    expect(screen.getByText(/con los datos de la acción/)).toBeTruthy()
  })

  it('el obrero sin número ni remuneración dice que faltan los dos', () => {
    pintar({ estado: 'suscrita', clase: 'ingreso', tipo_nombramiento_propuesto: 'codigo_trabajo' })

    expect(screen.getByText(/falta el número de contrato y la remuneración/)).toBeTruthy()
  })

  it('una acción que no completa vínculo no avisa nada', () => {
    pintar({ estado: 'suscrita', clase: 'traslado' })

    expect(screen.queryByText(/Al aprobar se registrará el vínculo/)).toBeNull()
  })
})
