// @vitest-environment jsdom
import { describe, expect, it } from 'vitest'
import { renderHook } from '@testing-library/react'
import { situacionDeLaUrl, useFiltrosServidores } from './useFiltrosServidores'

/*
| El Expediente con la «Situación» que llega en la URL: la fila «N contratos
| terminan» del Inicio de Talento Humano abre el listado así
| (docs/diseno-inicio-talento-humano.md, PR 3).
*/

describe('la situación de la URL', () => {
  it('acepta solo las situaciones que el listado conoce', () => {
    expect(situacionDeLaUrl('contrato_por_terminar')).toBe('contrato_por_terminar')
    expect(situacionDeLaUrl('inactivos')).toBe('inactivos')
    expect(situacionDeLaUrl('cualquiera')).toBeNull()
    // Lo que todo objeto hereda tampoco cuenta como una situación.
    expect(situacionDeLaUrl('toString')).toBeNull()
    expect(situacionDeLaUrl(undefined)).toBeNull()
  })

  it('«Contrato termina en 30 días» pide los vínculos que terminan en 30 días', () => {
    const { result } = renderHook(() => useFiltrosServidores('contrato_por_terminar'))

    expect(result.current.situacion).toBe('contrato_por_terminar')
    expect(result.current.filtros.contrato_vence_en_dias).toBe(30)
    expect(result.current.hayFiltros).toBe(true)
  })

  it('sin situación en la URL, el listado abre sin filtros', () => {
    const { result } = renderHook(() => useFiltrosServidores())

    expect(result.current.situacion).toBeNull()
    expect(result.current.hayFiltros).toBe(false)
  })
})
