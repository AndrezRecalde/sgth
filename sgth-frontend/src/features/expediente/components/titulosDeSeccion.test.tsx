// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest'
import { render, screen } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { theme } from '@/config/mantine.theme'
import { FirmantesPanel } from './FirmantesPanel'
import { SituacionActualPanel } from './SituacionActualPanel'

/*
| Regla 06: un título de sección es un encabezado (`SectionHeading`), no un
| `Text` en negrita o en mayúsculas; y los pares etiqueta/valor van en
| `DetailList`. La tarjeta de cada firmante titulaba con un `Text` en
| mayúsculas, y la situación actual rehacía `DetailList` a mano, con la
| etiqueta en mayúsculas (revisión de diseño de Acciones de Personal,
| 2026-12-02).
*/

vi.mock('../hooks/useFirmantes', () => ({
  useFirmantesVigentes: () => ({
    data: [{
      rol: 'autoridad_nominadora',
      etiqueta: 'Autoridad nominadora',
      resuelto: true,
      subrogado: false,
      servidor: { nombre: 'Marcela', apellido: 'Quiñónez' },
      cargo: 'Prefecta Provincial',
      unidad: { nombre: 'Prefectura Provincial' },
    }],
    isLoading: false,
    error: null,
    refetch: () => {},
  }),
}))

vi.mock('../hooks/useServidor', () => ({
  useServidor: () => ({
    data: {
      nombre: 'Paola', segundo_nombre: 'Andrea', apellido: 'Zambrano', segundo_apellido: 'Vera', cedula: '0812345609',
      numero_papeleta_votacion: null, contrato_vigente: null,
    },
    isLoading: false,
    error: null,
  }),
}))

const pintar = (ui: React.ReactNode) => render(<MantineProvider theme={theme} env="test">{ui}</MantineProvider>)

describe('los títulos de sección son encabezados', () => {
  it('cada firmante titula su tarjeta con un encabezado', () => {
    pintar(<FirmantesPanel />)

    expect(screen.getByRole('heading', { name: 'Autoridad nominadora' })).toBeTruthy()
    expect(screen.getByText('Quiñónez Marcela')).toBeTruthy()
  })
})

describe('la situación actual va en DetailList', () => {
  it('pinta sus pares, el guion donde falta, y el aviso sin vínculo', () => {
    pintar(<SituacionActualPanel servidorId={7} />)

    expect(screen.getByText('Apellidos')).toBeTruthy()
    expect(screen.getByText('Zambrano Vera')).toBeTruthy()
    // La papeleta falta: guion, no hueco (DetailList).
    expect(screen.getByText('Papeleta de votación').nextElementSibling?.textContent).toBe('—')
    expect(screen.getByText(/Sin vínculo laboral vigente/)).toBeTruthy()
  })
})
