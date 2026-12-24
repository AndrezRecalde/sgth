// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { act, renderHook } from '@testing-library/react'
import type { DeclaracionInformada } from '@/types/api'
import { useArchivoContraloria } from './useArchivoContraloria'

const fila = (id: number): DeclaracionInformada => ({
  id, servidor_id: id, fecha_declaracion: '2026-01-05', codigo_barras: `1000000${id}`, tipo_declaracion: 'periodica',
  contrato_id: null, persona_expuesta: null, documento_nombre_archivo: null,
  servidor: { id, nombre: `Servidor ${id}`, cedula: '0800000001' },
  informa: { nombramiento: 'PERMANENTE', contrato: '', cargo: 'ANALISTA' }, avisos: [],
})

let filas = [fila(1), fila(2), fila(3)]
const { archivo, guardar } = vi.hoisted(() => ({ archivo: vi.fn(), guardar: vi.fn() }))

vi.mock('./useDeclaraciones', () => ({ useRevisionDelArchivo: () => ({ data: filas, isLoading: false, error: null }) }))
vi.mock('../services/declaracionService', () => ({ declaracionService: { archivo } }))
vi.mock('@/lib/archivo', () => ({ guardarArchivo: guardar }))
vi.mock('@/components/ui', () => ({ notificar: { exito: vi.fn(), error: vi.fn() } }))

const incluidas = (r: { current: ReturnType<typeof useArchivoContraloria> }) => r.current.incluidas.map((f) => f.id)

describe('useArchivoContraloria', () => {
  beforeEach(() => {
    filas = [fila(1), fila(2), fila(3)]
    archivo.mockReset().mockResolvedValue({ blob: new Blob(['x']), nombre: 'declaraciones_01-01-2026_31-01-2026.txt' })
    guardar.mockReset()
  })

  it('de entrada van todas, y las que se registran después también', () => {
    const { result, rerender } = renderHook(() => useArchivoContraloria(true, () => {}))
    expect(incluidas(result)).toEqual([1, 2, 3])

    filas = [...filas, fila(4)]
    rerender()
    expect(incluidas(result)).toEqual([1, 2, 3, 4])
  })

  it('desmarcar en «Por revisar» no toca las filas que no se ven', () => {
    const { result } = renderHook(() => useArchivoContraloria(true, () => {}))

    // Con todas a la vista se deja fuera la 3; luego, viendo solo la 1 y la 2, la 1.
    act(() => result.current.marcar(filas, [filas[0], filas[1]]))
    act(() => result.current.marcar([filas[0], filas[1]], [filas[1]]))

    expect(incluidas(result)).toEqual([2])
  })

  it('al cambiar las fechas se vuelve a empezar con todas', () => {
    const { result } = renderHook(() => useArchivoContraloria(true, () => {}))
    act(() => result.current.marcar(filas, []))
    expect(incluidas(result)).toEqual([])
    act(() => result.current.cambiarFechas(['2026-02-01', '2026-02-28']))

    expect(incluidas(result)).toEqual([1, 2, 3])
  })

  it('descarga el rango sin las que quedan fuera, con el nombre que manda el backend', async () => {
    const alDescargar = vi.fn()
    const { result } = renderHook(() => useArchivoContraloria(true, alDescargar))
    act(() => result.current.cambiarFechas(['2026-01-01', '2026-01-31']))
    act(() => result.current.marcar(filas, [filas[0], filas[2]]))
    await act(() => result.current.descargar())

    expect(archivo).toHaveBeenCalledWith({ desde: '2026-01-01', hasta: '2026-01-31' }, [2])
    expect(guardar.mock.calls[0][1]).toBe('declaraciones_01-01-2026_31-01-2026.txt')
    expect(alDescargar).toHaveBeenCalled()
  })

  it('si falla, la ventana no se cierra', async () => {
    archivo.mockRejectedValue(new Error('sin red'))
    const alDescargar = vi.fn()
    const { result } = renderHook(() => useArchivoContraloria(true, alDescargar))
    await act(() => result.current.descargar())

    expect(guardar).not.toHaveBeenCalled()
    expect(alDescargar).not.toHaveBeenCalled()
  })
})
