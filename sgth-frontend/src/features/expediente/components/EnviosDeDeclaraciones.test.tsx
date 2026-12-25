// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { fireEvent, render, screen, waitFor } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { theme } from '@/config/mantine.theme'
import type { TableAction } from '@/components/ui/TableActions'
import { hoyIso } from '@/lib/fecha'
import type { EnvioDeclaraciones } from '@/types/api'
import { MarcarEnvioSubidoModal } from './MarcarEnvioSubidoModal'
import { getEnviosDeDeclaracionesColumns } from './enviosDeDeclaraciones.columns'

const { marcar } = vi.hoisted(() => ({ marcar: vi.fn() }))

vi.mock('../hooks/useEnviosDeDeclaraciones', () => ({
  useEnvioMutations: () => ({ marcarSubido: { mutateAsync: marcar, isPending: false } }),
}))

const POR_SUBIR: EnvioDeclaraciones = {
  id: 12, desde: '2026-01-01', hasta: '2026-01-31', filas: 160, nombre_archivo: 'declaraciones_01-01-2026_31-01-2026.txt',
  generado_en: '2026-02-03T09:30:00-05:00', generado_por: 'Ana Bone', subido_en: null, subido_por: null, nota: null,
}
const SUBIDO: EnvioDeclaraciones = { ...POR_SUBIR, subido_en: '2026-02-05', subido_por: 'Luis Mina' }

const pintar = (nodo: React.ReactNode) =>
  render(<MantineProvider theme={theme} env="test">{nodo}</MantineProvider>)

// `mantine-datatable` no pinta filas en jsdom: las columnas se prueban por su fábrica.
describe('las columnas de los envíos', () => {
  const columnas = getEnviosDeDeclaracionesColumns({
    onDescargar: vi.fn(), onMarcarSubido: vi.fn(), onQuitarSubido: vi.fn(), onDescartar: vi.fn(),
  })
  const acciones = (e: EnvioDeclaraciones) =>
    (columnas.at(-1)!.render!(e, 0) as React.ReactElement<{ actions: TableAction[] }>)
      .props.actions.filter((a) => !a.hidden).map((a) => a.label)

  it('uno por subir se puede marcar o descartar; uno subido, no se descarta', () => {
    expect(acciones(POR_SUBIR)).toEqual(['Descargar', 'Marcar como subido', 'Descartar'])
    expect(acciones(SUBIDO)).toEqual(['Descargar', 'Quitar la marca'])
  })

  it('el estado dice cuándo se subió y quién lo marcó', () => {
    const estado = columnas.find((c) => c.accessor === 'subido_en')!
    pintar(<>{estado.render!(POR_SUBIR, 0)}{estado.render!(SUBIDO, 1)}</>)

    expect(screen.getByText('Por subir')).toBeTruthy()
    expect(screen.getByText('05/02/2026 · Luis Mina')).toBeTruthy()
  })
})

describe('MarcarEnvioSubidoModal', () => {
  beforeEach(() => { marcar.mockReset().mockResolvedValue({}) })

  const guardar = () => fireEvent.click(screen.getByRole('button', { name: 'Marcar como subido' }))

  it('propone el día de hoy y dice cuántas declaraciones quedan informadas', async () => {
    const onClose = vi.fn()
    pintar(<MarcarEnvioSubidoModal envio={POR_SUBIR} onClose={onClose} />)
    expect(screen.getByText(/160 declaraciones quedarán informadas/)).toBeTruthy()
    guardar()

    await waitFor(() => expect(onClose).toHaveBeenCalled())
    expect(marcar).toHaveBeenCalledWith({ id: 12, data: { subido_en: hoyIso(), nota: '' } })
  })

  it('conserva la nota de cuando se le quitó la marca, y si falla no se cierra', async () => {
    marcar.mockRejectedValue(new Error('sin red'))
    const onClose = vi.fn()
    pintar(<MarcarEnvioSubidoModal envio={{ ...POR_SUBIR, nota: 'Corregidas dos cédulas' }} onClose={onClose} />)
    guardar()

    await waitFor(() => expect(marcar).toHaveBeenCalled())
    expect(marcar.mock.calls[0][0].data.nota).toBe('Corregidas dos cédulas')
    expect(onClose).not.toHaveBeenCalled()
  })
})
