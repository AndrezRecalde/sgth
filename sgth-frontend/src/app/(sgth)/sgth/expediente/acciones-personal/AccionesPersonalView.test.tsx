// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest'
import { cleanup, fireEvent, render, screen } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { theme } from '@/config/mantine.theme'
import { AccionesPersonalView, seccionesVisibles } from './AccionesPersonalView'

/*
| Doce pestañas en un teléfono son una cinta que se recorre de lado sin ver
| dónde se está. Por debajo de `sm` la cinta cede su sitio a un selector
| «Sección», con las mismas opciones: las dos salen de una sola lista, y lo
| que el permiso esconde no aparece en ninguna (regla 06, «Pestañas»;
| revisión de diseño de Acciones de Personal, 2026-12-02).
*/

const permisos = vi.hoisted(() => ({ preparar: true, actoDeAutoridad: true }))
// El estado con que la vista abre la bandeja (el `?estado=` de la URL).
const bandeja = vi.hoisted(() => ({ estado: undefined as string | undefined }))

vi.mock('@/features/expediente/hooks/usePuedePrepararAccion', () => ({
  usePuedePrepararAccion: () => permisos.preparar,
}))
vi.mock('@/features/expediente/hooks/usePuedeRegistrarActoDeAutoridad', () => ({
  usePuedeRegistrarActoDeAutoridad: () => permisos.actoDeAutoridad,
}))
vi.mock('@/features/expediente/hooks/useServidorDeBusqueda', () => ({
  useServidorDeBusqueda: () => ({ data: null }),
}))
vi.mock('@/features/expediente/components/BandejaAccionesPersonal', () => ({
  BandejaAccionesPersonal: ({ estado }: { estado?: string }) => { bandeja.estado = estado; return null },
}))
vi.mock('@/features/expediente/components/SelectorServidorCategoria', () => ({ SelectorServidorCategoria: () => null }))
vi.mock('@/features/expediente/components/MovimientoModal', () => ({ MovimientoModal: () => null }))
vi.mock('@/features/expediente/components/FirmantesPanel', () => ({ FirmantesPanel: () => null }))
vi.mock('@/features/expediente/components/AusenciasTemporalesPanel', () => ({ AusenciasTemporalesPanel: () => null }))
vi.mock('@/features/expediente/components/PeriodosDePruebaPanel', () => ({ PeriodosDePruebaPanel: () => null }))
vi.mock('@/features/expediente/components/AutoridadesElectasPanel', () => ({ AutoridadesElectasPanel: () => null }))
vi.mock('@/features/expediente/components/TerminacionesObrerosPanel', () => ({ TerminacionesObrerosPanel: () => null }))
vi.mock('@/features/expediente/components/ActosEnLotePanel', () => ({ ActosEnLotePanel: () => null }))
vi.mock('@/features/expediente/components/DesvinculacionesPanel', () => ({ DesvinculacionesPanel: () => null }))
vi.mock('@/features/expediente/components/ReporteSiithPanel', () => ({ ReporteSiithPanel: () => null }))
vi.mock('@/features/expediente/components/ContratoColectivoPanel', () => ({ ContratoColectivoPanel: () => null }))
vi.mock('@/features/expediente/components/SolicitudesDelPortalPanel', () => ({ SolicitudesDelPortalPanel: () => null }))

function pintar(url: { seccion?: string; estado?: string } = {}) {
  render(<MantineProvider theme={theme} env="test"><AccionesPersonalView {...url} /></MantineProvider>)

  const pestanas = screen.getAllByRole('tab').map((t) => t.textContent)
  // El input y su lista comparten la etiqueta: se abre el input.
  const selector = screen.getAllByLabelText('Sección').find((e) => e.tagName === 'INPUT')
  if (!selector) throw new Error('Falta el selector «Sección»')
  fireEvent.click(selector)
  const opciones = screen.getAllByRole('option', { hidden: true }).map((o) => o.textContent)

  return { pestanas, opciones }
}

describe('las secciones de Acciones de Personal', () => {
  it('el selector del teléfono ofrece lo mismo que las pestañas', () => {
    permisos.preparar = true
    permisos.actoDeAutoridad = true
    const { pestanas, opciones } = pintar()

    expect(pestanas).toHaveLength(12)
    expect(opciones).toEqual(pestanas)
  })

  it('lo que el permiso esconde no está en ninguno de los dos', () => {
    permisos.preparar = false
    permisos.actoDeAutoridad = false
    const { pestanas, opciones } = pintar()

    for (const oculta of ['Nueva acción de personal', 'Solicitudes del portal', 'Autoridades electas']) {
      expect(pestanas).not.toContain(oculta)
      expect(opciones).not.toContain(oculta)
    }
    expect(opciones).toEqual(pestanas)
  })

  it('elegir una sección en el selector cambia la pestaña activa', () => {
    permisos.preparar = true
    permisos.actoDeAutoridad = true
    pintar()

    fireEvent.click(screen.getByRole('option', { name: 'Firmantes', hidden: true }))

    expect(screen.getByRole('tab', { name: 'Firmantes' }).getAttribute('aria-selected')).toBe('true')
  })

  it('cada sección pide su permiso', () => {
    const valores = (p: Parameters<typeof seccionesVisibles>[0]) => seccionesVisibles(p).map((s) => s.value)

    expect(valores({ puedePreparar: true, puedeActoAutoridad: false })).toContain('nueva')
    expect(valores({ puedePreparar: true, puedeActoAutoridad: false })).not.toContain('autoridades')
    expect(valores({ puedePreparar: false, puedeActoAutoridad: true })).toContain('autoridades')
  })
})

/*
| Las filas del Inicio de Talento Humano llegan con `?seccion=` y `?estado=`
| (docs/diseno-inicio-talento-humano.md, PR 3).
*/
describe('Acciones de Personal desde la URL', () => {
  const activa = () => screen.getAllByRole('tab').find((t) => t.getAttribute('aria-selected') === 'true')?.textContent

  it('abre la sección que pide la URL', () => {
    permisos.preparar = true
    permisos.actoDeAutoridad = true
    pintar({ seccion: 'prueba' })

    expect(activa()).toBe('Períodos de prueba')
  })

  it('una sección que el permiso esconde, o que no existe, abre la bandeja', () => {
    permisos.preparar = false
    permisos.actoDeAutoridad = false
    pintar({ seccion: 'solicitudes' })
    expect(activa()).toBe('Bandeja de acciones')

    cleanup()
    pintar({ seccion: 'no-existe' })
    expect(activa()).toBe('Bandeja de acciones')
  })

  it('pasa a la bandeja el estado de la URL', () => {
    permisos.preparar = true
    pintar({ estado: 'registrada' })

    expect(activa()).toBe('Bandeja de acciones')
    expect(bandeja.estado).toBe('registrada')
  })
})
