import { describe, expect, it } from 'vitest'
import { completarVinculoSchemaPara, exigePlazoAlProponer } from './completarVinculo.schema'

/*
| El backend no registra el contrato de un ocasional sin su plazo, y el
| esquema lo dejaba opcional para todos: la fecha iba sin asterisco y se podía
| borrar, y el rechazo llegaba en una notificación (revisión de diseño de
| Acciones de Personal, 2026-12-02).
*/

const datos = { remuneracion_propuesta: 986, puede_marcar: true, numero_contrato: 'CT-2026-0099' }
const errorDe = (r: { error?: { issues: { path: PropertyKey[]; message: string }[] } }, campo: string) =>
  r.error?.issues.find((i) => i.path[0] === campo)?.message

describe('completarVinculoSchemaPara', () => {
  it('el ocasional sin fecha de término no pasa, y dice qué falta', () => {
    const r = completarVinculoSchemaPara('servicios_ocasionales').safeParse({ ...datos, fecha_fin_propuesta: null })

    expect(r.success).toBe(false)
    expect(errorDe(r, 'fecha_fin_propuesta')).toBe('Indique hasta cuándo va el contrato')
  })

  it('el ocasional con su plazo pasa', () => {
    expect(completarVinculoSchemaPara('servicios_ocasionales').safeParse({ ...datos, fecha_fin_propuesta: '2026-12-31' }).success)
      .toBe(true)
  })

  it('el profesional puede dejarla vacía: toma el 31 de diciembre', () => {
    expect(completarVinculoSchemaPara('servicios_profesionales').safeParse({ ...datos, fecha_fin_propuesta: null }).success)
      .toBe(true)
  })

  it('el permanente no pide plazo ni número (T9)', () => {
    expect(completarVinculoSchemaPara('nombramiento_permanente')
      .safeParse({ remuneracion_propuesta: 1212, puede_marcar: true }).success).toBe(true)
  })
})

describe('exigePlazoAlProponer', () => {
  it('espeja el backend: solo el ocasional', () => {
    expect(exigePlazoAlProponer('servicios_ocasionales')).toBe(true)
    expect(exigePlazoAlProponer('servicios_profesionales')).toBe(false)
    expect(exigePlazoAlProponer('codigo_trabajo')).toBe(false)
  })
})
