// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest'
import type { ReactNode } from 'react'
import { act, renderHook } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import type { Pasantia } from '../services/tiposPasantia'
import { claveEvaluacion, useCerrarPasantia, useTerminarPasantia } from './useCierre'
import { claveAsistencia } from './useSeguimiento'

/*
| Revisión del #768 (2026-12-07): después de cerrar, la ficha seguía
| ofreciendo confirmar meses y corregir la evaluación, que el backend ya
| rechaza, hasta que la caché vencía a los cinco minutos.
*/

const PASANTIA = { id: 7, pasante: { nombre_completo: 'Quiñónez Cortez María José' }, fecha_fin_real: '2027-01-15' } as Pasantia

vi.mock('../services/cierreService', () => ({
  cierreService: {
    cerrar: () => Promise.resolve(PASANTIA),
    terminar: () => Promise.resolve(PASANTIA),
  },
  evaluacionService: {},
}))

vi.mock('@/components/ui', () => ({
  notificar: { exito: () => {}, alFallar: () => () => {}, alFallarSalvoCampos: () => () => {} },
}))

function montar<T>(hook: () => T) {
  const qc = new QueryClient()
  const espia = vi.spyOn(qc, 'invalidateQueries')
  const envoltura = ({ children }: { children: ReactNode }) => <QueryClientProvider client={qc}>{children}</QueryClientProvider>

  return { ...renderHook(hook, { wrapper: envoltura }), invalidadas: () => espia.mock.calls.map(([filtro]) => filtro?.queryKey) }
}

describe('cerrar y terminar ponen al día la asistencia y la evaluación', () => {
  it('al cerrar', async () => {
    const { result, invalidadas } = montar(() => useCerrarPasantia(7))
    await act(() => result.current.mutateAsync())

    expect(invalidadas()).toContainEqual(claveAsistencia(7))
    expect(invalidadas()).toContainEqual(claveEvaluacion(7))
  })

  it('al terminar', async () => {
    const { result, invalidadas } = montar(() => useTerminarPasantia(7))
    await act(() => result.current.mutateAsync({ fecha_fin_real: '2027-01-15', motivo: 'renuncia', detalle: 'Consiguió trabajo.' }))

    expect(invalidadas()).toContainEqual(claveAsistencia(7))
    expect(invalidadas()).toContainEqual(claveEvaluacion(7))
  })
})
