// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { act, renderHook } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import type { DeclaracionInformada } from '@/types/api'
import { useArchivoContraloria } from './useArchivoContraloria'

const fila = (id: number): DeclaracionInformada => ({
  id, servidor_id: id, fecha_declaracion: '2026-01-05', codigo_barras: `1000000${id}`, tipo_declaracion: 'periodica',
  contrato_id: null, persona_expuesta: null, documento_nombre_archivo: null, envio: null,
  servidor: { id, nombre: `Servidor ${id}`, cedula: '0800000001' },
  informa: { nombramiento: 'PERMANENTE', contrato: '', cargo: 'ANALISTA' }, avisos: [],
})

let filas = [fila(1), fila(2), fila(3)]
const { generar, archivo, guardar, aviso } = vi.hoisted(() => ({
  generar: vi.fn(), archivo: vi.fn(), guardar: vi.fn(), aviso: vi.fn(),
}))

vi.mock('./useDeclaraciones', () => ({
  CLAVE_DECLARACIONES: 'declaraciones',
  useRevisionDelArchivo: () => ({ data: filas, isLoading: false, error: null }),
}))
vi.mock('../services/envioDeclaracionesService', () => ({ envioDeclaracionesService: { generar, archivo } }))
vi.mock('@/lib/archivo', () => ({ guardarArchivo: guardar }))
vi.mock('@/components/ui', () => ({ notificar: { exito: vi.fn(), error: vi.fn(), aviso } }))

const cliente = new QueryClient()
const montar = (alGenerar = () => {}) => renderHook(() => useArchivoContraloria(true, alGenerar), {
  wrapper: ({ children }) => <QueryClientProvider client={cliente}>{children}</QueryClientProvider>,
})
const incluidas = (r: { current: ReturnType<typeof useArchivoContraloria> }) => r.current.incluidas.map((f) => f.id)

describe('useArchivoContraloria', () => {
  beforeEach(() => {
    filas = [fila(1), fila(2), fila(3)]
    generar.mockReset().mockResolvedValue({ id: 12, filas: 2 })
    aviso.mockReset()
    archivo.mockReset().mockResolvedValue({ blob: new Blob(['x']), nombre: 'declaraciones_01-01-2026_31-01-2026.txt' })
    guardar.mockReset()
  })

  it('de entrada van todas, y las que se registran después también', () => {
    const { result, rerender } = montar()
    expect(incluidas(result)).toEqual([1, 2, 3])

    filas = [...filas, fila(4)]
    rerender()
    expect(incluidas(result)).toEqual([1, 2, 3, 4])
  })

  it('desmarcar en «Por revisar» no toca las filas que no se ven', () => {
    const { result } = montar()

    // Con todas a la vista se deja fuera la 3; luego, viendo solo la 1 y la 2, la 1.
    act(() => result.current.marcar(filas, [filas[0], filas[1]]))
    act(() => result.current.marcar([filas[0], filas[1]], [filas[1]]))

    expect(incluidas(result)).toEqual([2])
  })

  it('al cambiar las fechas se vuelve a empezar con todas', () => {
    const { result } = montar()
    act(() => result.current.marcar(filas, []))
    expect(incluidas(result)).toEqual([])
    act(() => result.current.cambiarFechas(['2026-02-01', '2026-02-28']))

    expect(incluidas(result)).toEqual([1, 2, 3])
  })

  it('señala las de antes del rango, que también van', () => {
    filas = [fila(1), { ...fila(2), fecha_declaracion: '2025-12-31' }]
    const { result } = montar()
    act(() => result.current.cambiarFechas(['2026-01-01', '2026-01-31']))

    expect(result.current.anteriores.map((f) => f.id)).toEqual([2])
    expect(incluidas(result)).toEqual([1, 2])
  })

  it('genera con las que quedan marcadas y descarga ese envío, con el nombre que manda el backend', async () => {
    const alGenerar = vi.fn()
    const { result } = montar(alGenerar)
    act(() => result.current.cambiarFechas(['2026-01-01', '2026-01-31']))
    act(() => result.current.marcar(filas, [filas[0], filas[2]]))
    await act(() => result.current.generar())

    expect(generar).toHaveBeenCalledWith({ desde: '2026-01-01', hasta: '2026-01-31' }, [1, 3])
    expect(archivo).toHaveBeenCalledWith(12)
    expect(guardar.mock.calls[0][1]).toBe('declaraciones_01-01-2026_31-01-2026.txt')
    expect(alGenerar).toHaveBeenCalled()
  })

  it('si no se genera, la ventana sigue abierta y la lista se vuelve a pedir', async () => {
    generar.mockRejectedValue(new Error('ya va en otro archivo'))
    const alGenerar = vi.fn()
    const pedir = vi.spyOn(cliente, 'invalidateQueries')
    const { result } = montar(alGenerar)
    await act(() => result.current.generar())

    expect(guardar).not.toHaveBeenCalled()
    expect(alGenerar).not.toHaveBeenCalled()
    expect(pedir).toHaveBeenCalledWith({ queryKey: ['declaraciones'] })
  })

  // Ya está guardado y sus declaraciones apartadas: generar otra vez no serviría.
  it('si se genera pero no se descarga, lleva igual a «Envíos» y lo dice', async () => {
    archivo.mockRejectedValue(new Error('sin red'))
    const alGenerar = vi.fn()
    const { result } = montar(alGenerar)
    await act(() => result.current.generar())

    expect(alGenerar).toHaveBeenCalled()
    expect(aviso.mock.calls[0][0]).toBe('El archivo se generó, pero no se descargó')
  })
})
