// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { act, renderHook, waitFor } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { useRegistrarActoDeAutoridad } from './useRegistrarActoDeAutoridad'

/*
| Desde la revisión de diseño de Acciones de Personal (2026-12-02) el hook va
| por `useMutation` (regla 08) y no lleva su `enviando` a mano. Lo que hacía
| tiene que seguir igual: el error de un campo que el formulario pinta, a ese
| campo; el resto, en una notificación; y al acertar, avisar, refrescar y
| cerrar.
*/

const avisos = vi.hoisted(() => ({ exito: vi.fn(), aviso: vi.fn(), error: vi.fn() }))
vi.mock('@/components/ui', () => ({ notificar: avisos }))

type Datos = { fecha_inicio: string; resolucion_numero: string }

/** Un 422 de Laravel, como lo lee `erroresDeCampo`. */
const conErrores = (errores: Record<string, string[]>) =>
  Object.assign(new Error('422'), { isAxiosError: true, response: { status: 422, data: { mensaje: 'Revise los datos.', errores } } })

function montar(enviar: (id: number, datos: Datos) => Promise<{ preparada: boolean }>) {
  const qc = new QueryClient({ defaultOptions: { mutations: { retry: false } } })
  const invalidar = vi.spyOn(qc, 'invalidateQueries')
  const onListo = vi.fn()

  const { result } = renderHook(() => useRegistrarActoDeAutoridad<Datos, Datos, { preparada: boolean }>({
    servidorId: () => 7,
    campos: ['fecha_inicio', 'resolucion_numero'],
    tituloDelError: 'No se pudo registrar el acto',
    exito: (r) => ({ titulo: 'Acto registrado', detalle: r.preparada ? 'Con su subrogación.' : 'Sin más.', aviso: !r.preparada }),
    claves: [['autoridades-electas']],
    enviar,
    onListo,
  }), { wrapper: ({ children }) => <QueryClientProvider client={qc}>{children}</QueryClientProvider> })

  return { result, invalidar, onListo }
}

const datos: Datos = { fecha_inicio: '2026-07-06', resolucion_numero: 'RES-CP-2026-120' }

beforeEach(() => {
  avisos.exito.mockReset()
  avisos.aviso.mockReset()
  avisos.error.mockReset()
})

describe('registrar un acto de autoridad', () => {
  it('al acertar avisa según la respuesta, refresca y cierra', async () => {
    const enviar = vi.fn().mockResolvedValue({ preparada: true })
    const { result, invalidar, onListo } = montar(enviar)

    act(() => result.current.registrar(datos, vi.fn()))

    await waitFor(() => expect(onListo).toHaveBeenCalled())
    expect(enviar).toHaveBeenCalledWith(7, datos)
    expect(avisos.exito).toHaveBeenCalledWith('Acto registrado', 'Con su subrogación.')
    expect(invalidar).toHaveBeenCalledWith({ queryKey: ['autoridades-electas'] })
    expect(result.current.enviando).toBe(false)
  })

  it('con algo pendiente avisa en ámbar', async () => {
    const { result, onListo } = montar(vi.fn().mockResolvedValue({ preparada: false }))

    act(() => result.current.registrar(datos, vi.fn()))

    await waitFor(() => expect(onListo).toHaveBeenCalled())
    expect(avisos.aviso).toHaveBeenCalledWith('Acto registrado', 'Sin más.')
    expect(avisos.exito).not.toHaveBeenCalled()
  })

  it('el error de un campo del formulario va a ese campo, sin notificación', async () => {
    const { result, onListo } = montar(vi.fn().mockRejectedValue(conErrores({ resolucion_numero: ['Ya existe esa resolución.'] })))
    const setError = vi.fn()

    act(() => result.current.registrar(datos, setError))

    await waitFor(() => expect(setError).toHaveBeenCalled())
    expect(setError).toHaveBeenCalledWith('resolucion_numero', { type: 'server', message: 'Ya existe esa resolución.' })
    expect(avisos.error).not.toHaveBeenCalled()
    expect(onListo).not.toHaveBeenCalled()
  })

  it('el que cae en un campo que no se ve se dice: el botón no se queda mudo (H4)', async () => {
    const { result } = montar(vi.fn().mockRejectedValue(conErrores({ servidor_id: ['No está en funciones.'] })))
    const setError = vi.fn()

    act(() => result.current.registrar(datos, setError))

    await waitFor(() => expect(avisos.error).toHaveBeenCalled())
    expect(avisos.error.mock.calls[0][0]).toBe('No se pudo registrar el acto')
    expect(setError).not.toHaveBeenCalled()
  })
})
