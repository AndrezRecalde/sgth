// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { fireEvent, render, screen, waitFor } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { theme } from '@/config/mantine.theme'
import type { InstitucionEducativa } from '../services/institucionesService'
import { InstitucionModal } from './InstitucionModal'

/*
| Una institución extranjera, como la UNIR (docs/diseno-pasantias.md, 6.8):
| lleva su país en lugar de la provincia y el cantón, y se envía sin cantón.
*/

const { guardar } = vi.hoisted(() => ({ guardar: vi.fn() }))

vi.mock('../hooks/useInstituciones', () => ({
  useGuardarInstitucion: () => ({ mutateAsync: guardar, isPending: false }),
}))

vi.mock('@/features/expediente/hooks/useProvincias', () => ({
  useProvincias: () => ({ data: [{ id: 8, nombre: 'Esmeraldas' }] }),
}))

vi.mock('@/features/expediente/hooks/useCantones', () => ({
  useCantones: () => ({ data: [{ id: 81, nombre: 'Esmeraldas' }] }),
}))

const NACIONAL: InstitucionEducativa = {
  id: 3, nombre: 'Universidad Técnica de Prueba', siglas: 'UTP', tipo: 'universidad', tipo_etiqueta: 'Universidad',
  pais: 'Ecuador', extranjera: false, canton_id: 81, canton: 'Esmeraldas', provincia_id: 8, provincia: 'Esmeraldas',
  activa: true, convenios_count: 0,
}

const UNIR: InstitucionEducativa = {
  ...NACIONAL, id: 4, nombre: 'Universidad Internacional de La Rioja', siglas: 'UNIR',
  pais: 'España', extranjera: true, canton_id: null, canton: null, provincia_id: null, provincia: null,
}

const pintar = (institucion: InstitucionEducativa) =>
  render(
    <MantineProvider theme={theme} env="test">
      <InstitucionModal opened institucion={institucion} onClose={() => {}} />
    </MantineProvider>,
  )

const enviar = () => fireEvent.click(screen.getByRole('button', { name: 'Guardar cambios' }))

// Mantine también etiqueta la lista desplegable: el campo es el input.
const campo = (etiqueta: string | RegExp) => screen.queryAllByLabelText(etiqueta).find((e) => e.tagName === 'INPUT') ?? null

beforeEach(() => {
  guardar.mockReset()
  guardar.mockResolvedValue({})
})

describe('InstitucionModal', () => {
  it('una extranjera muestra su país y no la provincia ni el cantón', () => {
    pintar(UNIR)

    expect(screen.getByRole('switch', { name: /^Institución extranjera/ })).toHaveProperty('checked', true)
    expect(campo(/^País/)!).toHaveProperty('value', 'España')
    expect(campo('Provincia')).toBeNull()
    expect(campo('Cantón')).toBeNull()
  })

  it('al marcarla extranjera pide el país y la envía sin cantón', async () => {
    pintar(NACIONAL)
    expect(campo('Provincia')).toBeTruthy()

    fireEvent.click(screen.getByRole('switch', { name: /^Institución extranjera/ }))
    expect(campo('Cantón')).toBeNull()

    enviar()
    expect(await screen.findByText('Escriba el país de la institución')).toBeTruthy()
    expect(guardar).not.toHaveBeenCalled()

    fireEvent.change(campo(/^País/)!, { target: { value: ' Colombia ' } })
    enviar()

    await waitFor(() => expect(guardar).toHaveBeenCalledTimes(1))
    expect(guardar.mock.calls[0][0].data).toMatchObject({ pais: 'Colombia', canton_id: null })
  })

  it('una nacional va con Ecuador y su cantón', async () => {
    pintar(NACIONAL)

    enviar()

    await waitFor(() => expect(guardar).toHaveBeenCalledTimes(1))
    expect(guardar.mock.calls[0][0].data).toMatchObject({ pais: 'Ecuador', canton_id: 81 })
  })

  it('Ecuador no cuenta como país extranjero', async () => {
    pintar(NACIONAL)

    fireEvent.click(screen.getByRole('switch', { name: /^Institución extranjera/ }))
    fireEvent.change(campo(/^País/)!, { target: { value: 'ecuador' } })
    enviar()

    expect(await screen.findByText('Una institución de Ecuador no es extranjera')).toBeTruthy()
    expect(guardar).not.toHaveBeenCalled()
  })
})
