// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest'
import { fireEvent, render, screen } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { theme } from '@/config/mantine.theme'
import { IndemnizacionModal } from './IndemnizacionModal'

/*
| La indemnización se registraba en línea, dentro del paso: campos de 30 px,
| sin asterisco, y un 422 que solo llegaba a una notificación. Ahora es un
| formulario con su esquema, y el error del servidor cae en su campo
| (revisión de diseño de Acciones de Personal, 2026-12-02).
*/

const registrar = vi.fn()

vi.mock('../hooks/useDesvinculaciones', () => ({
  usePagosDeLaSalida: () => ({ indemnizacion: { mutateAsync: registrar, isPending: false } }),
}))

const pintar = () =>
  render(
    <MantineProvider theme={theme} env="test">
      <IndemnizacionModal
        opened
        onClose={() => {}}
        desvinculacionId={4}
        conceptos={{
          jubilacion: 'Jubilación', retiro_voluntario: 'Retiro voluntario', supresion: 'Supresión de puesto',
          despido: 'Despido', otro: 'Otro',
        }}
      />
    </MantineProvider>,
  )

describe('IndemnizacionModal', () => {
  it('los tres campos llevan asterisco, del esquema', () => {
    pintar()

    for (const etiqueta of ['Concepto', 'Monto pagado', 'Resolución']) {
      expect(screen.getByText(etiqueta).closest('label')?.textContent).toContain('*')
    }
  })

  it('sin llenar, dice qué falta en vez de dejar el botón gris', async () => {
    pintar()

    fireEvent.click(screen.getByRole('button', { name: 'Registrar la indemnización' }))

    expect(await screen.findByText('Elija el concepto')).toBeTruthy()
    expect(screen.getByText('Indique el monto pagado')).toBeTruthy()
    expect(registrar).not.toHaveBeenCalled()
  })
})
