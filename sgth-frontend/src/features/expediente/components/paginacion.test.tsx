// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { render, screen } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { theme } from '@/config/mantine.theme'
import { SolicitudesDelPortalPanel } from './SolicitudesDelPortalPanel'
import { TerminacionesObrerosPanel } from './TerminacionesObrerosPanel'
import { solicitudesAccionService } from '../services/solicitudesAccionService'

/*
| Solicitudes del portal y Terminaciones de obreros traían el historial
| entero; ahora van por páginas (regla 06 §Paginación; revisión de diseño de
| Acciones de Personal, 2026-12-02). La cuenta de la barra sale del total, y
| el aviso de las renuncias vencidas, de la cuenta del backend: en la página
| no están todas.
*/

const api = vi.hoisted(() => ({ get: vi.fn() }))
const consultas = vi.hoisted(() => ({ solicitudes: vi.fn(), terminaciones: vi.fn() }))

vi.mock('@/lib/axios', () => ({ default: api }))
vi.mock('../hooks/useSolicitudesAccion', () => ({
  useSolicitudesAccion: consultas.solicitudes,
  usePrepararSolicitud: () => ({ mutate: vi.fn() }),
  useRechazarSolicitud: () => ({ mutate: vi.fn(), isPending: false }),
}))
vi.mock('../hooks/useTerminacionesObreros', () => ({ useTerminacionesObreros: consultas.terminaciones }))
vi.mock('../hooks/usePuedePrepararAccion', () => ({ usePuedePrepararAcciones: () => () => true }))
vi.mock('./ActaFiniquitoModal', () => ({ ActaFiniquitoModal: () => null }))

const pintar = (ui: React.ReactNode) => render(<MantineProvider theme={theme} env="test">{ui}</MantineProvider>)
const consulta = (data: unknown) => ({ data, isLoading: false, error: null, refetch: () => {} })

beforeEach(() => {
  consultas.solicitudes.mockReset()
  consultas.terminaciones.mockReset()
  api.get.mockReset()
})

describe('Solicitudes del portal, por páginas', () => {
  it('pide la primera página y cuenta el total, no la página', () => {
    consultas.solicitudes.mockReturnValue(consulta({ data: [], total: 32, renunciasAceptadasPorElPlazo: 0 }))
    pintar(<SolicitudesDelPortalPanel />)

    expect(consultas.solicitudes).toHaveBeenCalledWith({ estado: 'pendiente', page: 1, per_page: 15 })
    expect(screen.getByText('32 solicitudes')).toBeTruthy()
  })

  it('el aviso de las renuncias vencidas cuenta todas las páginas', () => {
    consultas.solicitudes.mockReturnValue(consulta({ data: [], total: 20, renunciasAceptadasPorElPlazo: 2 }))
    pintar(<SolicitudesDelPortalPanel />)

    expect(screen.getByText(/2 renuncias llevan más de 15 días sin respuesta/)).toBeTruthy()
  })

  it('el servicio lee la cuenta de `meta`', async () => {
    api.get.mockResolvedValue({
      data: { datos: { data: [], total: 0 }, meta: { renuncias_aceptadas_por_el_plazo: 3 } },
    })

    const pagina = await solicitudesAccionService.listar({ estado: null, page: 2, per_page: 15 })

    expect(api.get).toHaveBeenCalledWith('/expediente/solicitudes-accion', {
      params: { estado: undefined, page: 2, per_page: 15 },
    })
    expect(pagina.renunciasAceptadasPorElPlazo).toBe(3)
  })
})

describe('Terminaciones de obreros, por páginas', () => {
  it('pide la primera página de las que no tienen acta', () => {
    consultas.terminaciones.mockReturnValue(consulta({ data: [], total: 0 }))
    pintar(<TerminacionesObrerosPanel />)

    expect(consultas.terminaciones).toHaveBeenCalledWith({ sinActa: true, page: 1, per_page: 15 })
  })
})
