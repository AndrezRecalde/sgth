import { beforeEach, describe, expect, it, vi } from 'vitest'
import { catalogosService } from './catalogosService'

/*
| Revisión en el navegador del PR del tipo y el PDF del contrato (2026-12-18):
| el PDF llegaba al backend como `{"archivo":{}}`. El cliente lleva la
| cabecera JSON por defecto, y con ella axios convierte el FormData en JSON.
| La prueba del formulario no lo veía, porque simula el servicio.
*/

const { api } = vi.hoisted(() => ({
  api: { post: vi.fn(), get: vi.fn(), put: vi.fn(), delete: vi.fn() },
}))

vi.mock('@/lib/axios', () => ({ default: api }))

// Entre llaves: lo que devuelve `beforeEach`, Vitest lo llama al terminar.
beforeEach(() => {
  api.post.mockReset()
  api.post.mockResolvedValue({ data: { datos: { id: 21 } } })
})

describe('catalogosService.subirArchivoContrato', () => {
  it('manda el PDF como multipart, no como JSON', async () => {
    const pdf = new File(['%PDF'], 'contrato.pdf', { type: 'application/pdf' })

    await catalogosService.subirArchivoContrato(21, pdf)
    const [url, form, config] = api.post.mock.calls.at(-1) ?? []

    expect(url).toBe('/inventario/contratos-vigencia/21/archivo')
    expect((form as FormData).get('archivo')).toBeInstanceOf(File)
    expect(((form as FormData).get('archivo') as File).name).toBe('contrato.pdf')
    expect(config).toEqual({ headers: { 'Content-Type': 'multipart/form-data' } })
  })
})
