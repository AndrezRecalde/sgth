// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { theme } from '@/config/mantine.theme'
import type { ContratoVigencia } from '../services/tipos'
import { ContratoModal } from './ContratoModal'

/*
| El contrato pide su tipo de procedimiento y admite su PDF (2026-12-18). El
| PDF se sube después de guardar el contrato; si eso falla, el siguiente
| intento corrige el contrato que ya se guardó en vez de registrarlo otra vez.
*/

const mocks = vi.hoisted(() => ({
  guardar: vi.fn(),
  subir: vi.fn(),
  abrir: vi.fn(),
  cerrar: vi.fn(),
}))

vi.mock('../hooks/useCatalogosInventario', () => ({
  useCatalogoMutations: () => ({ guardar: { isPending: false, mutateAsync: mocks.guardar } }),
  useArchivoContrato: () => ({ subir: { isPending: false, mutateAsync: mocks.subir }, abrir: { mutate: mocks.abrir } }),
}))
vi.mock('@/features/expediente/components/BuscarServidorSelect', () => ({
  BuscarServidorSelect: ({ label }: { label: string }) => <span>{label}</span>,
}))
// La zona de verdad es un Dropzone; aquí basta con un botón que elige un PDF.
vi.mock('@/features/expediente/components/ZonaArchivo', () => ({
  ZonaArchivo: ({ onChange, error }: { onChange: (f: File | null) => void; error?: string }) => (
    <div>
      <button type="button" onClick={() => onChange(new File(['%PDF'], 'contrato.pdf', { type: 'application/pdf' }))}>Elegir PDF</button>
      {error && <span>{error}</span>}
    </div>
  ),
}))

const VIEJO: ContratoVigencia = {
  id: 13, proceso: 'SIE-GADPE-018-2021', tipo_contrato: null, tipo_contrato_etiqueta: null,
  proveedor: 'Proveedor S.A.', objeto: null, administrador_id: null,
  aviso_administrador: 'El contrato no tiene administrador: regístrelo en Configuración → Contratos.', fecha_inicio: '2021-10-04', fecha_fin: '2026-12-31',
  vigente: true, observaciones: null, bienes_count: 3, cronograma: [],
  archivo: { nombre: 'contrato-sie-018.pdf', subido_en: '2026-12-18T10:00:00-05:00' },
}

function abrir(contrato: ContratoVigencia | null) {
  render(
    <MantineProvider theme={theme} env="test">
      <ContratoModal opened onClose={mocks.cerrar} contrato={contrato} />
    </MantineProvider>,
  )
}

const campo = (etiqueta: string) => screen.queryAllByLabelText(etiqueta, { exact: false })
  .find((el) => el.tagName === 'INPUT') ?? null

async function elegirTipo(nombre: string) {
  fireEvent.click(campo('Tipo de contrato') as HTMLElement)
  fireEvent.click(await screen.findByRole('option', { name: nombre, hidden: true }))
}

beforeEach(() => {
  mocks.guardar.mockReset().mockResolvedValue({ id: 21 })
  mocks.subir.mockReset().mockResolvedValue({ id: 21 })
  mocks.abrir.mockReset()
  mocks.cerrar.mockReset()
})
afterEach(cleanup)

describe('ContratoModal · tipo y PDF del contrato', () => {
  it('sin tipo no se guarda', async () => {
    abrir(null)
    fireEvent.change(campo('Proceso de compra') as HTMLElement, { target: { value: 'IC-GADPE-001-2026' } })
    fireEvent.click(screen.getByRole('button', { name: 'Registrar contrato' }))

    expect(await screen.findByText('Elija el tipo de contrato')).toBeTruthy()
    expect(mocks.guardar).not.toHaveBeenCalled()
  })

  it('guarda el contrato con su tipo y después sube el PDF a ese contrato', async () => {
    abrir(null)
    fireEvent.change(campo('Proceso de compra') as HTMLElement, { target: { value: 'IC-GADPE-001-2026' } })
    await elegirTipo('Ínfima Cuantía')
    fireEvent.click(screen.getByRole('button', { name: 'Elegir PDF' }))
    fireEvent.click(screen.getByRole('button', { name: 'Registrar contrato' }))

    await waitFor(() => expect(mocks.cerrar).toHaveBeenCalledTimes(1))
    expect(mocks.guardar.mock.calls[0][0]).toMatchObject({ id: undefined, data: { proceso: 'IC-GADPE-001-2026', tipo_contrato: 'infima_cuantia' } })
    expect(mocks.subir.mock.calls[0][0].id).toBe(21)
    expect(mocks.subir.mock.calls[0][0].archivo.name).toBe('contrato.pdf')
  })

  it('si el PDF no sube, el modal sigue abierto y el siguiente intento corrige el mismo contrato', async () => {
    mocks.subir.mockRejectedValueOnce({ response: { status: 422, data: { errores: { archivo: ['El contrato en PDF debe ser un PDF.'] } } } })
    abrir(null)
    fireEvent.change(campo('Proceso de compra') as HTMLElement, { target: { value: 'IC-GADPE-001-2026' } })
    await elegirTipo('Régimen Especial')
    fireEvent.click(screen.getByRole('button', { name: 'Elegir PDF' }))
    fireEvent.click(screen.getByRole('button', { name: 'Registrar contrato' }))

    expect(await screen.findByText('El contrato en PDF debe ser un PDF.')).toBeTruthy()
    expect(mocks.cerrar).not.toHaveBeenCalled()

    fireEvent.click(screen.getByRole('button', { name: 'Registrar contrato' }))
    await waitFor(() => expect(mocks.cerrar).toHaveBeenCalledTimes(1))
    expect(mocks.guardar.mock.calls[1][0].id).toBe(21)
  })

  it('un contrato de antes, sin tipo, lo pide al editarlo y muestra el PDF que ya tiene', async () => {
    abrir(VIEJO)
    expect(screen.getByText(/Ya tiene contrato-sie-018\.pdf, subido el 18\/12\/2026/)).toBeTruthy()

    fireEvent.click(screen.getByRole('button', { name: 'Abrirlo' }))
    expect(mocks.abrir).toHaveBeenCalledWith({ id: 13, proceso: 'SIE-GADPE-018-2021', nombre: 'contrato-sie-018.pdf' })

    fireEvent.click(screen.getByRole('button', { name: 'Guardar cambios' }))
    expect(await screen.findByText('Elija el tipo de contrato')).toBeTruthy()
    expect(mocks.guardar).not.toHaveBeenCalled()

    // Sin PDF nuevo, solo se guarda el contrato.
    await elegirTipo('Subasta Inversa Electrónica')
    fireEvent.click(screen.getByRole('button', { name: 'Guardar cambios' }))
    await waitFor(() => expect(mocks.cerrar).toHaveBeenCalledTimes(1))
    expect(mocks.guardar.mock.calls[0][0]).toMatchObject({ id: 13, data: { tipo_contrato: 'subasta_inversa_electronica' } })
    expect(mocks.subir).not.toHaveBeenCalled()
  })
})
