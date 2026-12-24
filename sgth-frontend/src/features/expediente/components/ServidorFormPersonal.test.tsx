// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest'
import { fireEvent, render, screen, waitFor } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { FormProvider, useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { theme } from '@/config/mantine.theme'
import { servidorEdicionSchema, type ServidorEdicionFormData } from '../schemas/servidorEdicion.schema'
import { ServidorFormPersonal } from './ServidorFormPersonal'

/*
| La cédula mal tecleada se avisa debajo de su campo y no impide guardar: el
| dígito verificador es un indicio, no una prueba. El mismo bloque sirve al
| alta, a la carga inicial y a la edición de la ficha.
*/

// Provincias y cantones salen del API, y aquí no hacen falta.
vi.mock('./ServidorFormOrigen', () => ({ ServidorFormOrigen: () => null }))

const AVISO = /Revise la cédula/

function Ficha({ cedula, onGuardar }: { cedula: string; onGuardar: () => void }) {
  const form = useForm<ServidorEdicionFormData>({
    resolver: zodResolver(servidorEdicionSchema),
    defaultValues: {
      nombre: 'Persona', apellido: 'De Prueba', cedula,
      genero: 'otro', estado_civil: 'soltero', es_extranjero: false,
    },
  })

  return (
    <FormProvider {...form}>
      <form onSubmit={form.handleSubmit(onGuardar)} noValidate>
        <ServidorFormPersonal />
        <button type="submit">Guardar</button>
      </form>
    </FormProvider>
  )
}

const pintar = (cedula: string) => {
  const onGuardar = vi.fn()
  render(
    <MantineProvider theme={theme} env="test">
      <Ficha cedula={cedula} onGuardar={onGuardar} />
    </MantineProvider>,
  )

  return onGuardar
}

const teclear = (cedula: string) =>
  fireEvent.change(screen.getByLabelText(/^Cédula de identidad/), { target: { value: cedula } })

describe('ServidorFormPersonal · aviso de cédula mal escrita', () => {
  it('aparece al completar los diez dígitos, y se va al corregirla', async () => {
    pintar('')
    expect(screen.queryByText(AVISO)).toBeNull()

    teclear('010203040')
    expect(screen.queryByText(AVISO)).toBeNull()

    teclear('0102030401')
    expect(await screen.findByText(AVISO)).toBeTruthy()

    teclear('0102030400')
    await waitFor(() => expect(screen.queryByText(AVISO)).toBeNull())
  })

  it('no impide guardar la ficha', async () => {
    const onGuardar = pintar('0102030401')
    expect(screen.getByText(AVISO)).toBeTruthy()

    fireEvent.click(screen.getByText('Guardar'))
    await waitFor(() => expect(onGuardar).toHaveBeenCalledOnce())
  })
})
