import { describe, expect, it } from 'vitest'
import { entregaDocumentoSchema, type FotoCapturada } from './entregaDocumento.schema'

const foto = (esPdf = false): FotoCapturada => ({
  archivo: new File(['x'], esPdf ? 'cedula.pdf' : 'foto.jpg', { type: esPdf ? 'application/pdf' : 'image/jpeg' }),
  url: null,
  esPdf,
  medida: null,
})

const cedula = {
  tipo_documento: 'cedula_identidad' as const,
  archivo: foto(),
  reverso: foto(),
  fecha_vencimiento: '2099-05-20',
  tipo_certificado: '',
  numero_documento: '',
  confirmo: true,
}

const mensajes = (r: { error?: { issues: { message: string }[] } }) => r.error?.issues.map((i) => i.message) ?? []

describe('entregaDocumentoSchema', () => {
  it('acepta la cédula en dos fotos con su caducidad', () => {
    expect(entregaDocumentoSchema.safeParse(cedula).success).toBe(true)
  })

  it('la cédula en fotos necesita el reverso; en PDF, no', () => {
    expect(mensajes(entregaDocumentoSchema.safeParse({ ...cedula, reverso: null })))
      .toContain('Falta la foto del reverso de la cédula')
    expect(entregaDocumentoSchema.safeParse({ ...cedula, archivo: foto(true), reverso: null }).success).toBe(true)
  })

  it('una cédula caducada no se entrega', () => {
    expect(mensajes(entregaDocumentoSchema.safeParse({ ...cedula, fecha_vencimiento: '2000-01-01' })))
      .toContain('La cédula ya caducó: renuévela en el Registro Civil y suba la nueva')
  })

  it('la papeleta dice qué es y no pide caducidad', () => {
    const papeleta = { ...cedula, tipo_documento: 'papeleta_votacion' as const, reverso: null, fecha_vencimiento: '' }
    expect(mensajes(entregaDocumentoSchema.safeParse(papeleta))).toContain('Indique qué presenta')
    expect(entregaDocumentoSchema.safeParse({ ...papeleta, tipo_certificado: 'multa' }).success).toBe(true)
  })

  it('sin confirmar que se lee, no se envía', () => {
    expect(mensajes(entregaDocumentoSchema.safeParse({ ...cedula, confirmo: false })))
      .toContain('Revise las fotos y confirme que se leen')
  })
})
