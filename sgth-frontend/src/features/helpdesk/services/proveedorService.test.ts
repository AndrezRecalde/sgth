import { afterEach, describe, expect, it, vi } from 'vitest'
import { proveedorService } from './proveedorService'

/*
| El informe del proveedor viaja con la cabecera multipart. Sin ella, el
| cliente de axios toma su JSON por defecto y convierte el FormData en
| `{"informe":{}}`: el backend responde que no es un archivo (pasó con el PDF
| del contrato y con las bajas, 2026-12-18).
*/

const mocks = vi.hoisted(() => ({ post: vi.fn() }))
vi.mock('@/lib/axios', () => ({ default: { post: mocks.post, get: vi.fn() } }))

afterEach(() => mocks.post.mockReset())

describe('proveedorService.veredicto', () => {
  it('manda el informe como archivo, con la cabecera multipart, y sin los campos vacíos', async () => {
    mocks.post.mockResolvedValue({ data: { datos: { id: 12 } } })
    const informe = new File(['%PDF-1.4'], 'informe-compusur.pdf', { type: 'application/pdf' })

    await proveedorService.veredicto(12, {
      veredicto: 'atendido', resolucion_proveedor: 'Cambió la fuente.', atendido_en: '2026-12-19',
      tecnico_proveedor: 'Jorge Preciado', estado_equipo: null, informe,
    })

    const [url, form, config] = mocks.post.mock.calls[0]
    expect(url).toBe('/helpdesk/tickets/12/proveedor/veredicto')
    expect(config).toEqual({ headers: { 'Content-Type': 'multipart/form-data' } })
    expect(form).toBeInstanceOf(FormData)
    expect((form.get('informe') as File).name).toBe('informe-compusur.pdf')
    expect(form.get('veredicto')).toBe('atendido')
    expect(form.has('estado_equipo')).toBe(false)
  })
})
