// @vitest-environment jsdom
import { describe, expect, it } from 'vitest'
import { render, screen } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { theme } from '@/config/mantine.theme'
import type { TipoSubrogacion } from '@/types/api'
import { SituacionSubrogadaPanel } from './SituacionSubrogadaPanel'

/*
| En el formulario del encargo, el bloque del puesto se titulaba «Puesto a
| subrogar», aunque el encargo no subroga a nadie: el puesto está vacante. Lo
| anotó la verificación de la tercera prueba de Acciones de Personal.
*/

const pintar = (figura?: TipoSubrogacion | null) =>
  render(
    <MantineProvider theme={theme} env="test">
      <SituacionSubrogadaPanel
        unidad={{ nombre: 'Gestión de Tecnologías de la Información y Comunicación' }}
        figura={figura}
      />
    </MantineProvider>,
  )

describe('SituacionSubrogadaPanel', () => {
  it('en el encargo, el puesto se encarga', () => {
    pintar('encargo')

    expect(screen.getByText('PUESTO A ENCARGAR')).toBeTruthy()
    expect(screen.queryByText('PUESTO A SUBROGAR')).toBeNull()
  })

  it('en la subrogación, el puesto se subroga', () => {
    pintar('subrogacion')

    expect(screen.getByText('PUESTO A SUBROGAR')).toBeTruthy()
  })

  it('sin figura elegida, dice subrogar, que es con lo que abre el formulario', () => {
    pintar(null)

    expect(screen.getByText('PUESTO A SUBROGAR')).toBeTruthy()
  })
})
