// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { theme } from '@/config/mantine.theme'
import { NuevaConstatacionModal } from './NuevaConstatacionModal'

/*
| Abrir una constatación física (2026-12-17). En el GADPE se constata la
| dirección entera con sus subunidades, a veces dos del mismo piso a la vez.
| El interruptor «Solo algunas unidades» dice cuál de las dos es: apagado, el
| piso entero; encendido, una o varias direcciones, nunca una subunidad suelta.
*/

const mocks = vi.hoisted(() => ({ crear: vi.fn() }))
vi.mock('../hooks/useConstataciones', () => ({
  useConstatacionMutations: () => ({ crear: { isPending: false, mutateAsync: mocks.crear } }),
}))
vi.mock('../hooks/useCatalogosInventario', () => ({
  useUbicaciones: () => ({ data: [{ id: 3, nombre: 'Edificio Central · Piso 3' }] }),
}))
vi.mock('@/features/estructura/hooks/useUnidades', () => ({
  useTodasUnidades: () => ({
    data: [
      { id: 1, nombre: 'GADPE', nivel: 1, unidad_padre_id: null },
      { id: 15, nombre: 'Gestión de TIC', nivel: 2, unidad_padre_id: 1 },
      { id: 10, nombre: 'Gestión Administrativa', nivel: 2, unidad_padre_id: 1 },
      { id: 47, nombre: 'Soporte Técnico', nivel: 3, unidad_padre_id: 15 },
    ],
  }),
}))

function abrir() {
  render(
    <MantineProvider theme={theme} env="test">
      <NuevaConstatacionModal opened onClose={() => {}} onCreada={() => {}} />
    </MantineProvider>,
  )
}

const interruptor = () => screen.getByRole('switch', { name: /Solo algunas unidades/ })
const campo = (etiqueta: string) => screen.queryAllByLabelText(etiqueta, { exact: false })
  .find((el) => el.tagName === 'INPUT' && el.getAttribute('type') !== 'checkbox') ?? null
const abrirConstatacion = () => fireEvent.click(screen.getByRole('button', { name: 'Abrir constatación' }))

async function llenarLoBasico() {
  fireEvent.change(campo('Nombre') as HTMLElement, { target: { value: 'Piso 3, diciembre de 2026' } })
  fireEvent.click(campo('Ubicación que se recorre') as HTMLElement)
  fireEvent.click(await screen.findByRole('option', { name: 'Edificio Central · Piso 3' }))
}

beforeEach(() => {
  mocks.crear.mockReset().mockResolvedValue({ id: 5 })
})
afterEach(cleanup)

describe('Nueva constatación física · todo el piso o algunas unidades', () => {
  it('apagado, recorre todo el piso: no pide unidades y no manda ninguna', async () => {
    abrir()
    expect((interruptor() as HTMLInputElement).checked).toBe(false)
    expect(screen.getByText(/Se recorre todo el piso/)).toBeTruthy()
    expect(campo('Unidades')).toBeNull()

    await llenarLoBasico()
    abrirConstatacion()

    await waitFor(() => expect(mocks.crear).toHaveBeenCalledTimes(1))
    expect(mocks.crear.mock.calls[0][0]).toEqual({
      nombre: 'Piso 3, diciembre de 2026', ubicacion_id: 3, unidades: [], participa_activos_fijos: false, observaciones: null,
    })
  })

  it('encendido, ofrece solo las direcciones: ni la institución ni las subunidades', async () => {
    abrir()
    fireEvent.click(interruptor())
    fireEvent.click(campo('Unidades') as HTMLElement)

    await screen.findByRole('option', { name: 'Gestión Administrativa', hidden: true })
    // Las opciones de la ubicación también están en el documento, ocultas: se miran solo las unidades.
    const opciones = screen.getAllByRole('option', { hidden: true }).map((o) => o.textContent)
    expect(opciones).toContain('Gestión de TIC')
    expect(opciones).not.toContain('GADPE')
    expect(opciones).not.toContain('Soporte Técnico')
    expect(screen.getByText('Cada una incluye sus subunidades.')).toBeTruthy()
  })

  it('encendido, pide al menos una unidad', async () => {
    abrir()
    await llenarLoBasico()
    fireEvent.click(interruptor())
    abrirConstatacion()

    expect(await screen.findByText('Elija al menos una unidad')).toBeTruthy()
    expect(mocks.crear).not.toHaveBeenCalled()
  })

  it('con dos direcciones elegidas, las manda las dos', async () => {
    abrir()
    await llenarLoBasico()
    fireEvent.click(interruptor())
    fireEvent.click(campo('Unidades') as HTMLElement)
    fireEvent.click(await screen.findByRole('option', { name: 'Gestión de TIC', hidden: true }))
    fireEvent.click(screen.getByRole('option', { name: 'Gestión Administrativa', hidden: true }))
    abrirConstatacion()

    await waitFor(() => expect(mocks.crear).toHaveBeenCalledTimes(1))
    expect(mocks.crear.mock.calls[0][0].unidades).toEqual([15, 10])
  })

  it('las unidades elegidas no se mandan si se vuelve a todo el piso', async () => {
    abrir()
    await llenarLoBasico()
    fireEvent.click(interruptor())
    fireEvent.click(campo('Unidades') as HTMLElement)
    fireEvent.click(await screen.findByRole('option', { name: 'Gestión de TIC', hidden: true }))
    fireEvent.click(interruptor())
    abrirConstatacion()

    await waitFor(() => expect(mocks.crear).toHaveBeenCalledTimes(1))
    expect(mocks.crear.mock.calls[0][0].unidades).toEqual([])
  })
})
