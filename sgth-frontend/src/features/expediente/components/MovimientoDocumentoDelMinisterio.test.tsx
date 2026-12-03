// @vitest-environment jsdom
import { describe, expect, it } from 'vitest'
import { render, screen } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { useForm } from 'react-hook-form'
import { theme } from '@/config/mantine.theme'
import { CamposObligatorios } from '@/hooks/useObligatorio'
import type { MovimientoFormData } from '../schemas/movimiento.schema'
import { MovimientoDocumentoDelMinisterio } from './MovimientoDocumentoDelMinisterio'

/*
| El asterisco del acto que origina la acción sale del esquema: elegido el
| acto, el número y la fecha se vuelven obligatorios, y al revés. Pero el
| marcador era fijo, y el campo enseñaba el asterisco con «Opcional» dentro
| (revisión de diseño de Acciones de Personal, 2026-12-02).
*/

function Bloque({ obligatorios }: { obligatorios: string[] }) {
  const form = useForm<MovimientoFormData>({ defaultValues: {} })

  return (
    <CamposObligatorios value={(campo) => obligatorios.includes(campo)}>
      <MovimientoDocumentoDelMinisterio form={form} />
    </CamposObligatorios>
  )
}

const pintar = (obligatorios: string[]) =>
  render(
    <MantineProvider theme={theme} env="test">
      <Bloque obligatorios={obligatorios} />
    </MantineProvider>,
  )

describe('MovimientoDocumentoDelMinisterio · el marcador no contradice al asterisco', () => {
  it('sin acto elegido, el número y la fecha dicen «Opcional»', () => {
    pintar([])

    expect(screen.getByRole('textbox', { name: 'Número del acto' }).getAttribute('placeholder')).toBe('Opcional')
  })

  it('obligatorio, el número no dice «Opcional»', () => {
    pintar(['acto_origen_numero'])

    expect(screen.getByRole('textbox', { name: /Número del acto/ }).getAttribute('placeholder')).toBeNull()
  })

  it('sin base legal de la clase, el marcador da un ejemplo y no repite la etiqueta', () => {
    pintar([])

    expect(screen.getByRole('textbox', { name: 'Base legal' }).getAttribute('placeholder')).toMatch(/^Ej: /)
  })
})
