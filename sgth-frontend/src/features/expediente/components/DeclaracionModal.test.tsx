// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { fireEvent, render, screen, waitFor } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { theme } from '@/config/mantine.theme'
import { formatFecha, hoyIso } from '@/lib/fecha'
import type { DeclaracionJuramentada, DeclaracionPorPresentar, VinculosDeDeclaracion } from '@/types/api'
import { DeclaracionModal } from './DeclaracionModal'

const { crear, editar } = vi.hoisted(() => ({ crear: vi.fn(), editar: vi.fn() }))

// El que propone el sistema (4) y el que tiene elegido la declaración guardada (3).
const VINCULOS: VinculosDeDeclaracion = {
  propuesto_id: 4,
  vinculos: [4, 3].map((id) => ({
    id, etiqueta: `Vínculo ${id}`, cargo: null, desde: '2025-01-01', hasta: null, nivel_jerarquico_superior: false,
  })),
}

vi.mock('../hooks/useDeclaracionMutations', () => ({
  useDeclaracionMutations: () => ({
    crear: { mutateAsync: crear, isPending: false },
    editar: { mutateAsync: editar, isPending: false },
  }),
}))
vi.mock('../hooks/useDeclaraciones', () => ({
  useVinculosDeDeclaracion: () => ({ data: VINCULOS, isLoading: false, error: null }),
}))
vi.mock('./BuscarServidorSelect', () => ({
  BuscarServidorSelect: ({ value, onChange, error }: {
    value: number | null; onChange: (id: number | null) => void; error?: string
  }) => <button onClick={() => onChange(7)} type="button">Servidor: {value ?? 'ninguno'} {error}</button>,
}))

const GUARDADA: DeclaracionJuramentada = {
  id: 9, servidor_id: 7, fecha_declaracion: '2026-01-05', codigo_barras: '10000001', tipo_declaracion: 'fin_gestion',
  contrato_id: 3, persona_expuesta: false, documento_nombre_archivo: null, envio: null,
}

const FALTA: DeclaracionPorPresentar = {
  id: 'fin_gestion-3', servidor: { id: 7, nombre: 'Bone Luis', cedula: '0800000001' }, tipo_declaracion: 'fin_gestion',
  contrato_id: 3, vinculo: 'Vínculo 3', cargo: null, fecha: '2026-01-15', limite: '2026-02-12', dias_restantes: 3,
}

const pintar = (cambios: Partial<React.ComponentProps<typeof DeclaracionModal>> = {}) =>
  render(
    <MantineProvider theme={theme} env="test">
      <DeclaracionModal opened onClose={vi.fn()} {...cambios} />
    </MantineProvider>,
  )

const pulsar = (name: string) => fireEvent.click(screen.getByRole('button', { name }))

describe('DeclaracionModal', () => {
  beforeEach(() => {
    crear.mockReset().mockResolvedValue({})
    editar.mockReset().mockResolvedValue({})
  })

  it('fuera de un expediente pide elegir al servidor, y sin él no registra', async () => {
    pintar()
    pulsar('Registrar declaración')

    await waitFor(() => expect(screen.getByText(/Elija al servidor/)).toBeTruthy())
    expect(crear).not.toHaveBeenCalled()
  })

  it('en un expediente el servidor viene puesto y no se pide', () => {
    pintar({ servidorId: 7 })

    expect(screen.queryByText(/^Servidor:/)).toBeNull()
  })

  it('al corregirla desde la lista de todos dice de quién es', () => {
    pintar({ initialValues: GUARDADA, titular: { nombre: 'Bone Luis', cedula: '0800000001' } })

    expect(screen.getByText('Bone Luis')).toBeTruthy()
    expect(screen.queryByRole('button', { name: 'Registrar y seguir con otra' })).toBeNull()
  })

  // En las dos pantallas donde se corrige: el expediente y la lista de todos.
  it('si ya se informó, avisa de que corregirla aquí no la corrige en la Contraloría', () => {
    pintar({ servidorId: 7, initialValues: { ...GUARDADA, envio: { id: 3, generado_en: '2026-02-03', subido_en: '2026-02-05' } } })

    expect(screen.getByText(/Se informó a la Contraloría el 05\/02\/2026/)).toBeTruthy()
  })

  it('al editar conserva el vínculo elegido y lo que dice la constancia', async () => {
    pintar({ initialValues: GUARDADA })
    pulsar('Guardar cambios')

    await waitFor(() => expect(editar).toHaveBeenCalled())
    expect(editar.mock.calls[0][0]).toMatchObject({ id: 9, data: { servidor_id: 7, contrato_id: 3, persona_expuesta: 'no' } })
  })

  // Presentada tarde, la regla por la fecha la atribuiría al vínculo que siguió.
  it('desde «Por presentar» registra la de ese servidor, ese tipo y ese vínculo', async () => {
    const onClose = vi.fn()
    pintar({ onClose, falta: FALTA, titular: FALTA.servidor })
    expect(screen.getByText('Bone Luis')).toBeTruthy()
    expect(screen.queryByText(/^Servidor:/)).toBeNull()
    expect(screen.queryByRole('button', { name: 'Registrar y seguir con otra' })).toBeNull()

    fireEvent.click(screen.getByLabelText(/Fecha de declaración/))
    fireEvent.click(document.querySelector('table button:not([data-outside])')!)
    fireEvent.change(screen.getByLabelText(/Código de barras/), { target: { value: '10000002' } })
    pulsar('Registrar declaración')

    await waitFor(() => expect(crear).toHaveBeenCalled())
    expect(crear.mock.calls[0][0]).toMatchObject({ servidor_id: 7, tipo_declaracion: 'fin_gestion', contrato_id: 3 })
    await waitFor(() => expect(onClose).toHaveBeenCalled())
  })

  // Cada tipo propone su vínculo: el que se eligió para un fin de gestión no
  // sirve para un inicio.
  it('cambiar el tipo olvida el vínculo que se había elegido', async () => {
    pintar({ initialValues: GUARDADA })
    fireEvent.click(screen.getByRole('combobox', { name: /Tipo de declaración/ }))
    fireEvent.click(screen.getByRole('option', { name: 'Inicio de gestión' }))
    pulsar('Guardar cambios')

    await waitFor(() => expect(editar).toHaveBeenCalled())
    expect(editar.mock.calls[0][0].data).toMatchObject({ tipo_declaracion: 'inicio_gestion', contrato_id: null })
  })

  it('«Registrar y seguir con otra» no cierra: limpia el código y conserva el tipo y la fecha', async () => {
    const onClose = vi.fn()
    const primeroDeMes = `${hoyIso().slice(0, 7)}-01`
    pintar({ onClose, servidorId: 7 })
    fireEvent.click(screen.getByLabelText(/Fecha de declaración/))
    fireEvent.click(document.querySelector('table button:not([data-outside])')!)
    fireEvent.change(screen.getByLabelText(/Código de barras/), { target: { value: '10000002' } })
    pulsar('Registrar y seguir con otra')

    await waitFor(() => expect(crear).toHaveBeenCalled())
    expect(crear.mock.calls[0][0]).toMatchObject({ servidor_id: 7, fecha_declaracion: primeroDeMes, codigo_barras: '10000002' })
    await waitFor(() => expect(screen.getByLabelText(/Código de barras/)).toHaveProperty('value', ''))
    expect(screen.getByText(formatFecha(primeroDeMes))).toBeTruthy()
    expect(onClose).not.toHaveBeenCalled()
  })
})
