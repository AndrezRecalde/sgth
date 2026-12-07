import { describe, expect, it } from 'vitest'
import { subrogacionPorLeySchema } from './subrogacionPorLey.schema'

/*
| La comisión de servicios es de los servidores (LOSEP, Art. 30): al Prefecto no
| se le concede. Hasta el 2026-12-07 el formulario la ofrecía como motivo de su
| ausencia, y el API la aceptaba.
*/

const datos = {
  fecha_inicio: '2026-12-01',
  fecha_fin: '2026-12-12',
  resolucion_numero: 'OF-PREF-2026-220',
}

describe('subrogacionPorLeySchema', () => {
  it('acepta los motivos de una autoridad electa', () => {
    for (const motivo of ['vacaciones', 'licencia', 'enfermedad', 'otro']) {
      expect(subrogacionPorLeySchema.safeParse({ ...datos, motivo }).success).toBe(true)
    }
  })

  it('no acepta la comisión de servicios', () => {
    expect(subrogacionPorLeySchema.safeParse({ ...datos, motivo: 'comision_servicios' }).success).toBe(false)
  })

  it('sin motivo, lo pide', () => {
    const resultado = subrogacionPorLeySchema.safeParse(datos)

    expect(resultado.success).toBe(false)
    expect(resultado.error?.issues[0]?.message).toBe('Indique el motivo de la ausencia')
  })
})
