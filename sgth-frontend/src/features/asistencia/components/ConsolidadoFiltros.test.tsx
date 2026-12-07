// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest'
import { fireEvent, render, screen } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { theme } from '@/config/mantine.theme'
import {
  ConsolidadoFiltros,
  FILTROS_INICIALES_CONSOLIDADO,
  opcionesRegimenConsolidado,
  type FiltrosConsolidado,
} from './ConsolidadoFiltros'

/*
| La barra del Consolidado de permisos ganó en el #767 los filtros por régimen
| laboral y por lugar de trabajo, y la revisión encontró que nada probaba sus
| tres reglas:
|
| - Servicios Profesionales solo se ofrece en enfermedad: no pide permisos, y
|   en los demás tipos daría siempre un informe vacío.
| - Al dejar enfermedad, ese régimen se suelta en vez de quedar elegido y
|   oculto; uno que sigue valiendo se conserva.
| - Con un servidor elegido, la unidad, el régimen y el lugar no se envían, y
|   sus campos salen deshabilitados.
*/

// Consultan la API; aquí basta con una unidad y un buscador sin resultados.
vi.mock('@/features/estructura/hooks/useUnidades', () => ({
  useTodasUnidades: () => ({ data: [{ id: 7, nombre: 'Dirección de Talento Humano' }] }),
}))
vi.mock('@/features/expediente/hooks/useServidorDeBusqueda', () => ({
  useServidorDeBusqueda: () => ({ data: undefined }),
  useBuscarServidores: () => ({ data: [], isFetching: false }),
}))

function pintar(filtros: Partial<FiltrosConsolidado> = {}) {
  const onCambiar = vi.fn<(cambio: Partial<FiltrosConsolidado>) => void>()

  // El buscador de servidores siembra la caché al elegir: pide el cliente.
  render(
    <QueryClientProvider client={new QueryClient()}>
      <MantineProvider theme={theme} env="test">
        <ConsolidadoFiltros
          filtros={{ ...FILTROS_INICIALES_CONSOLIDADO, ...filtros }}
          onCambiar={onCambiar}
          onConsultar={() => {}}
          puedeConsultar
          consultando={false}
        />
      </MantineProvider>
    </QueryClientProvider>,
  )

  return { onCambiar }
}

/** El input de un `Select`: su lista comparte la etiqueta. */
function campo(etiqueta: string): HTMLInputElement {
  const input = screen.getAllByLabelText(etiqueta).find((el): el is HTMLInputElement => el.tagName === 'INPUT')
  if (!input) throw new Error(`Falta el campo «${etiqueta}»`)

  return input
}

function elegirTipo(nombre: string) {
  fireEvent.click(campo('Tipo de permiso'))
  fireEvent.click(screen.getByRole('option', { name: nombre, hidden: true }))
}

describe('opcionesRegimenConsolidado', () => {
  it('en enfermedad ofrece Servicios Profesionales', () => {
    expect(opcionesRegimenConsolidado('enfermedad').map((o) => o.value))
      .toEqual(['losep', 'codigo_trabajo', 'servicios_profesionales'])
  })

  it.each(['personal', 'oficial', 'calamidad'])('en %s no ofrece Servicios Profesionales', (tipo) => {
    expect(opcionesRegimenConsolidado(tipo).map((o) => o.value))
      .toEqual(['losep', 'codigo_trabajo'])
  })
})

describe('al cambiar el tipo de permiso', () => {
  it('de enfermedad a personal suelta Servicios Profesionales', () => {
    const { onCambiar } = pintar({ tipo: 'enfermedad', regimen: 'servicios_profesionales' })

    elegirTipo('Personal')

    expect(onCambiar).toHaveBeenCalledTimes(1)
    expect(onCambiar.mock.calls[0][0]).toStrictEqual({ tipo: 'personal', regimen: null })
  })

  it('de enfermedad a personal conserva LOSEP', () => {
    const { onCambiar } = pintar({ tipo: 'enfermedad', regimen: 'losep' })

    elegirTipo('Personal')

    expect(onCambiar).toHaveBeenCalledTimes(1)
    // Sin la clave `regimen`: el cambio no lo toca.
    expect(onCambiar.mock.calls[0][0]).toStrictEqual({ tipo: 'personal' })
  })
})

describe('con un servidor elegido', () => {
  const recortes = [
    'Unidad administrativa (opcional)',
    'Régimen laboral (opcional)',
    'Lugar de trabajo (opcional)',
  ]

  it('la unidad, el régimen y el lugar salen deshabilitados', () => {
    pintar({ servidorId: 42, unidadId: '7', regimen: 'losep', lugar: 'San Mateo' })

    for (const etiqueta of recortes) {
      expect(campo(etiqueta).disabled, etiqueta).toBe(true)
    }
  })

  it('sin él se pueden elegir', () => {
    pintar()

    for (const etiqueta of recortes) {
      expect(campo(etiqueta).disabled, etiqueta).toBe(false)
    }
  })
})
