import { beforeEach, describe, expect, it, vi } from 'vitest'
import { conveniosService, type ConvenioData } from './conveniosService'

/*
| El convenio va por multipart, porque lleva el PDF (docs/diseno-pasantias.md,
| 6.8). Revisión del #758 (2026-12-08): no tenía pruebas. El backend toma la
| cadena vacía por nulo y lee la lista como `modalidades[]`.
*/

const { api } = vi.hoisted(() => ({
  api: { post: vi.fn(), get: vi.fn() },
}))

vi.mock('@/lib/axios', () => ({ default: api }))

const DATOS: ConvenioData = {
  institucion_educativa_id: 1,
  numero: 'GADPE-UTP-001',
  objeto: null,
  modalidades: ['practica_laboral', 'pasantia'],
  fecha_suscripcion: null,
  vigente_desde: '2026-01-15',
  vigente_hasta: null,
  administrador_servidor_id: 7,
  observacion: undefined,
}

/** Lo que se mandó en la última llamada: la URL y el formulario. */
function enviado(): [string, FormData] {
  const [url, form] = api.post.mock.calls.at(-1) ?? []

  return [url, form]
}

// Entre llaves: lo que devuelve `beforeEach`, Vitest lo llama al terminar.
beforeEach(() => {
  api.post.mockReset()
  api.post.mockResolvedValue({ data: { datos: { id: 3 } } })
})

describe('conveniosService.guardar', () => {
  it('manda los nulos como cadena vacía, cada modalidad aparte y nada de lo indefinido', async () => {
    await conveniosService.guardar(DATOS)
    const [url, form] = enviado()

    expect(url).toBe('/pasantias/convenios')
    expect(form.get('numero')).toBe('GADPE-UTP-001')
    expect(form.get('objeto')).toBe('')
    expect(form.get('vigente_hasta')).toBe('')
    expect(form.get('administrador_servidor_id')).toBe('7')
    expect(form.getAll('modalidades[]')).toEqual(['practica_laboral', 'pasantia'])
    expect(form.has('modalidades')).toBe(false)
    expect(form.has('observacion')).toBe(false)
    expect(form.has('archivo')).toBe(false)
  })

  it('al corregir va a la URL del convenio, con el PDF si lo hay', async () => {
    const pdf = new File(['%PDF'], 'convenio.pdf', { type: 'application/pdf' })

    await conveniosService.guardar({ ...DATOS, archivo: pdf }, 3)
    const [url, form] = enviado()

    expect(url).toBe('/pasantias/convenios/3')
    expect((form.get('archivo') as File).name).toBe('convenio.pdf')
  })
})
