import { describe, expect, it } from 'vitest'
import { bienSchema, type BienFormData } from '../schemas/bien.schema'
import { aDatosDeBien, valoresDeBien, valoresParaOtro } from './bienFormulario'

/*
| Registrar un equipo con su custodio (2026-12-17): la entrega viaja en
| `custodia` solo al registrar, y con custodio no se manda la unidad del
| equipo, porque cuenta la de esa persona.
*/

const valido = (cambios: Partial<BienFormData> = {}): BienFormData => ({
  ...valoresDeBien(null),
  codigo_institucional: ' 905001 ', tipo_bien_id: 3, marca_id: 4, unidad_administrativa_id: 15,
  ...cambios,
})
const conCustodio = (cambios: Partial<BienFormData> = {}) => valido({
  entregar_ahora: true,
  custodia: { servidor_id: 70, usuario_servidor_id: 71, fecha_asignacion: '2026-12-17', memorando_numero: ' ', observaciones: ' Con cargador ' },
  ...cambios,
})

describe('aDatosDeBien y la custodia', () => {
  it('al registrar con el interruptor, manda la entrega y no la unidad del equipo', () => {
    const datos = aDatosDeBien(conCustodio(), false, 'general')

    expect(datos.custodia).toEqual({
      servidor_id: 70, usuario_servidor_id: 71, fecha_asignacion: '2026-12-17', memorando_numero: null, observaciones: 'Con cargador',
    })
    expect(datos.unidad_administrativa_id).toBeNull()
  })

  it('sin el interruptor, ni al corregir, ni en uno de préstamo, no va ninguna entrega', () => {
    expect(aDatosDeBien(conCustodio({ entregar_ahora: false }), false, 'general')).not.toHaveProperty('custodia')
    expect(aDatosDeBien(conCustodio(), true, 'general')).not.toHaveProperty('custodia')
    expect(aDatosDeBien(conCustodio({ prestable: true }), false, 'general')).not.toHaveProperty('custodia')
    expect(aDatosDeBien(conCustodio({ entregar_ahora: false }), false, 'general').unidad_administrativa_id).toBe(15)
  })

  it('«Registrar y agregar otro» conserva la entrega: un lote suele ir a la misma persona', () => {
    const otro = valoresParaOtro(conCustodio())

    expect(otro.entregar_ahora).toBe(true)
    expect(otro.custodia.servidor_id).toBe(70)
    expect(otro.codigo_institucional).toBe('')
  })
})

describe('bienSchema y la custodia', () => {
  it('con el interruptor pide el custodio y la fecha', () => {
    const r = bienSchema.safeParse(conCustodio({ custodia: { ...conCustodio().custodia, servidor_id: null, fecha_asignacion: '' } }))

    expect(r.success).toBe(false)
    expect(r.error?.issues.map((i) => i.path.join('.'))).toEqual(['custodia.servidor_id', 'custodia.fecha_asignacion'])
  })

  it('sin el interruptor, o en uno de préstamo, no pide nada de la entrega', () => {
    const vacia = { ...conCustodio().custodia, servidor_id: null, fecha_asignacion: '' }

    expect(bienSchema.safeParse(conCustodio({ entregar_ahora: false, custodia: vacia })).success).toBe(true)
    expect(bienSchema.safeParse(conCustodio({ prestable: true, custodia: vacia })).success).toBe(true)
  })
})
