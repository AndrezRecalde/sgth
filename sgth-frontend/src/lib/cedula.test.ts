import { describe, expect, it } from 'vitest'
import { cedulaPareceMalEscrita } from './cedula'

/*
| En el archivo de declaraciones que Talento Humano descargó del sistema
| anterior (enero de 2026) había tres cédulas de diez dígitos mal tecleadas, y
| nada lo avisaba. Las de esta prueba son inventadas.
*/

describe('cedulaPareceMalEscrita', () => {
  it.each(['0102030400', '0800000002', '1750000000'])('%s cumple el dígito verificador', (cedula) => {
    expect(cedulaPareceMalEscrita(cedula)).toBe(false)
  })

  it('avisa si cambió el último dígito', () => {
    expect(cedulaPareceMalEscrita('0102030401')).toBe(true)
  })

  it('avisa si cambió uno de los de en medio', () => {
    expect(cedulaPareceMalEscrita('0102040400')).toBe(true)
  })

  it('avisa si se tecleó un dígito por el de al lado', () => {
    expect(cedulaPareceMalEscrita('0102003400')).toBe(true)
  })

  it.each(['', '010203040', '01020304001', '01020304A0', null, undefined])(
    'no opina de «%s»: no son diez dígitos',
    (cedula) => {
      expect(cedulaPareceMalEscrita(cedula)).toBe(false)
    },
  )
})
