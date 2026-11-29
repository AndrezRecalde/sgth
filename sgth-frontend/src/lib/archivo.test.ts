import { describe, expect, it } from 'vitest'
import { nombreDelArchivo } from './archivo'

/*
| El nombre del archivo lo construye el backend, que sabe qué documento es: una
| constancia de autoridad electa no es una acción de personal —a una autoridad
| no se le emite—, la hoja del obrero tampoco, y un acto anulado lleva su
| sufijo. La pantalla se lo inventaba y todo eso se perdía (hallazgo N1).
*/

describe('nombreDelArchivo', () => {
  it('lee el nombre de un Content-Disposition inline', () => {
    expect(nombreDelArchivo('inline; filename="constancia_AU-2026-0003_ANULADA.pdf"'))
      .toBe('constancia_AU-2026-0003_ANULADA.pdf')
  })

  it('también de un attachment, y sin comillas', () => {
    expect(nombreDelArchivo('attachment; filename=registro_interno_RI-2026-0004.pdf'))
      .toBe('registro_interno_RI-2026-0004.pdf')
  })

  it('entiende el nombre codificado de la RFC 5987', () => {
    expect(nombreDelArchivo("inline; filename*=UTF-8''acci%C3%B3n.pdf")).toBe('acción.pdf')
  })

  it('con los dos, prefiere el codificado', () => {
    expect(nombreDelArchivo(`inline; filename="accion.pdf"; filename*=UTF-8''acci%C3%B3n.pdf`))
      .toBe('acción.pdf')
  })

  it('si el codificado está mal, cae al simple en vez de fallar', () => {
    expect(nombreDelArchivo(`inline; filename="accion.pdf"; filename*=UTF-8''acci%C3.pdf`))
      .toBe('accion.pdf')
  })

  it('sin cabecera devuelve undefined, para que quien llama ponga su respaldo', () => {
    // Pasa si el backend no la declara en `exposed_headers` del CORS: el
    // navegador la esconde entre orígenes distintos.
    expect(nombreDelArchivo(undefined)).toBeUndefined()
    expect(nombreDelArchivo(null)).toBeUndefined()
    expect(nombreDelArchivo('inline')).toBeUndefined()
  })
})
