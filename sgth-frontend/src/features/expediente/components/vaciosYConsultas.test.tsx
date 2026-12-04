// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest'
import { render, screen } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { theme } from '@/config/mantine.theme'
import { AvisoBienesDeLaSalida } from './AvisoBienesDeLaSalida'
import { ActosDelLoteModal } from './ActosDelLoteModal'
import { TerminacionesObrerosPanel } from './TerminacionesObrerosPanel'
import { BandejaAccionesPersonal } from './BandejaAccionesPersonal'

/*
| Regla 05: un vacío dice qué falta y qué hacer; una consulta en un modal se
| cierra con «Cerrar»; y lo que no se pudo cargar se dice. En Acciones de
| Personal la bandeja abría en «Borrador» y, vacía, afirmaba que no había
| acciones; el aviso de los bienes de la salida callaba si la consulta
| fallaba, y se leía como «no tiene nada a su cargo» (revisión de diseño,
| 2026-12-02).
*/

vi.mock('../hooks/useDesvinculaciones', () => ({
  useBienesACargo: () => ({ data: undefined, isError: true }),
}))
vi.mock('../hooks/useContratoColectivo', () => ({
  useLoteAccion: () => ({ data: { tipo: 'incremento_obreros', actos: [] }, isLoading: false, error: null, refetch: () => {} }),
  useLotesAccion: () => ({ data: { data: [] } }),
}))
vi.mock('../hooks/useTerminacionesObreros', () => ({
  useTerminacionesObreros: () => ({ data: { data: [], total: 0 }, isLoading: false, error: null, refetch: () => {} }),
}))
vi.mock('../hooks/usePuedePrepararAccion', () => ({ usePuedePrepararAcciones: () => () => true }))
vi.mock('../hooks/useMovimientoMutations', () => ({
  POR_PAGINA_BANDEJA: 15,
  useBandejaMovimientos: () => ({ data: { data: [], total: 0 }, isLoading: false, error: null, refetch: () => {} }),
}))
vi.mock('../hooks/useCatalogoAcciones', () => ({ useCatalogoAcciones: () => ({ data: undefined }) }))
vi.mock('./AccionPersonalDetalleDrawer', () => ({ AccionPersonalDetalleDrawer: () => null }))
vi.mock('./ActaFiniquitoModal', () => ({ ActaFiniquitoModal: () => null }))

const pintar = (ui: React.ReactNode) => render(<MantineProvider theme={theme} env="test">{ui}</MantineProvider>)

describe('los vacíos dicen qué hacer', () => {
  it('la bandeja en «Borrador» y vacía manda a cambiar el filtro, no dice que no hay acciones', () => {
    pintar(<BandejaAccionesPersonal />)

    expect(screen.getByText('Nada con estos filtros')).toBeTruthy()
    expect(screen.getByText(/Cambie o quite el filtro «Estado»/)).toBeTruthy()
  })

  it('terminaciones con «Solo las que no tienen acta» dice cómo verlas todas', () => {
    pintar(<TerminacionesObrerosPanel />)

    expect(screen.getByText(/Apague «Solo las que no tienen acta» para verlas/)).toBeTruthy()
  })
})

describe('las consultas se cierran con «Cerrar»', () => {
  it('los actos del lote dicen qué lote son y traen su pie', () => {
    pintar(<ActosDelLoteModal loteId={12} onClose={() => {}} />)

    expect(screen.getByText('Actos del lote #12')).toBeTruthy()
    expect(screen.getByRole('button', { name: 'Cerrar' })).toBeTruthy()
  })
})

describe('lo que no se pudo cargar se dice', () => {
  it('el aviso de los bienes de la salida avisa si la consulta falla', () => {
    pintar(<AvisoBienesDeLaSalida servidorId={3} />)

    expect(screen.getByText(/No se pudo consultar lo que tiene a su cargo/)).toBeTruthy()
  })
})
