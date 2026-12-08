// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { fireEvent, render, screen } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { Controller, type Control, type FieldValues, type Path } from 'react-hook-form'
import { theme } from '@/config/mantine.theme'
import type { Pasantia } from '../services/tiposPasantia'
import { AmpliarPlazoModal } from './AmpliarPlazoModal'

/*
| Ampliar el plazo (docs/diseno-pasantias.md, 6.3). Revisión del #761
| (2026-12-07): lo que impedía ampliar —el convenio que no llega, otra
| pasantía que se cruza— volvía en campos que el modal no tiene, y no se veía
| nada. El backend ahora lo pone bajo la fecha; si algo llegara con otro
| campo, se notifica.
*/

const { ampliar, avisar } = vi.hoisted(() => ({ ampliar: vi.fn(), avisar: vi.fn() }))

vi.mock('../hooks/useAccionesPasantia', () => ({
  useAmpliarPasantia: () => ({ mutateAsync: ampliar, isPending: false }),
}))

vi.mock('@/components/ui', async (original) => {
  const real = await original<typeof import('@/components/ui')>()

  return { ...real, notificar: { ...real.notificar, error: avisar } }
})

// El calendario de Mantine no se maneja bien en jsdom: aquí basta una casilla
// que guarde la fecha y muestre su error.
vi.mock('./CampoFecha', () => ({
  CampoFecha: <T extends FieldValues>({ control, name, label, error }: { control: Control<T>; name: Path<T>; label: string; error?: string }) => (
    <Controller
      control={control}
      name={name}
      render={({ field }) => (
        <label>
          {label}
          <input value={String(field.value ?? '')} onChange={(e) => field.onChange(e.target.value)} />
          {error && <span>{error}</span>}
        </label>
      )}
    />
  ),
}))

const PASANTIA = { id: 7, fecha_fin_prevista: '2027-02-26' } as Pasantia

const pintar = () =>
  render(
    <MantineProvider theme={theme} env="test">
      <AmpliarPlazoModal pasantia={PASANTIA} onClose={() => {}} />
    </MantineProvider>,
  )

function ampliarHasta(fecha: string) {
  fireEvent.change(screen.getByLabelText('Nueva fecha de fin'), { target: { value: fecha } })
  fireEvent.change(screen.getByLabelText(/^Motivo/), { target: { value: 'Pedido de la universidad.' } })
  fireEvent.click(screen.getByRole('button', { name: 'Ampliar' }))
}

const rechazo = (errores: Record<string, string[]>) => ({ response: { status: 422, data: { errores } } })

beforeEach(() => {
  ampliar.mockReset()
  avisar.mockReset()
})

describe('AmpliarPlazoModal', () => {
  it('lo que impide ampliar se ve bajo la nueva fecha', async () => {
    ampliar.mockRejectedValue(rechazo({ fecha_fin_prevista: ['El estudiante ya tiene otra pasantía en esas fechas.'] }))
    pintar()

    ampliarHasta('2027-03-20')

    expect(await screen.findByText('El estudiante ya tiene otra pasantía en esas fechas.')).toBeTruthy()
    expect(avisar).not.toHaveBeenCalled()
  })

  it('un error de un campo que el modal no tiene se notifica, no se pierde', async () => {
    ampliar.mockRejectedValue(rechazo({ convenio_id: ['El convenio N.º GADPE-UTP-001 no rige en todas las fechas de la pasantía.'] }))
    pintar()

    ampliarHasta('2027-04-30')

    await vi.waitFor(() => expect(avisar).toHaveBeenCalledWith(
      'No se pudo ampliar el plazo',
      'El convenio N.º GADPE-UTP-001 no rige en todas las fechas de la pasantía.',
    ))
  })
})
