// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest'
import { fireEvent, render, screen } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { theme } from '@/config/mantine.theme'
import type { EnlaceEstudiante as Enlace } from '../services/enlaceEstudianteService'
import { EnlaceEstudiante } from './EnlaceEstudiante'

/*
| El enlace del estudiante del lado de Talento Humano: sin enlace, el botón
| para generarlo; con él, la dirección para copiarla, quién lo generó y las
| dos salidas, cambiarlo por otro o anularlo.
*/

let enlace: Enlace
const generar = vi.fn()

vi.mock('../hooks/useEnlaceEstudiante', () => ({
  useEnlaceEstudiante: () => ({ data: enlace, isLoading: false, error: null, refetch: vi.fn() }),
  useCambiarEnlace: (_id: number, accion: 'generar' | 'anular') => ({ mutate: accion === 'generar' ? generar : vi.fn(), isPending: false }),
}))

const montar = () => render(<MantineProvider theme={theme}><EnlaceEstudiante pasantiaId={7} /></MantineProvider>)

describe('EnlaceEstudiante', () => {
  it('sin enlace, lo genera', () => {
    enlace = { url: null, generado_en: null, generado_por: null }
    montar()

    fireEvent.click(screen.getByRole('button', { name: 'Generar el enlace' }))
    expect(generar).toHaveBeenCalledOnce()
    expect(screen.queryByRole('button', { name: 'Anular' })).toBeNull()
  })

  it('con enlace, enseña la dirección y quién lo generó', () => {
    const url = `https://sgth.gad.gob.ec/pasantia/${'a'.repeat(40)}`
    enlace = { url, generado_en: '2026-12-04T10:00:00-05:00', generado_por: 'Analista Luis' }
    montar()

    expect(screen.getByLabelText<HTMLInputElement>('Enlace del estudiante').value).toBe(url)
    expect(screen.getByText(/por Analista Luis/)).toBeTruthy()
    expect(screen.getByRole('button', { name: 'Copiar' })).toBeTruthy()
    expect(screen.getByRole('button', { name: 'Generar otro' })).toBeTruthy()
    expect(screen.getByRole('button', { name: 'Anular' })).toBeTruthy()
  })
})
