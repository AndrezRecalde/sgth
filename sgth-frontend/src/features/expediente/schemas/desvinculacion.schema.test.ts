import { describe, expect, it } from 'vitest'
import { devolucionBienSchema, devolucionIndemnizacionSchema, indemnizacionSchema } from './desvinculacion.schema'

/*
| Los tres formularios de la desvinculación vivían sin esquema: el botón
| quedaba gris sin decir por qué. Ahora lo dice el campo (revisión de diseño
| de Acciones de Personal, 2026-12-02).
*/

const errorDe = (resultado: { success: boolean; error?: { issues: { path: PropertyKey[]; message: string }[] } }, campo: string) =>
  resultado.error?.issues.find((i) => i.path[0] === campo)?.message

describe('indemnizacionSchema', () => {
  it('acepta la indemnización completa', () => {
    expect(indemnizacionSchema.safeParse({ concepto: 'jubilacion', monto: 1850.4, resolucion: 'TH-2026-01' }).success).toBe(true)
  })

  it('dice por qué no: sin concepto, sin monto y con una resolución corta', () => {
    const r = indemnizacionSchema.safeParse({ resolucion: 'TH' })

    expect(errorDe(r, 'concepto')).toBe('Elija el concepto')
    expect(errorDe(r, 'monto')).toBe('Indique el monto pagado')
    expect(errorDe(r, 'resolucion')).toBe('Mínimo 3 caracteres')
  })

  it('el monto pagado es mayor que cero', () => {
    expect(errorDe(indemnizacionSchema.safeParse({ concepto: 'otro', monto: 0, resolucion: 'TH-1' }), 'monto'))
      .toBe('Mayor que cero')
  })
})

describe('devolucionIndemnizacionSchema', () => {
  it('pide la fecha y un documento de al menos tres caracteres', () => {
    const r = devolucionIndemnizacionSchema.safeParse({ fecha: '', documento: ' ab ' })

    expect(errorDe(r, 'fecha')).toBe('Indique la fecha de la devolución')
    expect(errorDe(r, 'documento')).toBe('Mínimo 3 caracteres')
  })
})

describe('devolucionBienSchema', () => {
  it('las observaciones son opcionales', () => {
    expect(devolucionBienSchema.safeParse({ fecha_devolucion: '2026-12-01' }).success).toBe(true)
  })
})
