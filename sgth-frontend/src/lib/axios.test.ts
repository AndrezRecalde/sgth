import { afterAll, beforeEach, describe, expect, it } from 'vitest'
import type { InternalAxiosRequestConfig } from 'axios'
import { comunicadosService } from '@/features/comunicados/services/comunicadosService'
import { declaracionService } from '@/features/expediente/services/declaracionService'
import { bajasService } from '@/features/inventario-ti/services/bajasService'
import { custodiaService } from '@/features/inventario-ti/services/custodiaService'
import api from './axios'

/*
| Las subidas de archivo (2026-12-24). El cliente lleva la cabecera JSON por
| defecto, y con ella axios convertía el FormData en JSON: el PDF salía como
| `{"archivo":{}}` y el backend respondía 422. Aquí el cliente es el de verdad
| y solo se cambia el adaptador, que ve lo que axios va a mandar: con el
| servicio o el cliente simulados, el fallo no se nota.
*/

let enviado: InternalAxiosRequestConfig | undefined
const adaptador = api.defaults.adapter

beforeEach(() => {
  enviado = undefined
  api.defaults.adapter = async (config) => {
    enviado = config
    return { data: { datos: {} }, status: 200, statusText: 'OK', headers: {}, config }
  }
})

afterAll(() => {
  api.defaults.adapter = adaptador
})

const pdf = () => new File(['%PDF-1.4'], 'memorando.pdf', { type: 'application/pdf' })

/** El formulario que sale; falla si axios lo convirtió en JSON. */
function formularioEnviado(): FormData {
  const datos: unknown = enviado?.data
  if (!(datos instanceof FormData)) throw new Error(`No salió un FormData, sino: ${String(datos)}`)
  return datos
}

const declaracion = () => ({
  servidor_id: 7, tipo_declaracion: 'inicio_gestion', fecha_declaracion: '2026-12-01', codigo_barras: '123456',
  contrato_id: null, persona_expuesta: null, documento: pdf(),
} as const)

describe('las subidas de archivo del cliente', () => {
  it.each([
    ['el memorando de una baja', 'archivo', '/inventario/bajas/7/memorando', () => bajasService.adjuntarMemorando(7, pdf())],
    ['el memorando de una custodia', 'archivo', '/inventario/asignaciones/7/memorando', () => custodiaService.adjuntarMemorando(7, pdf())],
    ['un adjunto de comunicado', 'archivo', '/comunicados/7/adjuntos', () => comunicadosService.agregarAdjunto(7, pdf())],
    ['una declaración juramentada nueva', 'documento', '/declaraciones-juramentadas', () => declaracionService.crear(7, declaracion())],
    ['una declaración juramentada editada', 'documento', '/declaraciones-juramentadas/9', () => declaracionService.editar(7, 9, declaracion())],
  ])('%s sale con su PDF, no como JSON', async (_que, campo, ruta, subir) => {
    await subir()

    const archivo = formularioEnviado().get(campo)
    expect(enviado?.url).toMatch(new RegExp(`${ruta}$`))
    expect(archivo).toBeInstanceOf(File)
    expect(archivo instanceof File && archivo.name).toBe('memorando.pdf')
    expect(String(enviado?.headers.getContentType())).not.toContain('json')
  })

  // Un `null` omitido no se podía quitar al editar: el backend conserva lo que no llega.
  it('la declaración manda vacío lo que no tiene, y «no» no es lo mismo que sin verificar', async () => {
    await declaracionService.editar(7, 9, declaracion())
    expect(formularioEnviado().get('contrato_id')).toBe('')
    expect(formularioEnviado().get('persona_expuesta')).toBe('')

    await declaracionService.editar(7, 9, { ...declaracion(), contrato_id: 3, persona_expuesta: 'no' })
    expect(formularioEnviado().get('contrato_id')).toBe('3')
    expect(formularioEnviado().get('persona_expuesta')).toBe('0')
  })

  it('conserva las demás cabeceras, que el backend exige para aceptar la sesión', async () => {
    await bajasService.adjuntarMemorando(7, pdf())

    expect(enviado?.headers.get('X-Requested-With')).toBe('XMLHttpRequest')
    expect(enviado?.headers.get('Accept')).toBe('application/json')
  })

  it('lo que no lleva archivo sigue saliendo como JSON', async () => {
    await bajasService.entregaActivos(7, '2026-12-24')

    expect(enviado?.data).toBe('{"fecha":"2026-12-24"}')
    expect(String(enviado?.headers.getContentType())).toContain('application/json')
  })
})
