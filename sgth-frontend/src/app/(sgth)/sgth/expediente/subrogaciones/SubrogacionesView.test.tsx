// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest'
import { fireEvent, render, screen } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { theme } from '@/config/mantine.theme'
import type { SubrogacionParams } from '@/types/api'
import { SubrogacionesView } from './SubrogacionesView'

/*
| El plazo de subrogaciones del Inicio de Talento Humano llega con
| `?vence=30`: el listado abre con «Terminan en 30 días» encendido, y pide al
| API solo esas (docs/diseno-inicio-talento-humano.md, PR 3).
*/

const consulta = vi.hoisted(() => ({ params: undefined as SubrogacionParams | undefined }))

vi.mock('@/hooks/useAuth', () => ({ useAuth: () => ({ hasRole: () => true }) }))
vi.mock('@/features/estructura/hooks/useUnidades', () => ({ useTodasUnidades: () => ({ data: [] }) }))
vi.mock('@/features/expediente/hooks/useSubrogaciones', () => ({
  useSubrogacionesVigentes: (params?: SubrogacionParams) => {
    consulta.params = params
    return { data: { data: [], meta: { total: 0 } }, isLoading: false, error: null }
  },
}))
vi.mock('@/features/expediente/hooks/useSubrogacionMutations', () => ({
  useSubrogacionMutations: () => ({ finalizar: { mutate: vi.fn() }, cancelar: { mutate: vi.fn(), isPending: false } }),
}))
vi.mock('@/features/expediente/components/SubrogacionModal', () => ({ SubrogacionModal: () => null }))
vi.mock('@/features/expediente/components/SubrogacionDetalleDrawer', () => ({ SubrogacionDetalleDrawer: () => null }))

const pintar = (vence?: string) =>
  render(<MantineProvider theme={theme} env="test"><SubrogacionesView vence={vence} /></MantineProvider>)

const interruptor = () => screen.getByRole('switch', { name: /Terminan en/ }) as HTMLInputElement

describe('Subrogaciones por terminar', () => {
  it('con ?vence=30 abre con el interruptor encendido y pide solo las que terminan', () => {
    pintar('30')

    expect(interruptor().checked).toBe(true)
    expect(consulta.params?.vence_en_dias).toBe(30)
  })

  it('sin ?vence, o con uno que no es un número de días, lista todas las vigentes', () => {
    pintar('mañana')
    expect(interruptor().checked).toBe(false)
    expect(consulta.params?.vence_en_dias).toBeUndefined()
  })

  it('apagar el interruptor vuelve a todas las vigentes', () => {
    pintar('30')
    fireEvent.click(interruptor())

    expect(interruptor().checked).toBe(false)
    expect(consulta.params?.vence_en_dias).toBeUndefined()
  })
})
