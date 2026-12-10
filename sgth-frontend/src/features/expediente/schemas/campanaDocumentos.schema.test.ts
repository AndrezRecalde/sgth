import { describe, expect, it } from 'vitest'
import { campanaDocumentosSchema, prorrogarCampanaSchema } from './campanaDocumentos.schema'

const valida = {
  nombre: 'Actualización 2027',
  instrucciones: '',
  tipos_documento: ['cedula_identidad', 'papeleta_votacion'] as const,
  alcance: 'todos' as const,
  unidades: [],
  regimenes: [],
  abre_el: '2099-02-01',
  cierra_el: '2099-03-02',
}

const mensajes = (r: { success: boolean; error?: { issues: { message: string }[] } }) =>
  r.error?.issues.map((i) => i.message) ?? []

describe('campanaDocumentosSchema', () => {
  it('acepta una campaña para todos', () => {
    expect(campanaDocumentosSchema.safeParse(valida).success).toBe(true)
  })

  it('pide al menos un documento', () => {
    expect(mensajes(campanaDocumentosSchema.safeParse({ ...valida, tipos_documento: [] })))
      .toContain('Elija al menos un documento: la cédula, la papeleta o las dos')
  })

  it('una campaña por unidades o régimen necesita elegir alguno', () => {
    const r = campanaDocumentosSchema.safeParse({ ...valida, alcance: 'segmentado' })
    expect(mensajes(r)).toContain('Elija al menos una unidad o un régimen, o pídala a todos')

    expect(campanaDocumentosSchema.safeParse({ ...valida, alcance: 'segmentado', regimenes: ['losep'] }).success).toBe(true)
  })

  it('no cierra antes de abrir', () => {
    expect(mensajes(campanaDocumentosSchema.safeParse({ ...valida, cierra_el: '2099-01-31' })))
      .toContain('La fecha de cierre no puede ser anterior a la de apertura')
  })
})

describe('prorrogarCampanaSchema', () => {
  it('la nueva fecha es posterior al cierre actual', () => {
    const esquema = prorrogarCampanaSchema('2099-03-02')
    expect(esquema.safeParse({ cierra_el: '2099-03-02' }).success).toBe(false)
    expect(esquema.safeParse({ cierra_el: '2099-03-10' }).success).toBe(true)
  })
})
